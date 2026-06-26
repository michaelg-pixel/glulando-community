<?php
/**
 * glulando.de — SeoAutoPilotService v1.3
 *
 * Voll-automatischer SEO-Motor (täglicher Cron). Pro Lauf:
 *   1. Discovery: zu wenig Keyword-Vorrat im Silo? → DataForSEO holt Longtails
 *   2. Generierung: bis zu N keyword_ready-Seiten generieren (Gemini + Bild)
 *   3. Auto-Publish: Quality-Gate entscheidet live/draft (im Generator)
 *   4. Google-Ping je live-Seite (best-effort, no-op ohne Service-Account)
 *
 * v1.3 26.06.2026: + Auto-Pause-Respekt. Bei niedriger Index-Quote setzt der
 *   SeoHealthCheckService den Flag seo_autopilot_paused_lowindex=1. Dann wird
 *   die Neu-Generierung (Discovery + Generierung) komplett uebersprungen, bis
 *   sich die Quote erholt (Flag wird automatisch zurueckgesetzt). Re-Ping +
 *   HealthCheck laufen davon unabhaengig weiter. Schuetzt vor weiterem
 *   Seiten-Nachschub, solange Google nicht hinterherkommt.
 * v1.2 26.05.2026: Generierung respektiert jetzt die Reihenfolge der Fokus-Silos
 *   (CSV = Priorität). Erstes Silo wird zuerst komplett abgearbeitet, bevor das
 *   nächste drankommt (FIELD-Ordering). Vorher: round-robin nach Suchvolumen über
 *   alle Fokus-Silos → widersprach der Fokus-Regel (Master-Plan §8, "ein Silo
 *   dominieren statt mehrere halb bespielen"). Innerhalb eines Silos weiterhin
 *   nach Volumen absteigend.
 * v1.1 23.05.2026: + Google Indexing-Ping je live-Seite.
 *
 * SICHERUNGEN (Master-Plan §8 — Penalty-Schutz):
 *   - Not-Aus: platform_settings seo_autopilot_enabled = 'false' → kompletter Stopp
 *   - Auto-Pause: seo_autopilot_paused_lowindex = '1' → Generierung aus (selbst-aufhebend)
 *   - Tages-Limit: seo_autopilot_pages_per_day (Default 8) — kein Massen-Dump
 *   - Fokus: seo_autopilot_silos (CSV) — nur diese Silos, in dieser Reihenfolge
 *   - Publish-Schalter: seo_autopilot_publish ('false' → alles bleibt Entwurf)
 *   - File-Lock: kein Parallel-Lauf (daily + lazy könnten überlappen)
 *   - DataForSEO fehlt → Discovery wird übersprungen, Generierung läuft mit Vorrat
 *
 * Steuerung über platform_settings (vom SuperAdmin-Tab editierbar):
 *   seo_autopilot_enabled       'true'|'false'
 *   seo_autopilot_silos         'silo1,silo2'  (Reihenfolge = Priorität)
 *   seo_autopilot_pages_per_day '8'
 *   seo_autopilot_publish       'true'|'false'
 *   seo_autopilot_seeds         JSON {silo: "seed keyword"}
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoAutoPilotService
{
    private const PLATFORM_WEBAPP_ID = 1;
    private const MIN_READY_BUFFER = 10; // Vorrat-Schwelle pro Silo → sonst Discovery
    private const LOCK = 'glulando_seo_autopilot.lock';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array Zusammenfassung des Laufs (für Cron-Log). */
    public function run(): array
    {
        $out = ['enabled' => false, 'paused' => false, 'discovered' => 0, 'generated' => 0, 'live' => 0, 'draft' => 0, 'silos' => []];

        if ($this->setting('seo_autopilot_enabled') !== 'true') return $out;
        $out['enabled'] = true;

        // Auto-Schutz: bei niedriger Index-Quote hat der HealthCheck die
        // Neu-Generierung pausiert (eigener Flag, hebt sich selbst auf, sobald
        // die Quote wieder >=55% liegt). Discovery/Generierung wird dann
        // uebersprungen — Re-Ping + HealthCheck laufen unabhaengig weiter.
        if ($this->setting('seo_autopilot_paused_lowindex') === '1') {
            $out['paused'] = true;
            return $out;
        }

        // Parallel-Schutz
        $lockFile = sys_get_temp_dir() . '/' . self::LOCK;
        $fp = @fopen($lockFile, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) { if ($fp) fclose($fp); return $out; }

        try {
            $silos = array_values(array_filter(array_map('trim', explode(',', (string)$this->setting('seo_autopilot_silos')))));
            $perDay = max(1, (int)$this->setting('seo_autopilot_pages_per_day', '8'));
            $doPublish = $this->setting('seo_autopilot_publish', 'true') !== 'false';
            $seeds = json_decode((string)$this->setting('seo_autopilot_seeds', '{}'), true) ?: [];

            if (empty($silos)) return $out;

            // 1) Discovery — nur wenn Vorrat im Silo zu dünn (spart DataForSEO-Calls)
            $discovery = new SeoKeywordDiscoveryService();
            if ($discovery->isConfigured()) {
                foreach ($silos as $silo) {
                    $ready = $this->countReady($silo);
                    if ($ready >= self::MIN_READY_BUFFER) continue;
                    $seed = (string)($seeds[$silo] ?? str_replace('-', ' ', $silo));
                    $r = $discovery->discoverForSilo($silo, $seed, 30);
                    $out['discovered'] += $r['created'];
                }
            }

            // 2) Generierung — Tages-Limit über alle Fokus-Silos.
            //    Priorität = Reihenfolge im CSV (FIELD): erstes Silo zuerst komplett
            //    abarbeiten, dann nächstes. Innerhalb eines Silos: Volumen absteigend.
            $placeholders = implode(',', array_fill(0, count($silos), '?'));
            $fieldArgs    = implode(',', array_fill(0, count($silos), '?'));
            $pending = $this->db->query(
                "SELECT id, silo, slug FROM seo_pages
                 WHERE status = 'keyword_ready' AND silo IN ({$placeholders})
                 ORDER BY FIELD(silo, {$fieldArgs}), (search_volume IS NULL), search_volume DESC, id ASC
                 LIMIT {$perDay}",
                array_merge($silos, $silos)
            );

            $gen = new SeoGeneratorService(self::PLATFORM_WEBAPP_ID);
            foreach (($pending ?: []) as $p) {
                try {
                    $res = $gen->generatePage((int)$p->id);
                    $out['generated']++;
                    $status = $res['status'] ?? 'draft';

                    // Publish-Schalter: wenn aus, alles auf Entwurf zurückhalten
                    if ($status === 'live' && !$doPublish) {
                        $this->db->execute("UPDATE seo_pages SET status = 'draft' WHERE id = ?", [$p->id]);
                        $status = 'draft';
                    }
                    if ($status === 'live') {
                        $out['live']++;
                        $this->pingGoogle((int)$p->id);
                    } else {
                        $out['draft']++;
                    }
                    $out['silos'][$p->silo] = ($out['silos'][$p->silo] ?? 0) + 1;
                } catch (\Throwable $e) {
                    error_log('[SeoAutoPilot] generate p#' . $p->id . ': ' . $e->getMessage());
                }
            }

            return $out;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    private function pingGoogle(int $pageId): void
    {
        try {
            $p = $this->db->queryOne("SELECT silo, slug FROM seo_pages WHERE id=?", [$pageId]);
            if (!$p || empty($p->slug)) return;
            $url = 'https://glulando.de/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug);
            SeoIndexingService::pingUrl($url);
        } catch (\Throwable $e) {
            error_log('[SeoAutoPilot] pingGoogle p#' . $pageId . ': ' . $e->getMessage());
        }
    }

    private function countReady(string $silo): int
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM seo_pages WHERE silo = ? AND status = 'keyword_ready'",
            [$silo]
        );
        return (int)($r->c ?? 0);
    }

    private function setting(string $key, string $default = ''): string
    {
        $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $r && $r->value !== null ? (string)$r->value : $default;
    }
}

<?php
/**
 * glulando.de — SeoHealthCheckService v1.0 (23.05.2026)
 *
 * Master-Plan §8/§9: Indexierungs-Verifikation + gesundheits-gekoppelter Ramp-up.
 *
 * Pro Lauf (daily, vor dem AutoPilot):
 *   1. Batch Live-Seiten via Google Search Console URL-Inspection-API pruefen
 *      → seo_pages.index_checked_at = NOW(), indexed_at = NOW() wenn indexiert
 *        (bzw. NULL, wenn Google sie wieder rauswirft).
 *   2. Index-Quote der "reifen" Seiten (älter als 10 Tage) berechnen.
 *   3. seo_autopilot_pages_per_day automatisch regeln:
 *        Quote >= 70 %  → hochfahren (+~25 %, gedeckelt)
 *        Quote <  40 %  → drosseln (-50 %) + Warn-Mail an SuperAdmin
 *        dazwischen     → halten
 *
 * Auth: SELBER Service-Account wie Indexing-API (GOOGLE_INDEXING_SA_JSON),
 *       benoetigt zusaetzlich Scope webmasters.readonly + als Nutzer in der
 *       Search-Console-Property hinterlegt.
 * Property: .env GSC_SITE_URL (Default 'sc-domain:glulando.de').
 *
 * OHNE SA-Konfig: kompletter no-op. Bis dahin bleibt pages_per_day manuell.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SeoHealthCheckService
{
    private const INSPECT_URL = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    private const BATCH = 40;        // URLs pro Lauf (Quota: 2000/Tag, 600/min)
    private const MATURE_DAYS = 10;  // erst ab diesem Alter zaehlt eine Seite fuer die Quote
    private const GRACE_DAYS = 3;    // so lange nach Publish gar nicht erst pruefen
    private const MIN_SAMPLE = 20;   // unter so wenig reifen Seiten: kein Ramp
    private const RATIO_UP = 0.70;
    private const RATIO_DOWN = 0.40;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array Zusammenfassung (fuer Cron-Log). */
    public function run(): array
    {
        $out = ['enabled' => false, 'checked' => 0, 'indexed' => 0, 'ratio' => null, 'per_day' => null, 'action' => 'noop'];

        $token = SeoIndexingService::mintToken(self::SCOPE);
        if (!$token) return $out; // SA nicht konfiguriert → still no-op
        $out['enabled'] = true;

        $site = getenv('GSC_SITE_URL') ?: 'sc-domain:glulando.de';

        // 1) Batch faelliger Live-Seiten pruefen (laengst nicht gepruefte zuerst)
        $rows = $this->db->query(
            "SELECT id, silo, slug FROM seo_pages
              WHERE status = 'live' AND slug IS NOT NULL AND slug != ''
                AND created_at < DATE_SUB(NOW(), INTERVAL " . self::GRACE_DAYS . " DAY)
              ORDER BY (index_checked_at IS NULL) DESC, index_checked_at ASC
              LIMIT " . self::BATCH
        );

        foreach (($rows ?: []) as $p) {
            $url = 'https://glulando.de/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug);
            $res = $this->inspect($token, $site, $url);

            if ($res === 'quota') break;            // Tageskontingent erschoepft → morgen weiter
            $out['checked']++;

            if ($res === 'indexed') {
                $this->db->execute("UPDATE seo_pages SET index_checked_at = NOW(), indexed_at = NOW() WHERE id = ?", [$p->id]);
                $out['indexed']++;
            } elseif ($res === 'not_indexed') {
                $this->db->execute("UPDATE seo_pages SET index_checked_at = NOW(), indexed_at = NULL WHERE id = ?", [$p->id]);
            } else {
                // transienter Fehler: nur checked_at setzen, indexed_at unveraendert lassen
                $this->db->execute("UPDATE seo_pages SET index_checked_at = NOW() WHERE id = ?", [$p->id]);
            }
            usleep(200000); // 0,2 s → max ~300/min, deutlich unter dem Limit
        }

        // 2) Index-Quote der reifen Seiten
        $mature = $this->db->queryOne(
            "SELECT COUNT(*) AS total, SUM(indexed_at IS NOT NULL) AS idx
               FROM seo_pages
              WHERE status = 'live' AND index_checked_at IS NOT NULL
                AND created_at < DATE_SUB(NOW(), INTERVAL " . self::MATURE_DAYS . " DAY)"
        );
        $total = (int)($mature->total ?? 0);
        $idx   = (int)($mature->idx ?? 0);

        if ($total < self::MIN_SAMPLE) return $out; // zu wenig Daten → nicht regeln
        $ratio = $idx / $total;
        $out['ratio'] = round($ratio, 2);

        // 3) Ramp-up / Drosselung
        $cur = max(1, (int)$this->setting('seo_autopilot_pages_per_day', '8'));
        $max = max($cur, (int)$this->setting('seo_health_max_per_day', '30'));
        $min = max(1, (int)$this->setting('seo_health_min_per_day', '5'));
        $new = $cur;

        if ($ratio >= self::RATIO_UP) {
            $new = min($max, $cur + max(2, (int)ceil($cur * 0.25)));
            $out['action'] = 'up';
        } elseif ($ratio < self::RATIO_DOWN) {
            $new = max($min, (int)floor($cur * 0.5));
            $out['action'] = 'down';
        } else {
            $out['action'] = 'hold';
        }

        if ($new !== $cur) {
            $this->setSetting('seo_autopilot_pages_per_day', (string)$new);
            if ($out['action'] === 'down') {
                $this->warn($cur, $new, $ratio, $idx, $total);
            }
        }
        $out['per_day'] = $new;

        return $out;
    }

    // ─── Search Console URL-Inspection ────────────────────────────────────────

    /** @return string 'indexed' | 'not_indexed' | 'quota' | 'error' */
    private function inspect(string $token, string $site, string $url): string
    {
        $payload = json_encode(['inspectionUrl' => $url, 'siteUrl' => $site, 'languageCode' => 'de-DE']);
        $ch = curl_init(self::INSPECT_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http === 429) return 'quota';
        if ($http >= 400 || empty($body)) {
            error_log("[SeoHealth] inspect {$url} HTTP {$http}: " . substr((string)$body, 0, 160));
            return 'error';
        }
        $d = json_decode($body, true);
        $isr = $d['inspectionResult']['indexStatusResult'] ?? [];
        $verdict = (string)($isr['verdict'] ?? '');
        $cov = strtolower((string)($isr['coverageState'] ?? ''));

        $indexed = ($verdict === 'PASS')
            || (strpos($cov, 'indexed') !== false && strpos($cov, 'not indexed') === false);
        return $indexed ? 'indexed' : 'not_indexed';
    }

    // ─── Warn-Mail ────────────────────────────────────────────────────────────

    private function warn(int $old, int $new, float $ratio, int $idx, int $total): void
    {
        try {
            $to = getenv('SUPERADMIN_EMAIL') ?: 'michael@glulando.de';
            $pct = round($ratio * 100);
            $html = "<p>Die SEO-Indexierungs-Quote ist niedrig: <strong>{$pct}%</strong> "
                  . "({$idx} von {$total} reifen Seiten indexiert).</p>"
                  . "<p>Der AutoPilot wurde automatisch gedrosselt: "
                  . "<strong>{$old} → {$new}</strong> Seiten/Tag.</p>"
                  . "<p>Pruefe: Crawl-Budget, Content-Qualitaet, evtl. zu schnelles Hochfahren. "
                  . "Erst weiter skalieren, wenn die Quote wieder steigt.</p>"
                  . "<p style='color:#94a3b8;font-size:12px;'>Impressum: https://glulando.de/legal/impressum</p>";
            (new MailService())->sendRaw($to, 'SuperAdmin', 'SEO-AutoPilot gedrosselt (Indexierung niedrig)', $html, 1);
        } catch (\Throwable $e) {
            error_log('[SeoHealth] Warn-Mail fehl: ' . $e->getMessage());
        }
    }

    // ─── Settings ───────────────────────────────────────────────────────────

    private function setting(string $key, string $default = ''): string
    {
        $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
        return $r && $r->value !== null ? (string)$r->value : $default;
    }

    private function setSetting(string $key, string $value): void
    {
        $this->db->execute(
            "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
            [$key, $value]
        );
    }
}

<?php
/**
 * glulando.de — SeoHealthCheckService v1.1 (25.05.2026)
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
 *   4. NEU (v1.1): Silo-Status pruefen + Benachrichtigung:
 *        - Silo ausgereizt (Vorrat 0 + Discovery findet nichts mehr)
 *          → einmalige Mail "Silo fertig, naechstes freigeben"
 *        - Silo indexiert gut (Quote >= UP) + ausgereizt
 *          → Empfehlung zur Ausweitung in derselben Mail
 *      Reiner Hinweis — KEINE automatische Silo-Ausweitung (Penalty-Schutz:
 *      die Ausweitungs-Entscheidung bleibt beim Menschen). Anti-Spam: pro Silo
 *      nur 1 Mail (Marker in platform_settings: seo_silo_notified_{silo}).
 *
 * v1.1 25.05.2026: + checkSiloStatus()/notifySiloExhausted() (s.o.).
 * v1.0 23.05.2026: Initial.
 *
 * Auth: SELBER Service-Account wie Indexing-API (GOOGLE_INDEXING_SA_JSON),
 *       benoetigt zusaetzlich Scope webmasters.readonly + als Nutzer in der
 *       Search-Console-Property hinterlegt.
 * Property: .env GSC_SITE_URL (Default 'sc-domain:glulando.de').
 *
 * OHNE SA-Konfig: Index-Pruefung + Ramp = no-op. Silo-Status-Check (4) laeuft
 * TROTZDEM, da er nur DB-Vorrat + optional Discovery nutzt — so bekommst du die
 * "Silo voll"-Mail auch ohne Search-Console-Anbindung.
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
        if (!$token) {
            // SA nicht konfiguriert → Index-Pruefung/Ramp aus. Silo-Status trotzdem
            // pruefen (nutzt nur DB-Vorrat) → "Silo voll"-Mail funktioniert auch so.
            $this->checkSiloStatus(null);
            return $out;
        }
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

        if ($total < self::MIN_SAMPLE) {
            // zu wenig Daten fuer Ramp → trotzdem Silo-Status pruefen
            $this->checkSiloStatus(null);
            return $out;
        }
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

        // 4) Silo-Status (Ausgereizt-Meldung) — Quote als Reife-Signal mitgeben
        $this->checkSiloStatus($ratio);

        return $out;
    }

    // ─── Silo-Status: "ausgereizt" erkennen + einmalig melden (v1.1) ──────────

    /**
     * Prueft je Fokus-Silo, ob es ausgereizt ist (kein keyword_ready-Vorrat mehr
     * UND Discovery findet keine neuen Longtails). Wenn ja: einmalige Hinweis-
     * Mail an den SuperAdmin. KEINE automatische Ausweitung — der Mensch
     * entscheidet, ob das naechste Silo freigegeben wird (Penalty-Schutz).
     *
     * @param float|null $indexRatio Index-Quote (falls bekannt) fuer die Empfehlung.
     */
    private function checkSiloStatus(?float $indexRatio): void
    {
        $silos = array_filter(array_map('trim', explode(',', (string)$this->setting('seo_autopilot_silos'))));
        if (empty($silos)) return;

        $discovery = null;
        try { $discovery = new SeoKeywordDiscoveryService(); } catch (\Throwable $e) { $discovery = null; }
        $seeds = json_decode((string)$this->setting('seo_autopilot_seeds', '{}'), true) ?: [];

        foreach ($silos as $silo) {
            // Schon gemeldet? (Anti-Spam-Marker) → ueberspringen.
            if ($this->setting('seo_silo_notified_' . $silo) === '1') continue;

            // Noch Vorrat da? → nicht ausgereizt.
            $ready = (int)($this->db->queryOne(
                "SELECT COUNT(*) AS c FROM seo_pages WHERE silo = ? AND status = 'keyword_ready'", [$silo]
            )->c ?? 0);
            if ($ready > 0) continue;

            // Discovery probieren: findet sie noch neue Longtails? Dann NICHT ausgereizt.
            if ($discovery && $discovery->isConfigured()) {
                $seed = (string)($seeds[$silo] ?? str_replace('-', ' ', $silo));
                try {
                    $r = $discovery->discoverForSilo($silo, $seed, 30);
                    if (($r['created'] ?? 0) > 0) continue; // hat aufgefuellt → läuft weiter
                } catch (\Throwable $e) {
                    error_log('[SeoHealth] Discovery-Probe ' . $silo . ': ' . $e->getMessage());
                    continue; // im Zweifel nicht melden
                }
            }

            // Ausgereizt: Vorrat 0 + Discovery liefert nichts mehr.
            $liveCount = (int)($this->db->queryOne(
                "SELECT COUNT(*) AS c FROM seo_pages WHERE silo = ? AND status = 'live'", [$silo]
            )->c ?? 0);

            $this->notifySiloExhausted($silo, $liveCount, $indexRatio);
            $this->setSetting('seo_silo_notified_' . $silo, '1'); // nur 1x melden
        }
    }

    private function notifySiloExhausted(string $silo, int $liveCount, ?float $indexRatio): void
    {
        try {
            $label = ucwords(str_replace('-', ' ', $silo));
            $rec = '';
            if ($indexRatio !== null) {
                $pct = round($indexRatio * 100);
                if ($indexRatio >= self::RATIO_UP) {
                    $rec = "<p style='color:#1f7a4d;'><strong>Indexierung gut ({$pct}%)</strong> — gutes Signal. "
                         . "Wenn die Search Console erste Rankings zeigt, kannst du jetzt das naechste Silo "
                         . "in den AutoPilot-Fokus aufnehmen.</p>";
                } else {
                    $rec = "<p>Aktuelle Index-Quote: <strong>{$pct}%</strong>. Erst weiter ausweiten, "
                         . "wenn diese stabil ueber 70% liegt und erste Rankings sichtbar sind.</p>";
                }
            } else {
                $rec = "<p>Pruefe in der Google Search Console, ob die Seiten indexiert sind und erste "
                     . "Rankings zeigen. Erst dann das naechste Silo freigeben.</p>";
            }

            $html = "<p>Das Silo <strong>{$label}</strong> ist <strong>ausgereizt</strong>: "
                  . "{$liveCount} Seiten sind live, es gibt keinen Keyword-Vorrat mehr und die "
                  . "Discovery findet keine neuen Longtails (alle echten Longtails &le;3000 Vol abgedeckt).</p>"
                  . $rec
                  . "<p><strong>Naechster Schritt (manuell, 1 Eintrag):</strong> Im SEO-Tab unter "
                  . "&bdquo;AutoPilot&ldquo; das naechste Silo zur Fokus-Liste hinzufuegen "
                  . "(z.B. <code>geld-verdienen-mit-ki</code>) und speichern. Der AutoPilot baut es dann automatisch auf.</p>"
                  . "<p style='color:#94a3b8;font-size:12px;'>Diese Mail kommt pro Silo nur einmal. "
                  . "Impressum: https://glulando.de/legal/impressum</p>";

            $emails = array_filter(array_map('trim', explode(',', (string)$this->setting('platform_admin_emails', ''))));
            if (empty($emails)) {
                $fallback = getenv('SUPERADMIN_EMAIL') ?: '';
                if ($fallback !== '') $emails = [$fallback];
            }
            if (empty($emails)) { error_log('[SeoHealth] keine Admin-Mail fuer Silo-Hinweis'); return; }

            $mail = new MailService();
            foreach ($emails as $to) {
                $mail->sendRaw($to, 'SuperAdmin', "SEO: Silo \"{$label}\" ausgereizt — naechstes freigeben?", $html, 1);
            }
        } catch (\Throwable $e) {
            error_log('[SeoHealth] notifySiloExhausted ' . $silo . ': ' . $e->getMessage());
        }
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

<?php
/**
 * glulando.de — SeoHealthCheckService v1.3 (26.06.2026)
 *
 * Master-Plan §8/§9: Indexierungs-Verifikation + gesundheits-gekoppelter Ramp-up.
 *
 * Pro Lauf (daily, vor dem AutoPilot):
 *   1. Batch Live-Seiten via Google Search Console URL-Inspection-API pruefen
 *      → seo_pages.index_checked_at = NOW(), indexed_at = NOW() wenn indexiert
 *        (bzw. NULL, wenn Google sie wieder rauswirft).
 *   2. Index-Quote der "reifen" Seiten (älter als 10 Tage) berechnen.
 *   3. seo_autopilot_pages_per_day automatisch regeln + Auto-Schutz:
 *        Quote >= 70 %  → hochfahren (+~25 %, gedeckelt), Pause aufheben
 *        Quote >= 55 %  → halten, Pause aufheben (wenn aktiv)
 *        Quote <  55 %  → drosseln (-50 %) + Warn-Mail + GENERIERUNG PAUSIEREN
 *                         (Flag seo_autopilot_paused_lowindex=1) + Re-Ping auf
 *                         volles Limit (seo_reping_per_day=200), bis die Quote
 *                         wieder >= 55 % steigt. Selbst-aufhebend.
 *   4. Silo-Status pruefen + Benachrichtigung (s.u.).
 *
 * v1.3 26.06.2026: + Konkreter Silo-Vorschlag in der "ausgereizt"-Mail. Aus der
 *      definierten Roadmap (SILO_ROADMAP, = KEYWORD_MAP_Silos2-6.md) wird das
 *      naechste noch nicht aktive Silo ermittelt und mit Slug, Seed-Keyword und
 *      Freebie-Idee in die Mail gepackt — inkl. der fertigen CSV-/Seed-Zeile
 *      zum Kopieren. So muss der Mensch nur noch bestaetigen, nicht recherchieren.
 * v1.2 26.06.2026: Schwelle 40%→55%. Bei Unterschreitung pausiert der AutoPilot
 *      die NEU-Generierung automatisch (Flag) und fährt den Re-Ping aufs volle
 *      API-Limit hoch — beides hebt sich selbst auf, sobald die Quote wieder
 *      >=55% liegt. Eigener Flag (seo_autopilot_paused_lowindex), laesst den
 *      manuellen seo_autopilot_publish-Schalter unangetastet.
 * v1.1 25.05.2026: + checkSiloStatus()/notifySiloExhausted().
 * v1.0 23.05.2026: Initial.
 *
 * Auth: SELBER Service-Account wie Indexing-API (GOOGLE_INDEXING_SA_JSON),
 *       benoetigt zusaetzlich Scope webmasters.readonly + als Nutzer in der
 *       Search-Console-Property hinterlegt.
 * Property: .env GSC_SITE_URL (Default 'sc-domain:glulando.de').
 *
 * OHNE SA-Konfig: Index-Pruefung + Ramp = no-op. Silo-Status-Check (4) laeuft
 * TROTZDEM, da er nur DB-Vorrat + optional Discovery nutzt — so bekommst du die
 * "Silo voll"-Mail (inkl. Vorschlag) auch ohne Search-Console-Anbindung.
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
    private const RATIO_DOWN = 0.55;     // < dieser Quote: drosseln + pausieren + Warn-Mail
    private const REPING_BOOST = 200;    // Re-Ping/Tag bei niedriger Quote (volles API-Limit)
    private const REPING_NORMAL = 50;    // Re-Ping/Tag im Normalbetrieb

    /**
     * Silo-Roadmap (Reihenfolge = Empfehlungs-Prioritaet), aus
     * KEYWORD_MAP_Silos2-6.md. Wird genutzt, um in der "ausgereizt"-Mail das
     * naechste noch nicht aktive Silo konkret vorzuschlagen (Slug, Seed, Freebie).
     */
    private const SILO_ROADMAP = [
        ['slug' => 'online-geld-verdienen', 'seed' => 'online geld verdienen',   'thema' => 'Online Geld verdienen',  'freebie' => 'PDF „Die 10 seriösesten Wege, online Geld zu verdienen"'],
        ['slug' => 'geld-verdienen-mit-ki', 'seed' => 'geld verdienen mit ki',    'thema' => 'Geld verdienen mit KI',  'freebie' => 'PDF „50 KI-Prompts die Geld bringen"'],
        ['slug' => 'passives-einkommen',    'seed' => 'passives einkommen',       'thema' => 'Passives Einkommen',     'freebie' => 'PDF „12 passive Einkommensquellen mit Startkapital-Übersicht"'],
        ['slug' => 'nebenjob',              'seed' => 'nebenjob von zuhause',     'thema' => 'Nebenjob / Geld nebenbei','freebie' => 'PDF „30 seriöse Nebenjobs von zuhause – mit Verdienst-Übersicht"'],
        ['slug' => 'affiliate-marketing',   'seed' => 'affiliate marketing',      'thema' => 'Affiliate Marketing',    'freebie' => 'PDF „Affiliate-Starter-Kit: erste Provision in 30 Tagen"'],
        ['slug' => 'online-business-starten','seed' => 'online business starten', 'thema' => 'Online Business starten', 'freebie' => 'PDF „Online-Business-Fahrplan: von der Idee zum ersten Umsatz"'],
    ];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array Zusammenfassung (fuer Cron-Log). */
    public function run(): array
    {
        $out = ['enabled' => false, 'checked' => 0, 'indexed' => 0, 'ratio' => null, 'per_day' => null, 'action' => 'noop', 'paused' => false];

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

        // 3) Ramp-up / Drosselung + Auto-Schutz
        $cur = max(1, (int)$this->setting('seo_autopilot_pages_per_day', '8'));
        $max = max($cur, (int)$this->setting('seo_health_max_per_day', '30'));
        $min = max(1, (int)$this->setting('seo_health_min_per_day', '5'));
        $new = $cur;

        if ($ratio >= self::RATIO_UP) {
            $new = min($max, $cur + max(2, (int)ceil($cur * 0.25)));
            $out['action'] = 'up';
            $this->resumeIfPaused();              // Quote gut → Pause aufheben
        } elseif ($ratio < self::RATIO_DOWN) {
            $new = max($min, (int)floor($cur * 0.5));
            $out['action'] = 'down';
            $this->pauseLowIndex($ratio, $idx, $total); // pausieren + Re-Ping-Boost + Warn-Mail
            $out['paused'] = true;
        } else {
            $out['action'] = 'hold';
            $this->resumeIfPaused();              // Quote wieder >=55% → Pause aufheben
        }

        if ($new !== $cur) {
            $this->setSetting('seo_autopilot_pages_per_day', (string)$new);
        }
        $out['per_day'] = $new;

        // 4) Silo-Status (Ausgereizt-Meldung) — Quote als Reife-Signal mitgeben
        $this->checkSiloStatus($ratio);

        return $out;
    }

    // ─── Auto-Schutz: pausieren / wieder freigeben ────────────────────────────

    /**
     * Niedrige Quote: Generierung pausieren (eigener Flag), Re-Ping aufs volle
     * Limit hochfahren, einmal pro "Pause-Episode" warnen (Anti-Spam-Marker).
     */
    private function pauseLowIndex(float $ratio, int $idx, int $total): void
    {
        $wasPaused = $this->setting('seo_autopilot_paused_lowindex') === '1';
        $this->setSetting('seo_autopilot_paused_lowindex', '1');
        $this->setSetting('seo_reping_per_day', (string)self::REPING_BOOST);

        // Warn-Mail nur beim EINTRITT in die Pause (nicht jeden Tag erneut).
        if (!$wasPaused) {
            $this->warn($ratio, $idx, $total);
        }
    }

    /** Quote wieder ok: Pause aufheben, Re-Ping auf Normal, einmal Entwarnung mailen. */
    private function resumeIfPaused(): void
    {
        if ($this->setting('seo_autopilot_paused_lowindex') !== '1') return;
        $this->setSetting('seo_autopilot_paused_lowindex', '0');
        $this->setSetting('seo_reping_per_day', (string)self::REPING_NORMAL);
        $this->notifyResumed();
    }

    // ─── Silo-Status: "ausgereizt" erkennen + einmalig melden ─────────────────

    /**
     * Prueft je Fokus-Silo, ob es ausgereizt ist (kein keyword_ready-Vorrat mehr
     * UND Discovery findet keine neuen Longtails). Wenn ja: einmalige Hinweis-
     * Mail an den SuperAdmin (inkl. konkretem Vorschlag fuers naechste Silo).
     * KEINE automatische Ausweitung — der Mensch entscheidet (Penalty-Schutz).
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

    /**
     * Ermittelt das naechste noch nicht aktive Silo aus der Roadmap.
     * "aktiv" = steht bereits in seo_autopilot_silos. Gibt den Roadmap-Eintrag
     * (slug/seed/thema/freebie) zurueck oder null, wenn alle aktiv sind.
     */
    private function nextSiloSuggestion(): ?array
    {
        $active = array_filter(array_map('trim', explode(',', (string)$this->setting('seo_autopilot_silos'))));
        $activeSet = array_flip($active);
        foreach (self::SILO_ROADMAP as $entry) {
            if (!isset($activeSet[$entry['slug']])) return $entry;
        }
        return null; // alle Roadmap-Silos sind bereits aktiv
    }

    private function notifySiloExhausted(string $silo, int $liveCount, ?float $indexRatio): void
    {
        try {
            $label = ucwords(str_replace('-', ' ', $silo));

            // Index-Quote-Einordnung (Ampel ob ueberhaupt ausweiten).
            $rec = '';
            $rampReady = false;
            if ($indexRatio !== null) {
                $pct = round($indexRatio * 100);
                if ($indexRatio >= self::RATIO_UP) {
                    $rampReady = true;
                    $rec = "<p style='color:#1f7a4d;'><strong>Indexierung gut ({$pct}%)</strong> — gutes Signal. "
                         . "Du kannst das naechste Silo jetzt freigeben.</p>";
                } else {
                    $rec = "<p>Aktuelle Index-Quote: <strong>{$pct}%</strong>. Empfehlung: erst ausweiten, "
                         . "wenn diese stabil ueber 70% liegt und erste Rankings sichtbar sind.</p>";
                }
            } else {
                $rec = "<p>Pruefe in der Google Search Console, ob die Seiten indexiert sind und erste "
                     . "Rankings zeigen. Erst dann das naechste Silo freigeben.</p>";
            }

            // Konkreter Vorschlag fuers naechste Silo aus der Roadmap.
            $next = $this->nextSiloSuggestion();
            $suggestion = $this->buildSuggestionBlock($next);

            $html = "<p>Das Silo <strong>{$label}</strong> ist <strong>ausgereizt</strong>: "
                  . "{$liveCount} Seiten sind live, es gibt keinen Keyword-Vorrat mehr und die "
                  . "Discovery findet keine neuen Longtails (alle echten Longtails &le;3000 Vol abgedeckt).</p>"
                  . $rec
                  . $suggestion
                  . "<p style='color:#94a3b8;font-size:12px;'>Diese Mail kommt pro Silo nur einmal. "
                  . "Impressum: https://glulando.de/legal/impressum</p>";

            $subjectThema = $next ? (' → ' . $next['thema']) : '';
            $this->mailAdmins("SEO: Silo \"{$label}\" ausgereizt — naechstes Thema{$subjectThema}?", $html);
        } catch (\Throwable $e) {
            error_log('[SeoHealth] notifySiloExhausted ' . $silo . ': ' . $e->getMessage());
        }
    }

    /**
     * Baut den HTML-Block mit konkretem Silo-Vorschlag (Thema, Seed, Freebie)
     * + fertiger Konfig-Zeile zum Kopieren. Wenn die Roadmap erschoepft ist:
     * Hinweis auf eigene Themenwahl.
     */
    private function buildSuggestionBlock(?array $next): string
    {
        if ($next === null) {
            return "<p style='margin-top:18px;border-top:1px solid #e5e7eb;padding-top:14px;'>"
                 . "<strong>Alle geplanten Silos der Roadmap sind aktiv.</strong> Fuer eine weitere "
                 . "Ausweitung waehle ein neues Themenfeld (eigene Entscheidung) und lege es im "
                 . "SEO-Tab an.</p>";
        }

        $thema   = htmlspecialchars($next['thema'], ENT_QUOTES);
        $slug    = htmlspecialchars($next['slug'], ENT_QUOTES);
        $seed    = htmlspecialchars($next['seed'], ENT_QUOTES);
        $freebie = htmlspecialchars($next['freebie'], ENT_QUOTES);

        // Aktuelle Silo-Liste + Seeds zum direkten Kopieren vorbereiten.
        $curSilos = trim((string)$this->setting('seo_autopilot_silos'));
        $newSilos = $curSilos !== '' ? ($curSilos . ',' . $next['slug']) : $next['slug'];

        return "<div style='margin-top:18px;border-top:1px solid #e5e7eb;padding-top:14px;'>"
             . "<p style='margin:0 0 8px;'><strong>📌 Vorschlag fuers naechste Silo:</strong></p>"
             . "<table style='border-collapse:collapse;font-size:14px;'>"
             . "<tr><td style='padding:3px 10px 3px 0;color:#6b7280;'>Thema</td><td style='padding:3px 0;'><strong>{$thema}</strong></td></tr>"
             . "<tr><td style='padding:3px 10px 3px 0;color:#6b7280;'>Silo-Slug</td><td style='padding:3px 0;'><code>{$slug}</code></td></tr>"
             . "<tr><td style='padding:3px 10px 3px 0;color:#6b7280;'>Seed-Keyword</td><td style='padding:3px 0;'><code>{$seed}</code></td></tr>"
             . "<tr><td style='padding:3px 10px 3px 0;color:#6b7280;'>Freebie-Idee</td><td style='padding:3px 0;'>{$freebie}</td></tr>"
             . "</table>"
             . "<p style='margin:12px 0 6px;'><strong>So gibst du es frei (1 Eintrag im SEO-Tab → AutoPilot):</strong></p>"
             . "<p style='margin:0 0 4px;color:#6b7280;'>Fokus-Silos auf diesen Wert setzen:</p>"
             . "<p style='margin:0 0 10px;'><code style='background:#f3f4f6;padding:6px 8px;border-radius:6px;display:inline-block;'>{$newSilos}</code></p>"
             . "<p style='margin:0 0 4px;color:#6b7280;'>Und im Seeds-Feld ergaenzen:</p>"
             . "<p style='margin:0;'><code style='background:#f3f4f6;padding:6px 8px;border-radius:6px;display:inline-block;'>\"{$slug}\": \"{$seed}\"</code></p>"
             . "<p style='margin:12px 0 0;color:#6b7280;font-size:13px;'>Danach baut der AutoPilot das Silo "
             . "vollautomatisch auf (Discovery holt Longtails, generiert + published).</p>"
             . "</div>";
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

    // ─── Mails ────────────────────────────────────────────────────────────────

    private function warn(float $ratio, int $idx, int $total): void
    {
        try {
            $pct = round($ratio * 100);
            $html = "<p>Die SEO-Indexierungs-Quote ist niedrig: <strong>{$pct}%</strong> "
                  . "({$idx} von {$total} reifen Seiten indexiert).</p>"
                  . "<p><strong>Das System hat automatisch reagiert:</strong></p>"
                  . "<ul>"
                  . "<li>Die Neu-Generierung wurde <strong>pausiert</strong> (keine neuen Seiten, "
                  . "bis sich die Quote erholt).</li>"
                  . "<li>Der taegliche Re-Ping an Google wurde auf das <strong>volle Limit</strong> "
                  . "hochgefahren, um die offenen Seiten schneller anzustossen.</li>"
                  . "</ul>"
                  . "<p>Beides hebt sich <strong>automatisch wieder auf</strong>, sobald die Quote "
                  . "wieder ueber 55% liegt. Du musst nichts tun. Ursachen-Check (optional): "
                  . "Crawl-Budget, interne Verlinkung, Domain-Autoritaet.</p>"
                  . "<p style='color:#94a3b8;font-size:12px;'>Diese Mail kommt nur beim Eintritt in die "
                  . "Pause, nicht taeglich. Impressum: https://glulando.de/legal/impressum</p>";
            $this->mailAdmins('SEO-AutoPilot pausiert (Indexierung unter 55%)', $html);
        } catch (\Throwable $e) {
            error_log('[SeoHealth] Warn-Mail fehl: ' . $e->getMessage());
        }
    }

    private function notifyResumed(): void
    {
        try {
            $html = "<p>Die SEO-Indexierungs-Quote liegt wieder ueber 55%.</p>"
                  . "<p><strong>Der AutoPilot wurde automatisch reaktiviert:</strong> Neu-Generierung "
                  . "laeuft wieder, der Re-Ping ist auf Normalbetrieb zurueckgesetzt.</p>"
                  . "<p style='color:#94a3b8;font-size:12px;'>Impressum: https://glulando.de/legal/impressum</p>";
            $this->mailAdmins('SEO-AutoPilot wieder aktiv (Indexierung erholt)', $html);
        } catch (\Throwable $e) {
            error_log('[SeoHealth] Resume-Mail fehl: ' . $e->getMessage());
        }
    }

    /** Sendet an alle platform_admin_emails (Fallback: SUPERADMIN_EMAIL). */
    private function mailAdmins(string $subject, string $html): void
    {
        $emails = array_filter(array_map('trim', explode(',', (string)$this->setting('platform_admin_emails', ''))));
        if (empty($emails)) {
            $fallback = getenv('SUPERADMIN_EMAIL') ?: '';
            if ($fallback !== '') $emails = [$fallback];
        }
        if (empty($emails)) { error_log('[SeoHealth] keine Admin-Mail konfiguriert'); return; }

        $mail = new MailService();
        foreach ($emails as $to) {
            $mail->sendRaw($to, 'SuperAdmin', $subject, $html, 1);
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

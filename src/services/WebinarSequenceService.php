<?php
/**
 * glulando.de — Webinar Sequence Service v1.3 (2026-07-16)
 *
 * Anpassbare Mail-Sequenz nach Anmeldung. Pro Webinar in
 * webinars.followup_sequence (JSON-Array) speicherbar; ist das Feld leer,
 * greifen die globalen Default-Mails (defaultSequence()).
 *
 * Jede Sequenz-Mail:
 *   {
 *     "anchor": "doi" | "webinar",   // Bezug des Zeitversatzes
 *     "offset_minutes": 1440,         // + Minuten ab Anker
 *     "only_noshow": false,           // true = nur an Nicht-Teilnehmer (attended=0)
 *     "subject": "...",               // Platzhalter erlaubt
 *     "body_html": "...",             // Platzhalter erlaubt
 *     "enabled": true
 *   }
 *
 * Platzhalter: {{name}} {{webinar_title}} {{webinar_url}} {{replay_url}}
 *
 * Versand PRO REGISTRIERUNG, sobald Anker + Offset erreicht ist. Fenster max.
 * 48h rueckwirkend. Dedup ueber webinar_email_log
 * (event = 'seq_{index}_{registration_id}'), damit jede Mail je Anmeldung genau
 * 1x geht — meldet sich dieselbe Person spaeter ERNEUT zum selben Webinar an,
 * laeuft die Sequenz fuer die neue Registrierung komplett neu.
 * Aufruf: run.php (minutely) -> content-push-runner.php::runWebinarSequences()
 *         -> sendDueSequenceMails().
 *
 * v1.3 16.07.2026: + only_noshow-Filter pro Sequenz-Mail. Ist er gesetzt,
 *       bekommt die Mail NUR wer nicht teilgenommen hat (wr.attended = 0).
 *       Damit sind No-Show-Follow-ups direkt im Sequenz-Editor konfigurierbar
 *       (typisch fuer "Letzte Chance / Replay"-Mails mit Anker=Webinar-Termin),
 *       ohne separaten Mechanismus. attended wird beim Raum-Eintritt via
 *       ?reg=token auf 1 gesetzt (WebinarFunnelController).
 * v1.2 16.07.2026: (a) DOI-Anker COALESCE(confirmed_at, registered_at) — der
 *       Embed-Flow setzt confirmed=1 ohne confirmed_at. (b) Dedup pro
 *       Registrierung (event=seq_{index}_{reg_id}), Zweitanmeldung startet neu.
 * v1.1 16.07.2026: Sequenz-Mails transaktional (send(..., marketing=false)) —
 *       frische Webinar-Anmeldung schlaegt alte Newsletter-Abmeldung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarSequenceService
{
    private Database $db;
    private MailService $mail;
    private AutoresponderService $ar;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->mail = new MailService();
        $this->ar   = new AutoresponderService();
    }

    /**
     * Globale Default-Sequenz. Wird genutzt, wenn ein Webinar keine eigene
     * followup_sequence gesetzt hat. Bewusst konservativ: 2 Mails.
     */
    public static function defaultSequence(): array
    {
        return [
            [
                'anchor'         => 'doi',
                'offset_minutes' => 1440, // +1 Tag nach Anmeldung
                'only_noshow'    => false,
                'enabled'        => true,
                'subject'        => 'Freust du dich schon auf {{webinar_title}}?',
                'body_html'      => "<p>Hallo {{name}},</p>"
                    . "<p>schoen, dass du dabei bist! Dein Platz fuer <strong>{{webinar_title}}</strong> ist reserviert.</p>"
                    . "<p>Damit du nichts verpasst, hier direkt dein Zugang:</p>"
                    . "<p><a href='{{webinar_url}}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Zum Webinar-Raum</a></p>"
                    . "<p style='color:#64748b;font-size:13px;'>Bis gleich!</p>",
            ],
            [
                'anchor'         => 'webinar',
                'offset_minutes' => 2880, // +2 Tage nach dem Termin
                'only_noshow'    => true,  // "Letzte Chance" nur an Nicht-Teilnehmer
                'enabled'        => true,
                'subject'        => 'Letzte Chance: {{webinar_title}}',
                'body_html'      => "<p>Hallo {{name}},</p>"
                    . "<p>falls du <strong>{{webinar_title}}</strong> verpasst hast — kein Problem.</p>"
                    . "<p>Schau es dir jetzt an, solange es noch verfuegbar ist:</p>"
                    . "<p><a href='{{webinar_url}}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Jetzt ansehen</a></p>",
            ],
        ];
    }

    /**
     * Liefert die effektive Sequenz eines Webinars (eigene oder Defaults).
     * Immer ein sauber validiertes Array.
     */
    public function resolveSequence(object $webinar): array
    {
        $raw = $webinar->followup_sequence ?? null;
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded)) {
                return $this->sanitize($decoded);
            }
        }
        if (is_array($raw) && !empty($raw)) {
            return $this->sanitize($raw);
        }
        return self::defaultSequence();
    }

    /** Cron-Einstieg: versendet alle faelligen Sequenz-Mails aller Webinare. */
    public function sendDueSequenceMails(int $graceMinutes = 5): int
    {
        // Nur Webinare mit mindestens einer bestaetigten Registrierung.
        $webinars = $this->db->query(
            "SELECT DISTINCT w.id, w.title, w.slug, w.webapp_id, w.replay_available,
                    w.followup_sequence
             FROM webinars w
             JOIN webinar_registrations wr ON wr.webinar_id = w.id AND wr.confirmed = 1
             WHERE w.status <> 'ended' OR w.type = 'evergreen'"
        );

        $totalSent = 0;
        foreach ($webinars as $w) {
            $seq = $this->resolveSequence($w);
            foreach ($seq as $idx => $mail) {
                if (empty($mail['enabled'])) continue;
                $totalSent += $this->sendOneStep($w, (int)$idx, $mail, $graceMinutes);
            }
        }
        return $totalSent;
    }

    /**
     * Versendet EINE Sequenz-Stufe an alle faelligen Registrierungen eines
     * Webinars. Faellig = Anker-Zeit + offset liegt zwischen (jetzt-48h) und
     * (jetzt-grace). Dedup pro Registrierung (event=seq_{index}_{reg_id}).
     */
    private function sendOneStep(object $w, int $index, array $mail, int $graceMinutes): int
    {
        $anchor    = ($mail['anchor'] ?? 'doi') === 'webinar' ? 'webinar' : 'doi';
        $offset    = max(0, (int)($mail['offset_minutes'] ?? 0));
        $onlyNoShow = !empty($mail['only_noshow']);

        // Anker-Ausdruck:
        //  - Webinar = gebuchter Slot (selected_date + selected_time)
        //  - DOI/Anmeldung = confirmed_at falls gesetzt, sonst registered_at.
        //    (Der Embed-Flow setzt confirmed=1 ohne confirmed_at, daher COALESCE.)
        if ($anchor === 'webinar') {
            $anchorExpr  = "CONCAT(wr.selected_date, ' ', wr.selected_time, ':00')";
            $anchorGuard = "wr.selected_date IS NOT NULL AND wr.selected_time IS NOT NULL";
        } else {
            $anchorExpr  = "COALESCE(wr.confirmed_at, wr.registered_at)";
            $anchorGuard = "COALESCE(wr.confirmed_at, wr.registered_at) IS NOT NULL";
        }

        $dueExpr = "DATE_ADD({$anchorExpr}, INTERVAL {$offset} MINUTE)";

        // No-Show-Filter: nur wer NICHT teilgenommen hat (attended=0). attended
        // wird beim Raum-Eintritt (?reg=token) auf 1 gesetzt.
        $noShowClause = $onlyNoShow ? " AND wr.attended = 0" : "";

        // event-Praefix je Sequenz-Stufe; die konkrete Registrierungs-ID wird
        // pro Zeile angehaengt (Dedup pro Anmeldung, nicht pro E-Mail).
        $eventPrefix = 'seq_' . $index . '_';

        $rows = $this->db->query(
            "SELECT wr.id AS reg_id, wr.email, wr.name
             FROM webinar_registrations wr
             WHERE wr.webinar_id = ?
               AND wr.confirmed = 1
               AND wr.email IS NOT NULL AND wr.email <> ''
               AND {$anchorGuard}
               {$noShowClause}
               AND {$dueExpr} BETWEEN DATE_SUB(NOW(), INTERVAL 48 HOUR)
                                  AND DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log
                   WHERE webinar_id = wr.webinar_id
                     AND email = wr.email
                     AND event = CONCAT(?, wr.id)
               )",
            [$w->id, $graceMinutes, $eventPrefix]
        );

        if (empty($rows)) return 0;

        $sent = 0;
        foreach ($rows as $r) {
            $vars = $this->buildVars($w, $r->email, $r->name);
            $subject = $this->replace($mail['subject'] ?? '', $vars);
            $body    = $this->replace($mail['body_html'] ?? '', $vars);
            if ($subject === '' || $body === '') continue;

            // transaktional (marketing=false): frische Webinar-Anmeldung hat
            // Vorrang vor alter allgemeiner Newsletter-Abmeldung.
            $ok = $this->mail->send($r->email, $r->name ?: 'Teilnehmer', $subject, $body, '', false);
            if ($ok) {
                $this->logEvent((int)$w->id, $r->email, $eventPrefix . (int)$r->reg_id, (int)$w->webapp_id);
                $sent++;
            }
        }
        return $sent;
    }

    // ─── Helpers ───

    private function buildVars(object $w, string $email, ?string $name): array
    {
        $webappId = (int)($w->webapp_id ?? 1);
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $host = $webapp ? ($webapp->subdomain . '.glulando.de') : 'glulando.de';
        $slug = $w->slug ?? $w->id;
        $q = '?email=' . urlencode($email);
        return [
            'name'          => $this->firstName($name),
            'webinar_title' => $w->title ?? '',
            'webinar_url'   => "https://{$host}/w/{$slug}/live{$q}",
            'replay_url'    => "https://{$host}/w/{$slug}/replay{$q}",
        ];
    }

    private function firstName(?string $name): string
    {
        $n = trim((string)$name);
        if ($n === '' || in_array(mb_strtolower($n), ['du', 'gast', 'teilnehmer'], true)) return 'Teilnehmer';
        $parts = preg_split('/\s+/', $n);
        return $parts[0] ?? $n;
    }

    private function replace(string $text, array $vars): string
    {
        foreach ($vars as $k => $v) {
            $text = str_replace('{{' . $k . '}}', (string)$v, $text);
        }
        return $text;
    }

    /** Validiert + normalisiert ein Sequenz-Array aus dem JSON/Editor. */
    public function sanitize(array $seq): array
    {
        $out = [];
        foreach ($seq as $m) {
            if (!is_array($m)) continue;
            $subject = trim((string)($m['subject'] ?? ''));
            $body    = trim((string)($m['body_html'] ?? ''));
            if ($subject === '' && $body === '') continue;
            $out[] = [
                'anchor'         => (($m['anchor'] ?? 'doi') === 'webinar') ? 'webinar' : 'doi',
                'offset_minutes' => max(0, (int)($m['offset_minutes'] ?? 0)),
                'only_noshow'    => !empty($m['only_noshow']),
                'enabled'        => !empty($m['enabled']),
                'subject'        => mb_substr($subject, 0, 255),
                'body_html'      => $body,
            ];
        }
        return $out;
    }

    private function logEvent(int $webinarId, string $email, string $event, ?int $webappId = null): void
    {
        try {
            $this->db->insert(
                "INSERT INTO webinar_email_log (webinar_id, email, event, webapp_id, sent_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$webinarId, $email, $event, $webappId]
            );
        } catch (\Throwable $e) {
            error_log("WebinarSequenceService::logEvent error: " . $e->getMessage());
        }
    }
}

<?php
/**
 * glulando.de — Webinar Email Service v1.8
 * v1.8 — 2026-08-26: Community-Zugangsmail NICHT MEHR SOFORT. onConfirm()
 *         loest sie nicht mehr direkt aus; zustaendig ist jetzt
 *         WebinarCommunityMailQueue (minuetlicher Cron, 60 Minuten nach der
 *         Bestaetigung). Grund: Raum-Mail und Zugangsmail trafen in derselben
 *         Minute ein — zwei Mails desselben Absenders im Sekundenabstand
 *         wirken wie ein Doppelversand und nehmen der wichtigeren Mail
 *         (Webinarraum) die Klickrate. Die Zugangsmail selbst bleibt
 *         unveraendert (WebinarCommunityMailService), inklusive Dedup.
 * v1.7 — 2026-08-12: DOPPELVERSAND-FIX. Webinare mit aktivem Workshop-Funnel
 *         (wsf_sequences.is_active = 1) bekamen ihre Erinnerungs-, Replay- und
 *         No-Show-Mails ZWEIMAL: einmal aus diesem Legacy-Service, einmal aus
 *         dem WSF-Runner (rem_60m_mail / mail_replay / mail_noshow). Sichtbar
 *         in webinar_email_log: 13x reminder_1h fuer Webinar 8, das seit
 *         Anfang August ueber die Sequenz laeuft. Fuer den Teilnehmer heisst
 *         das zwei fast identische Mails in derselben Minute — das
 *         beschaedigt Vertrauen und Zustellbarkeit gleichermassen.
 *         Loesung: Die Cron-Abfragen schliessen Registrierungen aus, deren
 *         Webinar eine aktive Sequenz hat. Zustaendig ist dann ausschliesslich
 *         der WSF-Runner, der die Mails ohnehin praeziser taktet (pro
 *         Teilnehmer statt im 60-Minuten-Fenster) und Sehquoten kennt.
 *         Webinare OHNE Sequenz laufen voellig unveraendert weiter — deshalb
 *         die Pruefung in der Abfrage und nicht als globaler Schalter.
 *         Betrifft: sendReminderBatch(), selectEndedSlots() (= Replay +
 *         No-Show). Die ID-basierten Legacy-Methoden (sendReplayEmails,
 *         sendNoShowFollowUp) bleiben unberuehrt: sie werden manuell vom
 *         Admin ausgeloest, wo ein bewusster Nachversand gewollt sein kann.
 * v1.6 — 2026-08-07: ZWEITE Mail nach der Anmeldung — der Community-Zugang.
 *         onConfirm() stoesst zusaetzlich WebinarCommunityMailService an.
 *         Vorher bekam der Teilnehmer NUR den Raum-Link; den Weg in die
 *         Community fand nur, wer den kleinen Link im Webinarraum entdeckte.
 *         Bewusst zwei Mails statt zwei Buttons in einer: die Raum-Mail
 *         behaelt genau ein Ziel, und die Zugangsmail ist spaeter im Postfach
 *         wiederauffindbar. Fail-silent: schlaegt sie fehl, geht die Raum-Mail
 *         trotzdem raus.  (Versand seit v1.8 zeitversetzt.)
 * v1.5 — 2026-08-06: MAGIC-LINK statt nackter Raum-URL. Alle Teilnehmer-Links
 *         (Bestaetigung, Erinnerung, Replay, No-Show) laufen jetzt ueber
 *         /zugang?t={optin_token}&to=… — der Klick loggt den Teilnehmer ein
 *         UND fuehrt ans Ziel. Vorher zeigten die Mails auf /w/{slug}/live:
 *         der Raum ging auf, aber die Community-Session fehlte. Nach dem
 *         Workshop landete der Teilnehmer damit ausgeloggt im Feed und sah
 *         weder seinen Workshop-Post noch den Funnel.
 *         joinUrl() faellt auf den alten Direkt-Link zurueck, wenn keine
 *         Registrierung mit Token existiert (z.B. Alt-Datensaetze) — es geht
 *         also nie eine Mail ohne Link raus.
 * v1.4 — 2026-07-16: EVERGREEN-Fix für Nachher-Mails. sendEvergreenReplays()
 *         und sendEvergreenNoShows() lösen Replay-/No-Show-Follow-up (inkl.
 *         Pitch-Link) pro Teilnehmer auf Basis von selected_date/selected_time
 *         + duration_minutes aus. Der alte webinar-ID-basierte Weg
 *         (sendReplayEmails/sendNoShowFollowUp) griff bei Evergreen nie, weil
 *         er status='ended' + scheduled_at voraussetzte.
 * v1.3 — 2026-06-26: onConfirm() nutzt jetzt den ECHTEN gebuchten Termin der
 *         Registrierung (selected_date/selected_time) statt des Platzhalters
 *         "Dein gewaehlter Termin". formatRegDate() formatiert ihn. Umlaute in
 *         den Fallback-Mails korrigiert.
 * v1.2 — 2026-06-25: FIX logEvent() — nutzte falsche insert()-Signatur
 *         (Tabellenname + Assoc-Array statt SQL + Params) → warf bei JEDER
 *         Anmeldung eine Exception, kein Event wurde geloggt. Folge: Replay-/
 *         No-Show-/Reminder-Dedup (NOT EXISTS auf webinar_email_log) konnte
 *         nicht greifen. Jetzt korrektes prepared INSERT inkl. sent_at.
 * v1.1 — 2026-03-13: Funnel-URLs (/w/{slug}/live, /replay) statt /webinars/{id}
 *
 * Orchestriert zwei Kanäle:
 * 1. Mailjet (Plattform): Transaktionale Emails (DOI, Webinar-Link, Replay)
 * 2. Admin-Autoresponder: Kontakt + Tags pushen (Erinnerungen macht der Autoresponder)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarEmailService
{
    /**
     * v1.7: Ausschluss-Bedingung fuer Webinare mit aktivem Workshop-Funnel.
     * Als Konstante, damit Reminder- und Nachher-Abfrage nicht auseinander
     * laufen koennen — genau so ein Auseinanderlaufen hat den Doppelversand
     * erst entstehen lassen. Erwartet den Registrierungs-Alias `wr`.
     */
    private const NO_ACTIVE_FUNNEL = "
               AND NOT EXISTS (
                   SELECT 1 FROM wsf_sequences wsq
                   WHERE wsq.webinar_id = wr.webinar_id
                     AND wsq.is_active = 1
               )";

    private Database $db;
    private MailService $mail;
    private AutoresponderService $ar;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->mail = new MailService();
        $this->ar   = new AutoresponderService();
    }

    // ═══════════════════════════════════════════════════════════
    //  1. REGISTRIERUNG — DOI + Autoresponder Tag
    // ═══════════════════════════════════════════════════════════

    public function onRegister(int $webappId, int $webinarId, string $email, string $name, string $confirmUrl): bool
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return false;

        $mailSent = $this->mail->sendByType('webinar_doi', $email, $name, [
            'webinar_title' => $webinar->title,
            'confirm_url'   => $confirmUrl,
            'webinar_date'  => $this->formatDate($webinar),
        ], $webappId);

        if (!$mailSent) {
            $mailSent = $this->sendDoiFallback($email, $name, $webinar, $confirmUrl);
        }

        $slug = $webinar->slug ?? 'webinar';
        $this->ar->subscribe($webappId, $email, $name, [
            'webinar_registered',
            'webinar_' . $slug,
        ]);

        $this->logEvent($webinarId, $email, 'registered', (int)($webinar->webapp_id ?? $webappId));
        return $mailSent;
    }

    // ═══════════════════════════════════════════════════════════
    //  2. BESTÄTIGUNG (DOI) — Webinar-Link senden
    // ═══════════════════════════════════════════════════════════

    public function onConfirm(int $webappId, int $webinarId, string $email, string $name): bool
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return false;

        // v1.5: Magic-Link — loggt ein und fuehrt in den Raum.
        $liveUrl = $this->joinUrl($webappId, $webinarId, $email, 'room', $webinar);

        // Echten gebuchten Termin der Registrierung laden (Evergreen-Slot).
        $dateStr = $this->resolveBookedDate($webinarId, $email, $webinar);

        $mailSent = $this->mail->sendByType('webinar_confirmed', $email, $name, [
            'webinar_title' => $webinar->title,
            'webinar_url'   => $liveUrl,
            'webinar_date'  => $dateStr,
        ], $webappId);

        if (!$mailSent) {
            $mailSent = $this->sendConfirmedFallback($email, $name, $webinar, $liveUrl, $dateStr);
        }

        $slug = $webinar->slug ?? 'webinar';
        $this->ar->subscribe($webappId, $email, $name, [
            'webinar_confirmed',
            'webinar_' . $slug . '_confirmed',
        ]);

        $this->logEvent($webinarId, $email, 'confirmed', $webappId);

        // v1.8: Die Community-Zugangsmail geht hier BEWUSST NICHT mehr raus.
        // Sie folgt 60 Minuten spaeter aus dem minuetlichen Cron
        // (WebinarCommunityMailQueue::sendDue), damit die Raum-Mail ihren
        // Moment allein hat. Faelligkeit haengt am 'confirmed'-Eintrag, den
        // die Zeile darueber gerade geschrieben hat — Reihenfolge ist also
        // wesentlich und darf nicht getauscht werden.

        return $mailSent;
    }

    // ═══════════════════════════════════════════════════════════
    //  3. ERINNERUNG — 24h + 1h vorher (Cronjob)
    //     v1.7: nur fuer Webinare OHNE aktiven Workshop-Funnel.
    // ═══════════════════════════════════════════════════════════

    public function sendReminders(): int
    {
        $sent = 0;
        $sent += $this->sendReminderBatch(24 * 60, 'reminder_24h');
        $sent += $this->sendReminderBatch(60, 'reminder_1h');
        return $sent;
    }

    private function sendReminderBatch(int $minutesBefore, string $eventType): int
    {
        $rows = $this->db->query(
            "SELECT wr.*, w.title, w.slug, w.webapp_id, w.video_url
             FROM webinar_registrations wr
             JOIN webinars w ON w.id = wr.webinar_id
             WHERE wr.confirmed = 1
               AND wr.selected_date IS NOT NULL
               AND wr.selected_time IS NOT NULL
               AND TIMESTAMPDIFF(MINUTE, NOW(), 
                   CONCAT(wr.selected_date, ' ', wr.selected_time, ':00')) 
                   BETWEEN ? AND ?
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log 
                   WHERE webinar_id = wr.webinar_id 
                     AND email = wr.email 
                     AND event = ?
               )" . self::NO_ACTIVE_FUNNEL,
            [max(0, $minutesBefore - 30), $minutesBefore + 30, $eventType]
        );

        $sent = 0;
        foreach ($rows as $r) {
            // v1.5: Token liegt in der Zeile -> direkt verwenden.
            $liveUrl = $this->joinUrlFromToken((int)$r->webapp_id, $r->optin_token ?? null, 'room', $r);
            $ok = $this->mail->sendByType('webinar_reminder', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $r->title,
                'webinar_url'   => $liveUrl,
                'minutes_until' => $minutesBefore,
            ], $r->webapp_id);

            if ($ok) {
                $this->logEvent((int)$r->webinar_id, $r->email, $eventType, (int)$r->webapp_id);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  4. EVERGREEN NACHHER-MAILS — pro Teilnehmer-Slot (Cronjob)
    //     Loest Replay + No-Show auf Basis selected_date/selected_time +
    //     duration_minutes aus. Fenster: Slot-Ende zwischen jetzt-48h und
    //     jetzt-{delayMin}, damit alte Registrierungen nicht rueckwirkend
    //     gemailt werden. Dedup via webinar_email_log (event-Namen bleiben
    //     'replay_sent' / 'noshow_followup' — kompatibel zum alten Weg).
    //     v1.7: nur fuer Webinare OHNE aktiven Workshop-Funnel.
    // ═══════════════════════════════════════════════════════════

    /** Replay-Link an ALLE bestaetigten Teilnehmer, deren Slot vorbei ist. */
    public function sendEvergreenReplays(int $graceMinutes = 30): int
    {
        $rows = $this->selectEndedSlots('replay_sent', $graceMinutes, /*onlyNoShow*/ false);
        $sent = 0;
        foreach ($rows as $r) {
            if (empty($r->replay_available)) continue; // nur wenn Replay erlaubt
            $replayUrl = $this->joinUrlFromToken((int)$r->webapp_id, $r->optin_token ?? null, 'replay', $r);
            $ok = $this->mail->sendByType('webinar_replay', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $r->title,
                'replay_url'    => $replayUrl,
            ], (int)$r->webapp_id);
            if ($ok) {
                $this->logEvent((int)$r->webinar_id, $r->email, 'replay_sent', (int)$r->webapp_id);
                $this->ar->subscribe((int)$r->webapp_id, $r->email, $r->name ?? '', ['webinar_replay_sent']);
                $sent++;
            }
        }
        return $sent;
    }

    /** No-Show-Follow-up (mit Pitch-Link) an Teilnehmer, die NICHT dabei waren. */
    public function sendEvergreenNoShows(int $graceMinutes = 30): int
    {
        $rows = $this->selectEndedSlots('noshow_followup', $graceMinutes, /*onlyNoShow*/ true);
        $sent = 0;
        foreach ($rows as $r) {
            $to = !empty($r->replay_available) ? 'replay' : 'room';
            $url = $this->joinUrlFromToken((int)$r->webapp_id, $r->optin_token ?? null, $to, $r);
            $ok = $this->mail->sendByType('webinar_noshow', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $r->title,
                'webinar_url'   => $url,
            ], (int)$r->webapp_id);
            if ($ok) {
                $this->logEvent((int)$r->webinar_id, $r->email, 'noshow_followup', (int)$r->webapp_id);
                $this->ar->subscribe((int)$r->webapp_id, $r->email, $r->name ?? '', ['webinar_noshow']);
                $sent++;
            }
        }
        return $sent;
    }

    /**
     * Teilnehmer-Registrierungen, deren individueller Slot vorbei ist.
     * Slot-Ende = selected_date + selected_time + duration_minutes.
     * Fenster: Slot-Ende zwischen (jetzt - 48h) und (jetzt - graceMinutes).
     *
     * v1.7: + Ausschluss von Webinaren mit aktiver WSF-Sequenz.
     * v1.5: + wr.optin_token (fuer den Magic-Link).
     */
    private function selectEndedSlots(string $eventType, int $graceMinutes, bool $onlyNoShow): array
    {
        $noShowClause = $onlyNoShow ? ' AND wr.attended = 0' : '';
        return $this->db->query(
            "SELECT wr.webinar_id, wr.email, wr.name, wr.webapp_id, wr.optin_token,
                    w.title, w.slug, w.replay_available
             FROM webinar_registrations wr
             JOIN webinars w ON w.id = wr.webinar_id
             WHERE wr.confirmed = 1
               AND wr.email IS NOT NULL AND wr.email <> ''
               AND wr.selected_date IS NOT NULL
               AND wr.selected_time IS NOT NULL
               {$noShowClause}
               AND DATE_ADD(
                     CONCAT(wr.selected_date, ' ', wr.selected_time, ':00'),
                     INTERVAL COALESCE(w.duration_minutes, 60) MINUTE
                   ) BETWEEN DATE_SUB(NOW(), INTERVAL 48 HOUR)
                         AND DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log
                   WHERE webinar_id = wr.webinar_id
                     AND email = wr.email
                     AND event = ?
               )" . self::NO_ACTIVE_FUNNEL,
            [$graceMinutes, $eventType]
        );
    }

    // ═══════════════════════════════════════════════════════════
    //  5. REPLAY (Legacy, ID-basiert) — Link nach Webinar-Ende
    //     Manuell vom Admin ausgeloest — bewusst OHNE Funnel-Sperre.
    // ═══════════════════════════════════════════════════════════

    public function sendReplayEmails(int $webinarId): int
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar || !$webinar->replay_available) return 0;

        $rows = $this->db->query(
            "SELECT wr.email, wr.name, wr.webapp_id, wr.optin_token
             FROM webinar_registrations wr
             WHERE wr.webinar_id = ? AND wr.confirmed = 1
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log 
                   WHERE webinar_id = ? AND email = wr.email AND event = 'replay_sent'
               )",
            [$webinarId, $webinarId]
        );

        $sent = 0;
        foreach ($rows as $r) {
            $replayUrl = $this->joinUrlFromToken((int)$webinar->webapp_id, $r->optin_token ?? null, 'replay', $webinar);
            $ok = $this->mail->sendByType('webinar_replay', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $webinar->title,
                'replay_url'    => $replayUrl,
            ], $webinar->webapp_id);

            if ($ok) {
                $this->logEvent($webinarId, $r->email, 'replay_sent', (int)$webinar->webapp_id);
                $this->ar->subscribe($webinar->webapp_id, $r->email, $r->name ?? '', [
                    'webinar_replay_sent',
                ]);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  6. NO-SHOW (Legacy, ID-basiert) — Follow-up für Nicht-Teilnehmer
    //     Manuell vom Admin ausgeloest — bewusst OHNE Funnel-Sperre.
    // ═══════════════════════════════════════════════════════════

    public function sendNoShowFollowUp(int $webinarId): int
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return 0;

        $rows = $this->db->query(
            "SELECT wr.email, wr.name, wr.webapp_id, wr.optin_token
             FROM webinar_registrations wr
             WHERE wr.webinar_id = ? AND wr.confirmed = 1 AND wr.attended = 0
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log 
                   WHERE webinar_id = ? AND email = wr.email AND event = 'noshow_followup'
               )",
            [$webinarId, $webinarId]
        );

        $sent = 0;
        foreach ($rows as $r) {
            // NoShow bekommt Replay-Link wenn verfuegbar, sonst Live-Link
            $to = $webinar->replay_available ? 'replay' : 'room';
            $url = $this->joinUrlFromToken((int)$webinar->webapp_id, $r->optin_token ?? null, $to, $webinar);

            $ok = $this->mail->sendByType('webinar_noshow', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $webinar->title,
                'webinar_url'   => $url,
            ], $webinar->webapp_id);

            if ($ok) {
                $this->logEvent($webinarId, $r->email, 'noshow_followup', (int)$webinar->webapp_id);
                $this->ar->subscribe($webinar->webapp_id, $r->email, $r->name ?? '', [
                    'webinar_noshow',
                ]);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  URL BUILDER
    // ═══════════════════════════════════════════════════════════

    /**
     * v1.5: Magic-Link. Sucht den Registrierungs-Token zur Adresse und baut
     * /zugang?t=…&to=… — der Klick loggt ein und leitet ans Ziel weiter.
     */
    private function joinUrl(int $webappId, int $webinarId, string $email, string $to, object $webinar): string
    {
        $token = null;
        try {
            $reg = $this->db->queryOne(
                "SELECT optin_token FROM webinar_registrations
                 WHERE webinar_id = ? AND email = ? AND optin_token IS NOT NULL
                 ORDER BY id DESC LIMIT 1",
                [$webinarId, $email]
            );
            $token = $reg->optin_token ?? null;
        } catch (\Throwable $e) {
            error_log('[WebinarEmail] joinUrl lookup: ' . $e->getMessage());
        }
        return $this->joinUrlFromToken($webappId, $token, $to, $webinar);
    }

    /**
     * Baut den Magic-Link aus einem bereits vorliegenden Token. Ohne Token
     * (Alt-Datensaetze) Rueckfall auf den bisherigen Direkt-Link, damit nie
     * eine Mail ohne funktionierenden Link rausgeht.
     */
    private function joinUrlFromToken(int $webappId, ?string $token, string $to, object $webinar): string
    {
        $host = $this->host($webappId);
        $token = trim((string)$token);
        if ($token !== '') {
            $to = in_array($to, ['room', 'replay', 'feed'], true) ? $to : 'feed';
            return "https://{$host}/zugang?t=" . urlencode($token) . "&to=" . $to;
        }
        $slug = $webinar->slug ?? ($webinar->id ?? '');
        $page = ($to === 'replay') ? 'replay' : 'live';
        return "https://{$host}/w/{$slug}/{$page}";
    }

    private function host(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════

    private function loadWebinar(int $id): ?object
    {
        return $this->db->queryOne("SELECT * FROM webinars WHERE id = ?", [$id]);
    }

    private function formatDate(object $webinar): string
    {
        if (!empty($webinar->scheduled_at)) {
            return date('d.m.Y \u\m H:i \U\h\r', strtotime($webinar->scheduled_at));
        }
        return ($webinar->type ?? '') === 'evergreen' ? 'Dein gewählter Termin' : '';
    }

    /**
     * Liefert den Termin-Text fuer die Bestaetigungsmail. Bevorzugt den
     * tatsaechlich gebuchten Slot (selected_date/selected_time der juengsten
     * Registrierung), faellt sonst auf formatDate() zurueck.
     */
    private function resolveBookedDate(int $webinarId, string $email, object $webinar): string
    {
        try {
            $reg = $this->db->queryOne(
                "SELECT selected_date, selected_time FROM webinar_registrations
                 WHERE webinar_id = ? AND email = ?
                 ORDER BY id DESC LIMIT 1",
                [$webinarId, $email]
            );
        } catch (\Throwable $e) {
            $reg = null;
        }

        if ($reg && !empty($reg->selected_date) && !empty($reg->selected_time)) {
            $ts = strtotime($reg->selected_date . ' ' . $reg->selected_time);
            if ($ts) {
                $days   = ['So.','Mo.','Di.','Mi.','Do.','Fr.','Sa.'];
                $dow    = $days[(int)date('w', $ts)] ?? '';
                return trim($dow . ' ' . date('d.m.Y \u\m H:i \U\h\r', $ts));
            }
        }
        return $this->formatDate($webinar);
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
            error_log("WebinarEmailService::logEvent error: " . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  FALLBACK EMAILS
    // ═══════════════════════════════════════════════════════════

    private function sendDoiFallback(string $email, string $name, object $w, string $url): bool
    {
        return $this->mail->send($email, $name, "Bitte bestätigen: {$w->title}",
            "<p>Hallo {$name},</p>
            <p>bitte bestätige deine Anmeldung zum Webinar <strong>{$w->title}</strong>:</p>
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Anmeldung bestätigen</a></p>
            <p style='color:#94a3b8;font-size:13px;'>Link gültig für 48 Stunden.</p>"
        );
    }

    private function sendConfirmedFallback(string $email, string $name, object $w, string $url, string $dateStr = ''): bool
    {
        $dateBlock = $dateStr !== ''
            ? "<div style='background:#f1f5f9;border-radius:8px;padding:14px 18px;margin:16px 0;font-size:15px;color:#1e293b;'><strong>📅 Dein Termin:</strong> {$dateStr}</div>"
            : '';
        return $this->mail->send($email, $name, "Du bist dabei: {$w->title} ✅",
            "<p>Hallo {$name},</p>
            <p>deine Anmeldung zum Webinar <strong>{$w->title}</strong> ist bestätigt!</p>
            {$dateBlock}
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Zum Webinar-Raum 🎬</a></p>
            <p style='font-size:13px;color:#64748b;'>Dieser Link ist persönlich — bitte nicht weitergeben, er öffnet deinen Zugang.</p>
            <p style='font-size:13px;color:#64748b;'>Falls der Button nicht funktioniert, kopiere diesen Link in deinen Browser:<br><a href='{$url}' style='color:#1E40AF;word-break:break-all;'>{$url}</a></p>
            <p style='color:#64748b;font-size:13px;'>Tipp: Setze dir eine Erinnerung im Kalender.</p>"
        );
    }
}

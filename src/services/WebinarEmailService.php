<?php
/**
 * glulando.de — Webinar Email Service v1.0
 * 
 * Orchestriert zwei Kanäle:
 * 1. Mailjet (Plattform): Transaktionale Emails (DOI, Webinar-Link, Replay)
 * 2. Admin-Autoresponder: Kontakt + Tags pushen (Erinnerungen macht der Autoresponder)
 *
 * Trigger-Punkte:
 *   - onRegister()    → DOI-Email senden + Kontakt an Autoresponder mit Tag
 *   - onConfirm()     → Webinar-Link senden + "confirmed" Tag pushen
 *   - onReminder()    → Erinnerungs-Email (24h + 1h vorher) via Cronjob
 *   - onReplay()      → Replay-Link senden + "replay_sent" Tag pushen
 *   - onNoShow()      → Follow-up für Nicht-Teilnehmer
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarEmailService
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

    // ═══════════════════════════════════════════════════════════
    //  1. REGISTRIERUNG — DOI + Autoresponder Tag
    // ═══════════════════════════════════════════════════════════

    public function onRegister(int $webappId, int $webinarId, string $email, string $name, string $confirmUrl): bool
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return false;

        // 1. DOI-Email via Mailjet (Plattform)
        $mailSent = $this->mail->sendByType('webinar_doi', $email, $name, [
            'webinar_title' => $webinar->title,
            'confirm_url'   => $confirmUrl,
            'webinar_date'  => $this->formatDate($webinar),
        ], $webappId);

        // Fallback wenn kein Template
        if (!$mailSent) {
            $mailSent = $this->sendDoiFallback($email, $name, $webinar, $confirmUrl);
        }

        // 2. Kontakt an Admin-Autoresponder mit Tag
        $slug = $webinar->slug ?? 'webinar';
        $this->ar->subscribe($webappId, $email, $name, [
            'webinar_registered',
            'webinar_' . $slug,
        ]);

        // 3. Event loggen
        $this->logEvent($webinarId, $email, 'registered');

        return $mailSent;
    }

    // ═══════════════════════════════════════════════════════════
    //  2. BESTÄTIGUNG (DOI) — Webinar-Link senden
    // ═══════════════════════════════════════════════════════════

    public function onConfirm(int $webappId, int $webinarId, string $email, string $name): bool
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return false;

        $webinarUrl = $this->buildWebinarUrl($webappId, $webinar);

        // 1. Bestätigungs-Email mit Webinar-Link via Mailjet
        $mailSent = $this->mail->sendByType('webinar_confirmed', $email, $name, [
            'webinar_title' => $webinar->title,
            'webinar_url'   => $webinarUrl,
            'webinar_date'  => $this->formatDate($webinar),
        ], $webappId);

        if (!$mailSent) {
            $mailSent = $this->sendConfirmedFallback($email, $name, $webinar, $webinarUrl);
        }

        // 2. Tag an Autoresponder
        $slug = $webinar->slug ?? 'webinar';
        $this->ar->subscribe($webappId, $email, $name, [
            'webinar_confirmed',
            'webinar_' . $slug . '_confirmed',
        ]);

        $this->logEvent($webinarId, $email, 'confirmed');
        return $mailSent;
    }

    // ═══════════════════════════════════════════════════════════
    //  3. ERINNERUNG — 24h + 1h vorher (Cronjob)
    // ═══════════════════════════════════════════════════════════

    public function sendReminders(): int
    {
        $sent = 0;

        // 24h Erinnerung
        $sent += $this->sendReminderBatch(24 * 60, 'reminder_24h');

        // 1h Erinnerung
        $sent += $this->sendReminderBatch(60, 'reminder_1h');

        return $sent;
    }

    private function sendReminderBatch(int $minutesBefore, string $eventType): int
    {
        // Registrierungen mit gewähltem Termin in X Minuten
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
               )",
            [max(0, $minutesBefore - 30), $minutesBefore + 30, $eventType]
        );

        $sent = 0;
        foreach ($rows as $r) {
            $webinarUrl = $this->buildWebinarUrl($r->webapp_id, $r);
            $ok = $this->mail->sendByType('webinar_reminder', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $r->title,
                'webinar_url'   => $webinarUrl,
                'minutes_until' => $minutesBefore,
            ], $r->webapp_id);

            if ($ok) {
                $this->logEvent($r->webinar_id, $r->email, $eventType);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  4. REPLAY — Link senden nach Webinar-Ende
    // ═══════════════════════════════════════════════════════════

    public function sendReplayEmails(int $webinarId): int
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar || !$webinar->replay_available) return 0;

        $rows = $this->db->query(
            "SELECT wr.email, wr.name, wr.webapp_id 
             FROM webinar_registrations wr
             WHERE wr.webinar_id = ? AND wr.confirmed = 1
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log 
                   WHERE webinar_id = ? AND email = wr.email AND event = 'replay_sent'
               )",
            [$webinarId, $webinarId]
        );

        $replayUrl = $this->buildWebinarUrl($webinar->webapp_id, $webinar) . '?replay=1';
        $sent = 0;

        foreach ($rows as $r) {
            $ok = $this->mail->sendByType('webinar_replay', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $webinar->title,
                'replay_url'    => $replayUrl,
            ], $webinar->webapp_id);

            if ($ok) {
                $this->logEvent($webinarId, $r->email, 'replay_sent');

                // Autoresponder Tag
                $this->ar->subscribe($webinar->webapp_id, $r->email, $r->name ?? '', [
                    'webinar_replay_sent',
                ]);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  5. NO-SHOW — Follow-up für Nicht-Teilnehmer
    // ═══════════════════════════════════════════════════════════

    public function sendNoShowFollowUp(int $webinarId): int
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return 0;

        // Registriert + confirmed, aber nicht attended
        $rows = $this->db->query(
            "SELECT wr.email, wr.name, wr.webapp_id
             FROM webinar_registrations wr
             WHERE wr.webinar_id = ? AND wr.confirmed = 1 AND wr.attended = 0
               AND NOT EXISTS (
                   SELECT 1 FROM webinar_email_log 
                   WHERE webinar_id = ? AND email = wr.email AND event = 'noshow_followup'
               )",
            [$webinarId, $webinarId]
        );

        $webinarUrl = $this->buildWebinarUrl($webinar->webapp_id, $webinar);
        $sent = 0;

        foreach ($rows as $r) {
            $ok = $this->mail->sendByType('webinar_noshow', $r->email, $r->name ?: 'Teilnehmer', [
                'webinar_title' => $webinar->title,
                'webinar_url'   => $webinarUrl,
            ], $webinar->webapp_id);

            if ($ok) {
                $this->logEvent($webinarId, $r->email, 'noshow_followup');
                $this->ar->subscribe($webinar->webapp_id, $r->email, $r->name ?? '', [
                    'webinar_noshow',
                ]);
                $sent++;
            }
        }
        return $sent;
    }

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════

    private function loadWebinar(int $id): ?object
    {
        return $this->db->queryOne("SELECT * FROM webinars WHERE id = ?", [$id]);
    }

    private function buildWebinarUrl(int $webappId, object $webinar): string
    {
        $webapp = $this->db->queryOne(
            "SELECT subdomain FROM webapps WHERE id = ?", [$webappId]
        );
        $host = $webapp ? ($webapp->subdomain . '.glulando.de') : 'glulando.de';
        return "https://{$host}/webinars/" . ($webinar->id ?? $webinar->webinar_id);
    }

    private function formatDate(object $webinar): string
    {
        if (!empty($webinar->scheduled_at)) {
            return date('d.m.Y \u\m H:i \U\h\r', strtotime($webinar->scheduled_at));
        }
        if ($webinar->type === 'evergreen') {
            return 'Dein gewaehlter Termin';
        }
        return '';
    }

    private function logEvent(int $webinarId, string $email, string $event): void
    {
        try {
            $this->db->insert('webinar_email_log', [
                'webinar_id' => $webinarId,
                'email'      => $email,
                'event'      => $event,
            ]);
        } catch (\Throwable $e) {
            error_log("WebinarEmailService::logEvent error: " . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  FALLBACK EMAILS (wenn kein DB-Template)
    // ═══════════════════════════════════════════════════════════

    private function sendDoiFallback(string $email, string $name, object $w, string $url): bool
    {
        $subject = "Bitte bestaetigen: {$w->title}";
        $html = $this->mail->send($email, $name, $subject,
            "<p>Hallo {$name},</p>
            <p>bitte bestaetigen deine Anmeldung zum Webinar <strong>{$w->title}</strong>:</p>
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Anmeldung bestaetigen</a></p>
            <p style='color:#94a3b8;font-size:13px;'>Link gueltig fuer 48 Stunden.</p>"
        );
        return $html;
    }

    private function sendConfirmedFallback(string $email, string $name, object $w, string $url): bool
    {
        $subject = "Du bist dabei: {$w->title} ✅";
        return $this->mail->send($email, $name, $subject,
            "<p>Hallo {$name},</p>
            <p>deine Anmeldung zum Webinar <strong>{$w->title}</strong> ist bestaetigt!</p>
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Zum Webinar</a></p>
            <p style='color:#64748b;font-size:13px;'>Tipp: Setze dir eine Erinnerung im Kalender.</p>"
        );
    }
}

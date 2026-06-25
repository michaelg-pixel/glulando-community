<?php
/**
 * glulando.de — Webinar Email Service v1.2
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

        $liveUrl = $this->buildFunnelUrl($webappId, $webinar, 'live', $email);

        $mailSent = $this->mail->sendByType('webinar_confirmed', $email, $name, [
            'webinar_title' => $webinar->title,
            'webinar_url'   => $liveUrl,
            'webinar_date'  => $this->formatDate($webinar),
        ], $webappId);

        if (!$mailSent) {
            $mailSent = $this->sendConfirmedFallback($email, $name, $webinar, $liveUrl);
        }

        $slug = $webinar->slug ?? 'webinar';
        $this->ar->subscribe($webappId, $email, $name, [
            'webinar_confirmed',
            'webinar_' . $slug . '_confirmed',
        ]);

        $this->logEvent($webinarId, $email, 'confirmed', $webappId);
        return $mailSent;
    }

    // ═══════════════════════════════════════════════════════════
    //  3. ERINNERUNG — 24h + 1h vorher (Cronjob)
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
               )",
            [max(0, $minutesBefore - 30), $minutesBefore + 30, $eventType]
        );

        $sent = 0;
        foreach ($rows as $r) {
            $liveUrl = $this->buildFunnelUrl($r->webapp_id, $r, 'live', $r->email);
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

        $sent = 0;
        foreach ($rows as $r) {
            $replayUrl = $this->buildFunnelUrl($webinar->webapp_id, $webinar, 'replay', $r->email);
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
    //  5. NO-SHOW — Follow-up für Nicht-Teilnehmer
    // ═══════════════════════════════════════════════════════════

    public function sendNoShowFollowUp(int $webinarId): int
    {
        $webinar = $this->loadWebinar($webinarId);
        if (!$webinar) return 0;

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

        $sent = 0;
        foreach ($rows as $r) {
            // NoShow bekommt Replay-Link wenn verfuegbar, sonst Live-Link
            $url = $webinar->replay_available
                ? $this->buildFunnelUrl($webinar->webapp_id, $webinar, 'replay', $r->email)
                : $this->buildFunnelUrl($webinar->webapp_id, $webinar, 'live', $r->email);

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
    //  URL BUILDER — Funnel-URLs mit Email-Tracking
    // ═══════════════════════════════════════════════════════════

    private function buildFunnelUrl(int $webappId, object $webinar, string $page, string $email = ''): string
    {
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $host = $webapp ? ($webapp->subdomain . '.glulando.de') : 'glulando.de';
        $slug = $webinar->slug ?? $webinar->id;
        $url = "https://{$host}/w/{$slug}/{$page}";
        if ($email) {
            $url .= '?email=' . urlencode($email);
        }
        return $url;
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
        return ($webinar->type ?? '') === 'evergreen' ? 'Dein gewaehlter Termin' : '';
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
        return $this->mail->send($email, $name, "Bitte bestaetigen: {$w->title}",
            "<p>Hallo {$name},</p>
            <p>bitte bestaetigen deine Anmeldung zum Webinar <strong>{$w->title}</strong>:</p>
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Anmeldung bestaetigen</a></p>
            <p style='color:#94a3b8;font-size:13px;'>Link gueltig fuer 48 Stunden.</p>"
        );
    }

    private function sendConfirmedFallback(string $email, string $name, object $w, string $url): bool
    {
        return $this->mail->send($email, $name, "Du bist dabei: {$w->title} ✅",
            "<p>Hallo {$name},</p>
            <p>deine Anmeldung zum Webinar <strong>{$w->title}</strong> ist bestaetigt!</p>
            <p><a href='{$url}' style='background:#1E40AF;color:#fff;padding:12px 24px;border-radius:6px;text-decoration:none;font-weight:600;display:inline-block;'>Zum Webinar</a></p>
            <p style='color:#64748b;font-size:13px;'>Tipp: Setze dir eine Erinnerung im Kalender.</p>"
        );
    }
}

<?php
/**
 * glulando.de — BookingMailService v1.2 (Phase 2 Terminbuchung)
 * v1.2: guestReminder($et, $a, 'day'|'soon') — 'soon' = Kurz-Erinnerung kurz vor Termin.
 * v1.1: + Antworten auf Custom-Fragen (answers_json) in der Host-Mail.
 * Transaktionale Mails via MailService (Mailjet):
 *  - Gast: Bestaetigung (Meet-Link, Google-Kalender-Link, Storno-Link)
 *  - Host (Admin/Ersteller des Termin-Typs): Neue Buchung / Gast hat storniert
 *  - Gast: Absage durch Host / 24h-Erinnerung + Kurz-Erinnerung (Cron)
 * Alle Methoden werfen nie — Fehler werden geloggt (Buchung darf nie an Mail scheitern).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BookingMailService
{
    private MailService $mail;
    private Database $db;

    private const WD = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'];

    public function __construct()
    {
        $this->mail = new MailService();
        $this->db = Database::getInstance();
    }

    /* ─── Public API (alle fail-safe) ─── */

    public function onBooked(object $et, array $a): void
    {
        $this->safe(fn() => $this->guestConfirmation($et, $a));
        $this->safe(fn() => $this->hostNotify($et, $a, 'new'));
    }

    public function onGuestCancelled(object $et, array $a): void
    {
        $this->safe(fn() => $this->hostNotify($et, $a, 'cancelled'));
    }

    public function onHostCancelled(object $et, array $a): void
    {
        $this->safe(fn() => $this->guestCancelled($et, $a));
    }

    /** $kind: 'day' = Vortag (24h), 'soon' = kurz vor Termin */
    public function guestReminder(object $et, array $a, string $kind = 'day'): void
    {
        $this->safe(function () use ($et, $a, $kind) {
            $soon = $kind === 'soon';
            $time = $this->timeOf($a['starts_at']);
            $subject = $soon
                ? "Gleich geht's los: {$et->title} um {$time} Uhr"
                : "Erinnerung: {$et->title} morgen um {$time} Uhr";
            $intro = $soon
                ? "dein Termin <strong>" . $this->esc($et->title) . "</strong> beginnt heute um {$time} Uhr:"
                : "kurze Erinnerung an deinen Termin <strong>" . $this->esc($et->title) . "</strong>:";
            $body = "<p>Hallo " . $this->esc($a['guest_name']) . ",</p>"
                  . "<p>{$intro}</p>"
                  . $this->detailsBox($et, $a)
                  . $this->meetBlock($a)
                  . "<p style='font-size:13px;color:#64748b;'>" . ($soon ? 'Doch verhindert? ' : 'Falls du nicht kannst: ')
                  . "<a href='" . $this->cancelUrl($a) . "'>Termin stornieren</a></p>";
            $head = $soon ? 'Dein Termin beginnt gleich' : 'Dein Termin morgen';
            $this->mail->send($a['guest_email'], $a['guest_name'], $subject, $this->wrap($head, $body));
        });
    }

    /* ─── Mails ─── */

    private function guestConfirmation(object $et, array $a): void
    {
        $subject = "Termin best\u{00E4}tigt: {$et->title} am " . $this->dateOf($a['starts_at']);
        $body = "<p>Hallo " . $this->esc($a['guest_name']) . ",</p>"
              . "<p>dein Termin ist best\u{00E4}tigt:</p>"
              . $this->detailsBox($et, $a)
              . $this->meetBlock($a)
              . "<p style='margin:18px 0 6px;'><a href='" . $this->gcalLink($et, $a) . "' "
              . "style='color:#4f46e5;font-weight:600;'>\u{1F4C5} Zu Google Kalender hinzuf\u{00FC}gen</a></p>"
              . "<p style='font-size:13px;color:#64748b;margin-top:18px;'>Termin absagen: "
              . "<a href='" . $this->cancelUrl($a) . "'>" . $this->cancelUrl($a) . "</a></p>";
        $this->mail->send($a['guest_email'], $a['guest_name'], $subject, $this->wrap("Termin best\u{00E4}tigt \u{2713}", $body));
    }

    private function guestCancelled(object $et, array $a): void
    {
        $subject = "Termin abgesagt: {$et->title} am " . $this->dateOf($a['starts_at']);
        $body = "<p>Hallo " . $this->esc($a['guest_name']) . ",</p>"
              . "<p>dein Termin <strong>" . $this->esc($et->title) . "</strong> am "
              . $this->fmt($a['starts_at']) . " wurde leider abgesagt.</p>"
              . "<p>Du kannst jederzeit einen neuen Termin buchen.</p>";
        $this->mail->send($a['guest_email'], $a['guest_name'], $subject, $this->wrap('Termin abgesagt', $body));
    }

    private function hostNotify(object $et, array $a, string $kind): void
    {
        $host = $this->db->queryOne("SELECT email, name FROM users WHERE id = ? LIMIT 1", [(int)$et->user_id]);
        if (!$host || empty($host->email)) return;
        $isNew = $kind === 'new';
        $subject = ($isNew ? "\u{1F4C5} Neue Buchung: " : "\u{274C} Storniert: ")
                 . $et->title . ' am ' . $this->fmt($a['starts_at']);
        $body = "<p>" . ($isNew ? 'Neue Buchung eingegangen' : 'Ein Gast hat storniert') . ":</p>"
              . $this->detailsBox($et, $a)
              . "<p><strong>Gast:</strong> " . $this->esc($a['guest_name']) . " \u{00B7} "
              . $this->esc($a['guest_email'])
              . (!empty($a['guest_phone']) ? " \u{00B7} " . $this->esc($a['guest_phone']) : '') . "</p>"
              . (!empty($a['guest_note']) ? "<p><strong>Notiz:</strong> " . $this->esc($a['guest_note']) . "</p>" : '')
              . $this->answersBlock($a)
              . ($isNew ? $this->meetBlock($a) : '');
        $this->mail->send($host->email, $host->name ?? 'Admin', $subject, $this->wrap($isNew ? 'Neue Buchung' : 'Buchung storniert', $body));
    }

    /* ─── Bausteine ─── */

    private function detailsBox(object $et, array $a): string
    {
        return "<div style='background:#f1f5f9;border-radius:8px;padding:14px 18px;margin:14px 0;font-size:14.5px;color:#1e293b;'>"
             . "<strong>" . $this->esc($et->title) . "</strong><br>"
             . "\u{1F5D3} " . $this->fmt($a['starts_at']) . " Uhr \u{00B7} " . (int)$et->duration_min . " Min. (Europe/Berlin)"
             . "</div>";
    }

    /** v1.1: Antworten auf Custom-Fragen (answers_json: [{label,answer}]) */
    private function answersBlock(array $a): string
    {
        $answers = json_decode((string)($a['answers_json'] ?? ''), true);
        if (!is_array($answers) || !$answers) return '';
        $html = "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 16px;margin:12px 0;font-size:13.5px;'>"
              . "<strong style='color:#1e293b;'>Antworten:</strong>";
        foreach ($answers as $qa) {
            if (!is_array($qa)) continue;
            $html .= "<div style='margin-top:8px;color:#64748b;'>" . $this->esc((string)($qa['label'] ?? '')) . "</div>"
                   . "<div style='color:#1e293b;'>" . $this->esc((string)($qa['answer'] ?? '')) . "</div>";
        }
        return $html . "</div>";
    }

    private function meetBlock(array $a): string
    {
        if (empty($a['meet_url'])) return '';
        $u = $this->esc($a['meet_url']);
        return "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:14px 0;'><tr>"
             . "<td style='background:#4f46e5;border-radius:8px;padding:12px 22px;'>"
             . "<a href='{$u}' style='color:#fff;text-decoration:none;font-weight:600;'>\u{1F4F9} Zum Meeting-Raum</a>"
             . "</td></tr></table>"
             . "<p style='font-size:12px;color:#94a3b8;word-break:break-all;margin:0 0 8px;'>{$u}</p>";
    }

    private function gcalLink(object $et, array $a): string
    {
        $s = str_replace([' ', '-', ':'], ['T', '', ''], substr($a['starts_at'], 0, 16)) . '00';
        $e = str_replace([' ', '-', ':'], ['T', '', ''], substr($a['ends_at'], 0, 16)) . '00';
        $details = trim(($a['meet_url'] ?? '') !== '' ? "Meeting: {$a['meet_url']}" : (string)($et->location_value ?? ''));
        return 'https://calendar.google.com/calendar/render?action=TEMPLATE'
             . '&text=' . rawurlencode((string)$et->title)
             . '&dates=' . $s . '/' . $e
             . '&ctz=Europe/Berlin'
             . '&details=' . rawurlencode($details);
    }

    private function cancelUrl(array $a): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        return 'https://' . $host . '/api/v1/booking/cancel/' . $a['cancel_token'];
    }

    /** "Mi., 15.07.2026, 14:00" */
    private function fmt(string $dt): string
    {
        $d = new \DateTime($dt, new \DateTimeZone('Europe/Berlin'));
        return self::WD[(int)$d->format('N')] . '., ' . $d->format('d.m.Y, H:i');
    }

    private function dateOf(string $dt): string { return (new \DateTime($dt))->format('d.m.Y'); }
    private function timeOf(string $dt): string { return (new \DateTime($dt))->format('H:i'); }

    private function esc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

    private function wrap(string $headline, string $body): string
    {
        return "<h2 style='margin:0 0 14px;font-size:19px;color:#1e293b;'>" . $this->esc($headline) . "</h2>"
             . "<div style='font-size:15px;line-height:1.6;color:#475569;'>" . $body . "</div>";
    }

    private function safe(callable $fn): void
    {
        try { $fn(); } catch (\Throwable $e) { error_log('BookingMailService: ' . $e->getMessage()); }
    }
}

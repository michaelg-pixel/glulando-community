<?php
/**
 * glulando.de — Booking Reminder Runner v1.1 (Terminbuchung)
 * v1.1 (03.10.2026): + Kurz-Erinnerung 30–100 Min. vor Termin (reminder_soon_sent).
 *      24h-Erinnerung entfaellt, wenn erst vor <6h gebucht wurde (Gast hat gerade
 *      die Bestaetigung bekommen) — Kurzfristbucher erhalten die Kurz-Erinnerung.
 * v1.0: 24h-Erinnerung, Fenster 23–25h (stuendlicher Cron), Flag reminder_sent.
 * Versand via BookingMailService -> MailService (Mailjet).
 * Aufruf: cli/cron-hourly.php -> runBookingReminders()
 */

use Glulando\Core\Database;
use Glulando\Services\BookingMailService;

function runBookingReminders(): void
{
    try {
        $db = Database::getInstance();
        $mail = new BookingMailService();
        $base = "SELECT a.*, et.title, et.duration_min, et.user_id, et.location_value
                 FROM booking_appointments a
                 JOIN booking_event_types et ON et.id = a.event_type_id
                 WHERE a.status = 'confirmed' ";

        // 1) Tag-vorher-Erinnerung (23–25h), nicht bei frischen Buchungen
        $day = $db->query(
            $base . "AND a.reminder_sent = 0
               AND a.starts_at BETWEEN DATE_ADD(NOW(), INTERVAL 23 HOUR)
                                   AND DATE_ADD(NOW(), INTERVAL 25 HOUR)
               AND a.created_at < DATE_SUB(NOW(), INTERVAL 6 HOUR)
             LIMIT 50"
        ) ?: [];
        $sentDay = bookingReminderSend($db, $mail, $day, 'reminder_sent', 'day');

        // 2) Kurz-Erinnerung (30–100 Min. vorher) — Fenster > 60 Min. faengt Cron-Drift ab, Flag verhindert Doppel
        $soon = $db->query(
            $base . "AND a.reminder_soon_sent = 0
               AND a.starts_at > DATE_ADD(NOW(), INTERVAL 30 MINUTE)
               AND a.starts_at <= DATE_ADD(NOW(), INTERVAL 100 MINUTE)
               AND a.created_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)
             LIMIT 50"
        ) ?: [];
        $sentSoon = bookingReminderSend($db, $mail, $soon, 'reminder_soon_sent', 'soon');

        if ($sentDay || $sentSoon) {
            error_log("BookingReminder: {$sentDay}x Vortag, {$sentSoon}x kurz vorher versendet");
        }
    } catch (\Throwable $e) {
        error_log('BookingReminder: ' . $e->getMessage());
    }
}

function bookingReminderSend(Database $db, BookingMailService $mail, array $rows, string $flag, string $kind): int
{
    $sent = 0;
    foreach ($rows as $row) {
        // Flag zuerst setzen — verhindert Doppelversand bei Mail-Timeout/Retry
        $db->execute("UPDATE booking_appointments SET {$flag} = 1 WHERE id = ?", [(int)$row->id]);
        $mail->guestReminder($row, (array)$row, $kind);
        $sent++;
    }
    return $sent;
}

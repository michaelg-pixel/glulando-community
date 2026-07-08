<?php
/**
 * glulando.de — Booking Reminder Runner v1.0 (Phase 2 Terminbuchung)
 * Sendet 24h-Erinnerungsmails an Gaeste bestaetigter Buchungen.
 * Fenster: Termine, die in 23–25h beginnen (stuendlicher Cron-Lauf).
 * Flag reminder_sent verhindert Doppelversand.
 * Aufruf: cli/cron-hourly.php -> runBookingReminders()
 */

use Glulando\Core\Database;
use Glulando\Services\BookingMailService;

function runBookingReminders(): void
{
    try {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT a.*, et.title, et.duration_min, et.user_id, et.location_value
             FROM booking_appointments a
             JOIN booking_event_types et ON et.id = a.event_type_id
             WHERE a.status = 'confirmed' AND a.reminder_sent = 0
               AND a.starts_at BETWEEN DATE_ADD(NOW(), INTERVAL 23 HOUR)
                                   AND DATE_ADD(NOW(), INTERVAL 25 HOUR)
             LIMIT 50"
        ) ?: [];
        if (!$rows) return;

        $mail = new BookingMailService();
        $sent = 0;
        foreach ($rows as $row) {
            // Flag zuerst setzen — verhindert Doppelversand bei Mail-Timeout/Retry
            $db->execute("UPDATE booking_appointments SET reminder_sent = 1 WHERE id = ?", [(int)$row->id]);
            $mail->guestReminder($row, (array)$row);
            $sent++;
        }
        if ($sent) error_log("BookingReminder: {$sent} Erinnerung(en) versendet");
    } catch (\Throwable $e) {
        error_log('BookingReminder: ' . $e->getMessage());
    }
}

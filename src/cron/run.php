<?php
/**
 * glulando.de — Cron Runner v1.0
 * Stündliche und tägliche Aufgaben.
 *
 * Aufgaben:
 * - hourly: Coaching-Sessions aktivieren wenn Termin erreicht
 * - daily:  Booking-Erinnerungen, abgelaufene Sessions beenden
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

// Dotenv laden
$dotenv = \Dotenv\Dotenv::createImmutable(__DIR__ . '/../../');
$dotenv->safeLoad();

$mode = $argv[1] ?? 'hourly';
$db = Database::getInstance();

echo "  Mode: {$mode}\n";

// ═══════════════════════════════════════════════════
// STÜNDLICH
// ═══════════════════════════════════════════════════
if ($mode === 'hourly') {

    // 1. Coaching-Sessions aktivieren wenn Termin-Datum+Zeit erreicht
    $activated = $db->execute(
        "UPDATE coaching_sessions cs
         JOIN bookings b ON b.id = cs.booking_id
         SET cs.status = 'active', cs.started_at = NOW()
         WHERE cs.status = 'scheduled'
           AND CONCAT(b.booked_date, ' ', b.booked_time_start) <= NOW()"
    );
    echo "  Sessions aktiviert: {$activated}\n";

    // 2. Buchungs-Erinnerungen (24h vorher, noch nicht gesendet)
    $reminders = $db->query(
        "SELECT b.id, b.booker_email, b.booker_name, b.booked_date, b.booked_time_start,
                b.booked_time_end, s.title as slot_title, s.meeting_url, s.meeting_type,
                s.reminder_hours_before, b.webapp_id
         FROM bookings b
         JOIN booking_slots s ON s.id = b.slot_id
         WHERE b.status = 'confirmed'
           AND b.reminder_sent = 0
           AND s.reminder_hours_before > 0
           AND TIMESTAMPDIFF(HOUR, NOW(), CONCAT(b.booked_date, ' ', b.booked_time_start)) <= s.reminder_hours_before
           AND CONCAT(b.booked_date, ' ', b.booked_time_start) > NOW()"
    );

    foreach ($reminders as $r) {
        try {
            $mail = new \Glulando\Services\MailService();
            $dateFmt = date('d.m.Y', strtotime($r->booked_date));
            $hours = (int)($r->reminder_hours_before ?? 24);

            $sent = $mail->sendBookingReminder($r->booker_email, $r->booker_name, [
                'slot_title' => $r->slot_title,
                'date' => $dateFmt,
                'time' => $r->booked_time_start . ' – ' . $r->booked_time_end . ' Uhr',
                'meeting_url' => $r->meeting_url ?? '',
            ], $hours, (int)$r->webapp_id);

            $db->execute("UPDATE bookings SET reminder_sent = 1 WHERE id = ?", [$r->id]);
            echo "  Erinnerung gesendet: #{$r->id} → {$r->booker_email}\n";
        } catch (\Throwable $e) {
            echo "  Erinnerung Fehler #{$r->id}: " . $e->getMessage() . "\n";
        }
    }
    echo "  Erinnerungen: " . count($reminders) . "\n";
}

// ═══════════════════════════════════════════════════
// TÄGLICH (morgens um 6 Uhr)
// ═══════════════════════════════════════════════════
if ($mode === 'daily') {

    // 1. Abgelaufene Sessions beenden (Termin war gestern oder früher)
    $ended = $db->execute(
        "UPDATE coaching_sessions cs
         JOIN bookings b ON b.id = cs.booking_id
         SET cs.status = 'completed', cs.ended_at = NOW()
         WHERE cs.status = 'active'
           AND b.booked_date < CURDATE()"
    );
    echo "  Sessions beendet: {$ended}\n";

    // 2. Abgelaufene Buchungen auf completed setzen
    $completedBookings = $db->execute(
        "UPDATE bookings SET status = 'completed'
         WHERE status = 'confirmed'
           AND booked_date < CURDATE()"
    );
    echo "  Buchungen completed: {$completedBookings}\n";

    // 3. Statistik
    $totalSessions = $db->queryOne("SELECT COUNT(*) as c FROM coaching_sessions")->c ?? 0;
    $activeSessions = $db->queryOne("SELECT COUNT(*) as c FROM coaching_sessions WHERE status = 'active'")->c ?? 0;
    echo "  Sessions gesamt: {$totalSessions}, aktiv: {$activeSessions}\n";
}

echo "  Fertig.\n";

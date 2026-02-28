<?php
/**
 * glulando.de — Booking Reminder (Cronjob)
 * Sendet Erinnerungen für Termine in den nächsten 24h.
 *
 * Aufruf: php /var/www/glulando/scripts/booking-reminder.php
 * Crontab: Stündlich via cron.sh hourly
 */

require_once __DIR__ . '/../htdocs/glulando.de/vendor/autoload.php';

// .env laden
$envFile = __DIR__ . '/../htdocs/glulando.de/.env';
if (!file_exists($envFile)) {
    $envFile = dirname(__DIR__) . '/.env';
}
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            putenv(trim($line));
        }
    }
}

use Glulando\Core\Database;
use Glulando\Services\MailService;

$db   = Database::getInstance();
$mail = new MailService();

$sent   = 0;
$errors = 0;

// Termine die in 1-24 Stunden stattfinden und noch keine Erinnerung bekommen haben
$bookings = $db->query(
    "SELECT b.id, b.booker_user_id, b.booker_name, b.booker_email,
            b.booked_date, b.booked_time_start, b.booked_time_end, b.status,
            b.webapp_id,
            bs.title AS slot_title, bs.duration_minutes
     FROM bookings b
     JOIN booking_slots bs ON bs.id = b.slot_id
     WHERE b.status = 'confirmed'
       AND b.reminder_sent = 0
       AND CONCAT(b.booked_date, ' ', b.booked_time_start) BETWEEN NOW() + INTERVAL 1 HOUR AND NOW() + INTERVAL 24 HOUR
     ORDER BY b.booked_date, b.booked_time_start"
);

echo "[" . date('Y-m-d H:i:s') . "] Booking-Reminder: " . count($bookings) . " Termine gefunden.\n";

foreach ($bookings as $b) {
    $bookingDatetime = strtotime("{$b->booked_date} {$b->booked_time_start}");
    $hoursUntil = max(1, round(($bookingDatetime - time()) / 3600));

    $success = $mail->sendBookingReminder(
        $b->booker_email,
        $b->booker_name,
        [
            'slot_title' => $b->slot_title,
            'date'       => date('d.m.Y', strtotime($b->booked_date)),
            'time'       => substr($b->booked_time_start, 0, 5),
            'duration'   => $b->duration_minutes ?? 30,
        ],
        (int) $hoursUntil,
        (int) $b->webapp_id
    );

    if ($success) {
        $db->execute("UPDATE bookings SET reminder_sent = 1 WHERE id = ?", [$b->id]);
        $sent++;
        echo "  ✅ {$b->booker_name} ({$b->booker_email}) — {$b->slot_title} in {$hoursUntil}h\n";
    } else {
        $errors++;
        echo "  ❌ {$b->booker_name} ({$b->booker_email}) — Senden fehlgeschlagen\n";
    }
}

echo "[" . date('Y-m-d H:i:s') . "] Booking-Reminder done: {$sent} gesendet, {$errors} Fehler.\n";

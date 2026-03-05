<?php
/**
 * glulando.de — Cron Runner v1.1
 * Stündliche und tägliche Aufgaben.
 *
 * Aufgaben:
 * - hourly: Coaching-Sessions aktivieren wenn Termin erreicht
 * - daily:  Booking-Erinnerungen, abgelaufene Sessions beenden,
 *           fal.ai Guthaben-Monitoring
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

    // ─────────────────────────────────────────────
    // 4. fal.ai Guthaben-Monitoring
    // ─────────────────────────────────────────────
    checkFalAiBalance($db);
}

echo "  Fertig.\n";


// ═══════════════════════════════════════════════════
// fal.ai BALANCE CHECK
// ═══════════════════════════════════════════════════
function checkFalAiBalance(Database $db): void
{
    $apiKey = $_ENV['FAL_API_KEY'] ?? '';
    if (empty($apiKey)) {
        echo "  fal.ai: kein API-Key in .env (FAL_API_KEY)\n";
        return;
    }

    // Guthaben abrufen
    $ch = curl_init('https://fal.run/fal-ai/billing/balance');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ["Authorization: Key {$apiKey}"],
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode !== 200 || !$response) {
        echo "  fal.ai: Balance-Abruf fehlgeschlagen (HTTP {$httpCode})\n";
        return;
    }

    $data    = json_decode($response, true);
    $balance = (float)($data['balance'] ?? 0);
    $threshold = (float)($_ENV['FAL_BALANCE_THRESHOLD'] ?? 50);

    echo "  fal.ai Guthaben: \${$balance}\n";

    // Unter Schwellenwert? → Alert-Email an SuperAdmin
    if ($balance < $threshold) {
        $adminEmail = $_ENV['SUPERADMIN_EMAIL'] ?? 'michael@glulando.de';
        $mail = new \Glulando\Services\MailService();
        $mail->sendRaw($adminEmail, 'SuperAdmin', '⚠️ fal.ai Guthaben niedrig', "
            <h2>⚠️ fal.ai Guthaben-Warnung</h2>
            <p>Aktuelles Guthaben: <strong>\${$balance}</strong></p>
            <p>Schwellenwert: \${$threshold}</p>
            <p>Bitte sofort aufladen: <a href='https://fal.ai/dashboard/billing'>fal.ai Billing</a></p>
        ");
        echo "  fal.ai: Warn-Email gesendet an {$adminEmail}\n";

        // Warnung in DB loggen
        $db->execute(
            "INSERT INTO platform_settings (setting_key, setting_value, updated_at)
             VALUES ('fal_balance_last_warning', ?, NOW())
             ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()",
            [(string)$balance, (string)$balance]
        );
    }
}

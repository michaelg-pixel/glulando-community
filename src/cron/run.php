<?php
/**
 * glulando.de — Cron Runner v1.2
 * Stündliche, tägliche und wöchentliche Aufgaben.
 *
 * Aufgaben:
 * - hourly:  Coaching-Sessions aktivieren, Buchungs-Erinnerungen
 * - daily:   Abgelaufene Sessions/Buchungen beenden, fal.ai Balance
 * - weekly:  Stripe Payout Gebühren abrufen → lexoffice Belege
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

// .env manuell laden (kein vlucas/phpdotenv benötigt)
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $val;
            putenv("{$key}={$val}");
        }
    }
}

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

            $mail->sendBookingReminder($r->booker_email, $r->booker_name, [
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

    // 1. Abgelaufene Sessions beenden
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

    // 4. fal.ai Guthaben-Monitoring
    checkFalAiBalance($db);
}

// ═══════════════════════════════════════════════════
// WÖCHENTLICH (Sonntag morgens)
// ═══════════════════════════════════════════════════
if ($mode === 'weekly') {
    syncStripePayoutFees($db);
}

echo "  Fertig.\n";


// ═══════════════════════════════════════════════════
// STRIPE PAYOUT FEES SYNC
// ═══════════════════════════════════════════════════
function syncStripePayoutFees(Database $db): void
{
    // Payouts mit fee_cents = 0 und status = paid → Gebühren nachladen
    $pendingPayouts = $db->query(
        "SELECT id, stripe_payout_id, amount_cents, lexoffice_status
         FROM stripe_payouts
         WHERE fee_cents = 0 AND status = 'paid'
         ORDER BY created_at DESC LIMIT 20"
    );

    if (empty($pendingPayouts)) {
        echo "  Stripe Fees: Keine offenen Payouts\n";
        return;
    }

    // Stripe Key laden
    $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
    $stripeKey = $row->value ?? (getenv('STRIPE_SECRET_KEY') ?: '');
    if (empty($stripeKey)) {
        echo "  Stripe Fees: Kein Stripe-Key konfiguriert\n";
        return;
    }

    $updated = 0;
    foreach ($pendingPayouts as $p) {
        $fees = fetchPayoutFees($stripeKey, $p->stripe_payout_id);
        if ($fees === null) {
            echo "  Stripe Fees: API-Fehler für {$p->stripe_payout_id}\n";
            continue;
        }

        $netCents = $p->amount_cents - $fees;
        $db->execute(
            "UPDATE stripe_payouts SET fee_cents = ?, net_cents = ?, updated_at = NOW() WHERE id = ?",
            [$fees, $netCents, $p->id]
        );

        echo "  Payout {$p->stripe_payout_id}: Gebühren {$fees} Cent\n";

        // Wenn lexoffice-Belege noch pending → jetzt erstellen
        if ($p->lexoffice_status === 'pending' && $fees > 0) {
            createLexofficeBelege($db, $p, $fees, $netCents);
        }

        $updated++;
        usleep(200000); // 200ms Pause → Stripe Rate Limit
    }

    echo "  Stripe Fees: {$updated} Payouts aktualisiert\n";
}

/**
 * Stripe Balance Transactions für einen Payout abrufen und Gebühren summieren
 */
function fetchPayoutFees(string $stripeKey, string $payoutId): ?int
{
    $totalFees = 0;
    $hasMore = true;
    $startingAfter = '';

    while ($hasMore) {
        $url = "https://api.stripe.com/v1/balance_transactions?payout={$payoutId}&limit=100";
        if ($startingAfter) {
            $url .= "&starting_after={$startingAfter}";
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$stripeKey}"],
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) return null;

        $data = json_decode($body, true);
        if (!isset($data['data'])) return null;

        foreach ($data['data'] as $txn) {
            $totalFees += abs((int)($txn['fee'] ?? 0));
            $startingAfter = $txn['id'];
        }

        $hasMore = $data['has_more'] ?? false;
    }

    return $totalFees;
}

/**
 * lexoffice Belege erstellen nachdem Gebühren bekannt sind
 */
function createLexofficeBelege(Database $db, object $payout, int $feeCents, int $netCents): void
{
    try {
        $lex = new \Glulando\Services\LexofficeService();
        if (!$lex->isConfigured()) return;

        $result = $lex->createPayoutVouchers([
            'stripe_payout_id' => $payout->stripe_payout_id,
            'amount_cents' => $payout->amount_cents,
            'fee_cents' => $feeCents,
            'net_cents' => $netCents,
            'arrival_date' => $payout->arrival_date ?? date('Y-m-d'),
        ]);

        if ($result && $result['status'] === 'created') {
            $voucherIds = json_encode(array_filter([
                'credit_note' => $result['credit_note_id'] ?? null,
                'expense' => $result['expense_id'] ?? null,
            ]));
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_voucher_id = ?, lexoffice_status = 'created', error_message = NULL WHERE id = ?",
                [$voucherIds, $payout->id]
            );
            echo "  lexoffice Belege erstellt für {$payout->stripe_payout_id}\n";
        } else {
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_status = 'error', error_message = 'Cron: Erstellung fehlgeschlagen' WHERE id = ?",
                [$payout->id]
            );
        }
    } catch (\Throwable $e) {
        echo "  lexoffice Fehler: " . $e->getMessage() . "\n";
    }
}


// ═══════════════════════════════════════════════════
// fal.ai BALANCE CHECK
// ═══════════════════════════════════════════════════
function checkFalAiBalance(Database $db): void
{
    $apiKey = $_ENV['FAL_API_KEY'] ?? '';
    if (empty($apiKey)) {
        echo "  fal.ai: kein FAL_API_KEY in .env — übersprungen\n";
        return;
    }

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

    $data      = json_decode($response, true);
    $balance   = (float)($data['balance'] ?? 0);
    $threshold = (float)($_ENV['FAL_BALANCE_THRESHOLD'] ?? 50);

    echo "  fal.ai Guthaben: \${$balance}\n";

    if ($balance < $threshold) {
        $adminEmail = $_ENV['SUPERADMIN_EMAIL'] ?? 'michael@glulando.de';
        try {
            $mail = new \Glulando\Services\MailService();
            $mail->sendRaw($adminEmail, 'SuperAdmin', '⚠️ fal.ai Guthaben niedrig', "
                <h2>⚠️ fal.ai Guthaben-Warnung</h2>
                <p>Aktuelles Guthaben: <strong>\${$balance}</strong></p>
                <p>Schwellenwert: \${$threshold}</p>
                <p><a href='https://fal.ai/dashboard/billing'>➜ Jetzt bei fal.ai aufladen</a></p>
            ");
            echo "  fal.ai: Warn-Email gesendet an {$adminEmail}\n";
        } catch (\Throwable $e) {
            echo "  fal.ai: Email-Fehler: " . $e->getMessage() . "\n";
        }

        $db->execute(
            "INSERT INTO platform_settings (setting_key, setting_value, updated_at)
             VALUES ('fal_balance_last_warning', ?, NOW())
             ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()",
            [(string)$balance, (string)$balance]
        );
    }
}

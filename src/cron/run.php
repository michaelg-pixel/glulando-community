<?php
/**
 * glulando.de — Cron Runner v1.3
 * v1.3: + Telefonie: Scheduled Calls ausführen + DSGVO-Löschfristen
 *
 * Aufgaben:
 * - hourly:  Coaching-Sessions, Buchungs-Erinnerungen, Scheduled Calls
 * - daily:   Sessions/Buchungen beenden, fal.ai Balance, Telefonie-DSGVO
 * - weekly:  Stripe Payout Gebühren → lexoffice Belege
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

$mode = $argv[1] ?? 'hourly';
$db = Database::getInstance();

echo "  Mode: {$mode}\n";

// ═══════════════════════════════════════════════════
// STÜNDLICH
// ═══════════════════════════════════════════════════
if ($mode === 'hourly') {

    // 1. Coaching-Sessions aktivieren
    $activated = $db->execute(
        "UPDATE coaching_sessions cs
         JOIN bookings b ON b.id = cs.booking_id
         SET cs.status = 'active', cs.started_at = NOW()
         WHERE cs.status = 'scheduled'
           AND CONCAT(b.booked_date, ' ', b.booked_time_start) <= NOW()"
    );
    echo "  Sessions aktiviert: {$activated}\n";

    // 2. Buchungs-Erinnerungen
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
                'slot_title' => $r->slot_title, 'date' => $dateFmt,
                'time' => $r->booked_time_start . ' – ' . $r->booked_time_end . ' Uhr',
                'meeting_url' => $r->meeting_url ?? '',
            ], $hours, (int)$r->webapp_id);
            $db->execute("UPDATE bookings SET reminder_sent = 1 WHERE id = ?", [$r->id]);
            echo "  Erinnerung: #{$r->id} → {$r->booker_email}\n";
        } catch (\Throwable $e) {
            echo "  Erinnerung Fehler #{$r->id}: " . $e->getMessage() . "\n";
        }
    }
    echo "  Erinnerungen: " . count($reminders) . "\n";

    // 3. v1.3: Scheduled Telephony Calls ausführen
    processScheduledCalls($db);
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
         WHERE cs.status = 'active' AND b.booked_date < CURDATE()"
    );
    echo "  Sessions beendet: {$ended}\n";

    // 2. Abgelaufene Buchungen
    $completedBookings = $db->execute(
        "UPDATE bookings SET status = 'completed'
         WHERE status = 'confirmed' AND booked_date < CURDATE()"
    );
    echo "  Buchungen completed: {$completedBookings}\n";

    // 3. Statistik
    $totalSessions = $db->queryOne("SELECT COUNT(*) as c FROM coaching_sessions")->c ?? 0;
    $activeSessions = $db->queryOne("SELECT COUNT(*) as c FROM coaching_sessions WHERE status = 'active'")->c ?? 0;
    echo "  Sessions gesamt: {$totalSessions}, aktiv: {$activeSessions}\n";

    // 4. fal.ai Guthaben-Monitoring
    checkFalAiBalance($db);

    // 5. v1.3: DSGVO-Löschfristen Telefonie
    cleanupTelephonyData($db);
}

// ═══════════════════════════════════════════════════
// WÖCHENTLICH
// ═══════════════════════════════════════════════════
if ($mode === 'weekly') {
    syncStripePayoutFees($db);
}

echo "  Fertig.\n";


// ═══════════════════════════════════════════════════
// v1.3: SCHEDULED TELEPHONY CALLS
// ═══════════════════════════════════════════════════
function processScheduledCalls(Database $db): void
{
    $pending = $db->query(
        "SELECT sc.*, ws.telephony_config
         FROM telephony_scheduled_calls sc
         LEFT JOIN webapp_settings ws ON ws.webapp_id = sc.webapp_id AND ws.setting_key = 'telephony_config'
         WHERE sc.status = 'pending'
           AND sc.scheduled_at <= NOW()
           AND sc.retry_count < 3
         ORDER BY sc.scheduled_at ASC
         LIMIT 20"
    );

    if (empty($pending)) {
        echo "  Telefonie: Keine pending Calls\n";
        return;
    }

    $processed = 0; $failed = 0;
    foreach ($pending as $call) {
        // 1. Provider-Config laden
        $config = json_decode($call->telephony_config ?? '{}', true);
        if (empty($config['provider'])) {
            $db->execute("UPDATE telephony_scheduled_calls SET status='failed', error_message='Kein Provider konfiguriert' WHERE id=?", [$call->id]);
            $failed++; continue;
        }

        // 2. Consent prüfen
        $consentType = match($call->call_type) {
            'reminder' => 'outbound_reminder',
            'followup', 'webinar_followup' => 'outbound_followup',
            'sales', 'lead_qualify' => 'outbound_sales',
            'accountability' => 'outbound_accountability',
            default => 'outbound_followup',
        };
        $consent = $db->queryOne(
            "SELECT id FROM telephony_consents WHERE user_id=? AND webapp_id=? AND consent_type=? AND granted=1 AND revoked_at IS NULL",
            [$call->user_id, $call->webapp_id, $consentType]
        );
        if (!$consent) {
            $db->execute("UPDATE telephony_scheduled_calls SET status='no_consent', error_message='Consent fehlt: {$consentType}' WHERE id=?", [$call->id]);
            echo "  Telefonie: #{$call->id} → kein Consent\n";
            continue;
        }

        // 3. Credit-Check
        $creditCost = 5; // phone_call_outbound
        try {
            $credits = new \Glulando\Services\CreditService();
            $balance = $credits->getBalance($call->initiated_by ?? $call->user_id, $call->webapp_id);
            if ($balance < $creditCost) {
                $db->execute(
                    "UPDATE telephony_scheduled_calls SET status='failed', error_message='Nicht genug Credits', retry_count=retry_count+1 WHERE id=?",
                    [$call->id]
                );
                $failed++; continue;
            }
        } catch (\Throwable $e) {
            $db->execute("UPDATE telephony_scheduled_calls SET retry_count=retry_count+1 WHERE id=?", [$call->id]);
            $failed++; continue;
        }

        // 4. Anruf starten via Provider-Adapter
        try {
            $provider = $config['provider'];
            $adapter = match($provider) {
                'retell' => new \Glulando\Services\Adapters\RetellAdapter($config),
                'vapi' => new \Glulando\Services\Adapters\VapiAdapter($config),
                'bland' => new \Glulando\Services\Adapters\BlandAdapter($config),
                default => null,
            };

            if (!$adapter) {
                $db->execute("UPDATE telephony_scheduled_calls SET status='failed', error_message='Unbekannter Provider: {$provider}' WHERE id=?", [$call->id]);
                $failed++; continue;
            }

            $result = $adapter->makeCall($call->to_number, [
                'purpose' => $call->call_type,
                'context' => $call->context ?? '',
                'lead_name' => $call->lead_name ?? 'Mitglied',
            ]);

            if ($result['success'] ?? false) {
                // Call-Record erstellen
                $db->execute(
                    "INSERT INTO telephony_calls (webapp_id, user_id, direction, call_type, to_number, provider, provider_call_id, status, consent_verified, purpose, context, created_at)
                     VALUES (?, ?, 'outbound', ?, ?, ?, ?, 'initiated', 1, ?, ?, NOW())",
                    [$call->webapp_id, $call->user_id, $call->call_type, $call->to_number, $provider, $result['call_id'] ?? '', $call->call_type, $call->context ?? '']
                );

                // Credits abbuchen
                $credits->deduct($call->initiated_by ?? $call->user_id, $call->webapp_id, $creditCost, "Scheduled Call: {$call->call_type}");

                $db->execute("UPDATE telephony_scheduled_calls SET status='executed', executed_at=NOW() WHERE id=?", [$call->id]);
                $processed++;
                echo "  Telefonie: #{$call->id} → gestartet ({$provider})\n";
            } else {
                $err = $result['error'] ?? 'Anruf fehlgeschlagen';
                $db->execute(
                    "UPDATE telephony_scheduled_calls SET retry_count=retry_count+1, error_message=? WHERE id=?",
                    [substr($err, 0, 500), $call->id]
                );
                $failed++;
            }
        } catch (\Throwable $e) {
            $db->execute(
                "UPDATE telephony_scheduled_calls SET retry_count=retry_count+1, error_message=? WHERE id=?",
                [substr($e->getMessage(), 0, 500), $call->id]
            );
            $failed++;
            echo "  Telefonie Fehler #{$call->id}: " . $e->getMessage() . "\n";
        }

        usleep(500000); // 500ms zwischen Calls
    }

    // Calls mit 3+ Retries endgültig als failed markieren
    $maxRetries = $db->execute(
        "UPDATE telephony_scheduled_calls SET status='failed' WHERE status='pending' AND retry_count >= 3"
    );

    echo "  Telefonie: {$processed} ausgeführt, {$failed} fehlgeschlagen, {$maxRetries} max-retries\n";
}


// ═══════════════════════════════════════════════════
// v1.3: DSGVO LÖSCHFRISTEN TELEFONIE
// ═══════════════════════════════════════════════════
function cleanupTelephonyData(Database $db): void
{
    // Recordings nach 30 Tagen löschen
    $recordings = $db->execute(
        "UPDATE telephony_calls SET recording_url = NULL
         WHERE recording_url IS NOT NULL
           AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
    );
    echo "  DSGVO: {$recordings} Recordings geloescht (>30 Tage)\n";

    // Transkripte nach 90 Tagen löschen
    $transcripts = $db->execute(
        "UPDATE telephony_calls SET transcript = NULL
         WHERE transcript IS NOT NULL
           AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
    );
    echo "  DSGVO: {$transcripts} Transkripte geloescht (>90 Tage)\n";

    // Widerrufene Consents: Sofort alle Daten löschen
    $revoked = $db->query(
        "SELECT DISTINCT tc.user_id, tc.webapp_id
         FROM telephony_consents tc
         WHERE tc.consent_type IN ('call_recording', 'call_transcript')
           AND tc.revoked_at IS NOT NULL
           AND tc.revoked_at > DATE_SUB(NOW(), INTERVAL 1 DAY)"
    );

    $revokedClean = 0;
    foreach ($revoked as $r) {
        $db->execute(
            "UPDATE telephony_calls SET recording_url = NULL, transcript = NULL
             WHERE user_id = ? AND webapp_id = ? AND (recording_url IS NOT NULL OR transcript IS NOT NULL)",
            [$r->user_id, $r->webapp_id]
        );
        $revokedClean++;
    }
    echo "  DSGVO: {$revokedClean} widerrufene Consents bereinigt\n";
}


// ═══════════════════════════════════════════════════
// STRIPE PAYOUT FEES SYNC
// ═══════════════════════════════════════════════════
function syncStripePayoutFees(Database $db): void
{
    $pendingPayouts = $db->query(
        "SELECT id, stripe_payout_id, amount_cents, lexoffice_status
         FROM stripe_payouts
         WHERE fee_cents = 0 AND status = 'paid'
         ORDER BY created_at DESC LIMIT 20"
    );

    if (empty($pendingPayouts)) { echo "  Stripe Fees: Keine offenen Payouts\n"; return; }

    $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
    $stripeKey = $row->value ?? (getenv('STRIPE_SECRET_KEY') ?: '');
    if (empty($stripeKey)) { echo "  Stripe Fees: Kein Stripe-Key\n"; return; }

    $updated = 0;
    foreach ($pendingPayouts as $p) {
        $fees = fetchPayoutFees($stripeKey, $p->stripe_payout_id);
        if ($fees === null) { echo "  Stripe Fees: API-Fehler für {$p->stripe_payout_id}\n"; continue; }
        $netCents = $p->amount_cents - $fees;
        $db->execute("UPDATE stripe_payouts SET fee_cents = ?, net_cents = ?, updated_at = NOW() WHERE id = ?", [$fees, $netCents, $p->id]);
        echo "  Payout {$p->stripe_payout_id}: Gebühren {$fees} Cent\n";
        if ($p->lexoffice_status === 'pending' && $fees > 0) createLexofficeBelege($db, $p, $fees, $netCents);
        $updated++;
        usleep(200000);
    }
    echo "  Stripe Fees: {$updated} aktualisiert\n";
}

function fetchPayoutFees(string $stripeKey, string $payoutId): ?int
{
    $totalFees = 0; $hasMore = true; $startingAfter = '';
    while ($hasMore) {
        $url = "https://api.stripe.com/v1/balance_transactions?payout={$payoutId}&limit=100";
        if ($startingAfter) $url .= "&starting_after={$startingAfter}";
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$stripeKey}"], CURLOPT_TIMEOUT => 30]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200) return null;
        $data = json_decode($body, true);
        if (!isset($data['data'])) return null;
        foreach ($data['data'] as $txn) { $totalFees += abs((int)($txn['fee'] ?? 0)); $startingAfter = $txn['id']; }
        $hasMore = $data['has_more'] ?? false;
    }
    return $totalFees;
}

function createLexofficeBelege(Database $db, object $payout, int $feeCents, int $netCents): void
{
    try {
        $lex = new \Glulando\Services\LexofficeService();
        if (!$lex->isConfigured()) return;
        $result = $lex->createPayoutVouchers([
            'stripe_payout_id' => $payout->stripe_payout_id, 'amount_cents' => $payout->amount_cents,
            'fee_cents' => $feeCents, 'net_cents' => $netCents, 'arrival_date' => $payout->arrival_date ?? date('Y-m-d'),
        ]);
        if ($result && $result['status'] === 'created') {
            $voucherIds = json_encode(array_filter(['credit_note' => $result['credit_note_id'] ?? null, 'expense' => $result['expense_id'] ?? null]));
            $db->execute("UPDATE stripe_payouts SET lexoffice_voucher_id = ?, lexoffice_status = 'created', error_message = NULL WHERE id = ?", [$voucherIds, $payout->id]);
            echo "  lexoffice Belege: {$payout->stripe_payout_id}\n";
        } else {
            $db->execute("UPDATE stripe_payouts SET lexoffice_status = 'error', error_message = 'Cron: Erstellung fehlgeschlagen' WHERE id = ?", [$payout->id]);
        }
    } catch (\Throwable $e) { echo "  lexoffice Fehler: " . $e->getMessage() . "\n"; }
}

function checkFalAiBalance(Database $db): void
{
    $apiKey = $_ENV['FAL_API_KEY'] ?? '';
    if (empty($apiKey)) { echo "  fal.ai: kein Key — übersprungen\n"; return; }
    $ch = curl_init('https://fal.run/fal-ai/billing/balance');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ["Authorization: Key {$apiKey}"], CURLOPT_TIMEOUT => 10]);
    $response = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($httpCode !== 200 || !$response) { echo "  fal.ai: Fehler (HTTP {$httpCode})\n"; return; }
    $data = json_decode($response, true);
    $balance = (float)($data['balance'] ?? 0);
    $threshold = (float)($_ENV['FAL_BALANCE_THRESHOLD'] ?? 50);
    echo "  fal.ai: \${$balance}\n";
    if ($balance < $threshold) {
        $adminEmail = $_ENV['SUPERADMIN_EMAIL'] ?? 'michael@glulando.de';
        try {
            $mail = new \Glulando\Services\MailService();
            $mail->sendRaw($adminEmail, 'SuperAdmin', '⚠️ fal.ai Guthaben niedrig',
                "<h2>⚠️ fal.ai Guthaben</h2><p>Aktuell: <strong>\${$balance}</strong> (Schwelle: \${$threshold})</p><p><a href='https://fal.ai/dashboard/billing'>Aufladen</a></p>");
            echo "  fal.ai: Warnung gesendet\n";
        } catch (\Throwable $e) { echo "  fal.ai Email-Fehler: " . $e->getMessage() . "\n"; }
        $db->execute("INSERT INTO platform_settings (setting_key, setting_value, updated_at) VALUES ('fal_balance_last_warning', ?, NOW()) ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()", [(string)$balance, (string)$balance]);
    }
}

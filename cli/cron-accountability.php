<?php
/**
 * glulando.de — Accountability Partner Cron Runner
 * Wird von run.php (daily) oder eigenem CloudPanel-Cron aufgerufen.
 *
 * Aufruf: php cli/cron-accountability.php
 * Oder:   In run.php daily-Block einbinden
 */

require_once __DIR__ . '/../vendor/autoload.php';

$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

// Nur morgens 8-10 Uhr ausfuehren
$hour = (int)date('G');
if ($hour < 8 || $hour > 10) {
    echo "Accountability: Ausserhalb der Sendezeit (8-10 Uhr)\n";
    exit(0);
}

try {
    $svc = new \Glulando\Services\AccountabilityPartnerService();
    $stats = $svc->runDaily();
    echo "Accountability: {$stats['sent']} gesendet, {$stats['skipped']} uebersprungen\n";
} catch (\Throwable $e) {
    echo "Accountability Error: " . $e->getMessage() . "\n";
}

<?php
/**
 * glulando.de — Cron: Winback Automation
 * Erkennt inaktive Members (>= 7 Tage) und startet die gestufte
 * Rettungs-Kette (Push / KI-DM / Coupon / Anruf).
 * Aufruf: php /home/glulando/htdocs/glulando.de/cron/process-winback.php
 * Empfohlen: taeglich 1x via crontab (z.B. 09:00 Berlin-Zeit).
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (gleiches Muster wie process-behavioral.php)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

use Glulando\Services\WinbackAutomationService;

try {
    $svc   = new WinbackAutomationService();
    $stats = $svc->run();

    $ts = date('Y-m-d H:i:s');
    echo "{$ts} — Winback: push={$stats['push']}, dm={$stats['dm']}, coupon={$stats['coupon']}, call={$stats['call']}, skipped={$stats['skipped']}\n";
} catch (\Throwable $e) {
    error_log("Cron winback error: " . $e->getMessage());
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

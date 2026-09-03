<?php
/**
 * glulando.de — WLC Purchase Runner v1.0 (03.09.2026)
 *
 * Standalone-Cron (minutely/hourly via cron.sh): pollt neue DS24-IPN-Eintraege
 * aus audit_log und verarbeitet Kaeufe fuer die WLC-Kampagnen
 * (converted setzen + Uebergabe an Folgekampagne). Logik komplett im
 * WlcPurchaseService — hier nur Bootstrap + Lock, gleiches Muster wie
 * daily-recipe-runner.php.
 * Aufruf: php8.5 src/cron/wlc-purchase-runner.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/lock-helper.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

$fp = glCronLock('wlc_purchase');
if (!$fp) exit(0);

try {
    $n = (new \Glulando\Services\WlcPurchaseService())->run();
    if ($n > 0) echo "  WLC-Purchase: {$n} Kauf/Kaeufe verarbeitet\n";
} catch (\Throwable $e) {
    echo "  WLC-Purchase Error: " . $e->getMessage() . "\n";
} finally {
    glCronUnlock($fp);
}

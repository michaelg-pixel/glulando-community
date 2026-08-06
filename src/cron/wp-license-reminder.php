<?php
/**
 * glulando.de — WP-Plugin Lizenz-Reminder Entry v1.0 (06.08.2026)
 *
 * Standalone-Runner, bewusst NICHT in run.php verdrahtet — damit die
 * Lizenz-Erinnerungen unabhaengig vom uebrigen Cron-Stack laufen.
 *
 * Aufruf (1x taeglich, via cron.sh daily):
 *   php8.5 src/cron/wp-license-reminder.php
 *
 * Idempotenz: Dedup ueber wp_plugin_license_reminders — ein Mehrfachlauf
 * am selben Tag verschickt keine zweite Mail.
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/lock-helper.php';
require_once __DIR__ . '/wp-license-reminder-runner.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

$fp = glCronLock('wp_license_reminder');
if (!$fp) exit(0);

try {
    runWpLicenseReminders();
} catch (\Throwable $e) {
    echo "  WP-Lizenz-Reminder Fatal: " . $e->getMessage() . "\n";
} finally {
    glCronUnlock($fp);
}

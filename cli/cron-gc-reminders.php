<?php
/**
 * glulando.de — Group Coaching Reminder Cron
 * Verarbeitet faellige Push-Reminders (1h vorher, 5min vorher)
 *
 * Kann als eigenstaendiger Cron oder von run.php aufgerufen werden.
 * CloudPanel: * * * * * /usr/bin/php8.5 /home/glulando/htdocs/glulando.de/cli/cron-gc-reminders.php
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

try {
    $svc = new \Glulando\Services\GroupCoachingLiveService();
    $stats = $svc->processReminders();
    if ($stats['sent'] > 0 || $stats['failed'] > 0) {
        echo "GC-Reminder: {$stats['sent']} gesendet, {$stats['failed']} fehlgeschlagen\n";
    }
} catch (\Throwable $e) {
    echo "GC-Reminder Error: " . $e->getMessage() . "\n";
}

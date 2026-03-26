<?php
/**
 * glulando — Community AutoPost Standalone Cron
 * Aufruf: php src/cron/autopost-cron.php
 * CloudPanel: stuendlich (0 * * * *)
 */

require_once __DIR__ . '/../../vendor/autoload.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

echo "[AutoPost] Start: " . date('Y-m-d H:i:s') . "\n";

try {
    $count = \Glulando\Controllers\CommunityAutoPostController::cronAutoPost();
    echo "[AutoPost] {$count} Posts erstellt.\n";
} catch (\Throwable $e) {
    echo "[AutoPost] Error: " . $e->getMessage() . "\n";
}

echo "[AutoPost] Fertig.\n";

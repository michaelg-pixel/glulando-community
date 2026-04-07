<?php
/**
 * glulando — Expert Tasks Cron Runner
 * Expert Agents führen Aufgaben aus: Pläne, Checklisten, Analysen
 * CloudPanel: stündlich  →  0 * * * *
 * Aufruf: php src/cron/expert-tasks-runner.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/peer-review-runner.php';

$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

echo "[ExpertTasks] Start: " . date('Y-m-d H:i:s') . "\n";

runExpertTasks();
runPeerReviews();

echo "[ExpertTasks] Fertig.\n";

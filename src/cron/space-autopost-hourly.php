<?php
/**
 * glulando.de — Space Auto-Post Hourly Runner v1.0
 *
 * Standalone-Cron, der stuendlich SpaceAutoPostService::cronRun() aufruft.
 * Wird via Crontab als separater Job konfiguriert, damit run.php nicht
 * angefasst werden muss (Memory: github_update_file Risiko bei grossen Files).
 *
 * Crontab-Eintrag:
 *   5 * * * * cd /home/glulando/htdocs/glulando.de && php src/cron/space-autopost-hourly.php >> storage/logs/space-autopost.log 2>&1
 *
 * Picked nur Spaces, deren naechster Slot nach autopost_frequency faellig ist
 * (siehe SpaceAutoPostService::isDue()) — schickt also nicht jeder Space jede
 * Stunde was raus, sondern je nach Frequenz 1-7x/Woche.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

// .env laden (falls vorhanden) — sonst sind die AI-Keys nicht im Prozess
$envFile = __DIR__ . '/../../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        if (!str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key);
        $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) {
            $_ENV[$key] = $val;
            putenv("{$key}={$val}");
        }
    }
}

echo "[" . date('Y-m-d H:i:s') . "] SpaceAutoPost Hourly Runner Start\n";

try {
    $count = \Glulando\Services\SpaceAutoPostService::cronRun();
    echo "[" . date('Y-m-d H:i:s') . "] Space-AutoPost: {$count} Posts erstellt\n";
} catch (\Throwable $e) {
    echo "[" . date('Y-m-d H:i:s') . "] ERROR: " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}

echo "[" . date('Y-m-d H:i:s') . "] Fertig.\n";

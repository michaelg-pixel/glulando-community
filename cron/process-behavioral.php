<?php
/**
 * glulando.de — Cron: Behavioral AI Engine
 * Prueft alle aktiven Regeln und sendet Push/Chat/Email.
 * Aufruf: php /home/glulando/htdocs/glulando.de/cron/process-behavioral.php
 * Empfohlen: alle 30 Minuten via crontab
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

use Glulando\Services\BehavioralEngineService;

try {
    $engine = new BehavioralEngineService();
    $stats  = $engine->run();

    $ts = date('Y-m-d H:i:s');
    echo "{$ts} — Behavioral Engine: checked={$stats['checked']}, sent={$stats['sent']}, skipped={$stats['skipped']}, failed={$stats['failed']}\n";

    if ($stats['failed'] > 0) {
        error_log("Behavioral Engine: {$stats['failed']} failed notifications");
    }
} catch (\Throwable $e) {
    error_log("Cron behavioral error: " . $e->getMessage());
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

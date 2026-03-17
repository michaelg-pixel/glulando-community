<?php
/**
 * glulando.de — Cron: Auto-Reply Queue verarbeiten
 * Aufruf: php /home/glulando/htdocs/glulando.de/cron/process-auto-replies.php
 * Empfohlen: alle 1-2 Minuten via crontab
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

use Glulando\Services\SpaceAutoReplyService;

try {
    $service = new SpaceAutoReplyService();
    $processed = $service->processQueue(5);
    if ($processed > 0) {
        echo date('Y-m-d H:i:s') . " — {$processed} Auto-Replies verarbeitet.\n";
    }
} catch (\Throwable $e) {
    error_log("Cron auto-reply error: " . $e->getMessage());
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(1);
}

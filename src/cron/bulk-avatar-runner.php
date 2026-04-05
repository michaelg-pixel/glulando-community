<?php
/**
 * glulando — Bulk Avatar Queue Runner v1.0
 * Wird von run.php (minutely) aufgerufen
 */

function runBulkAvatarQueue(): void
{
    try {
        $handler = new \Glulando\Cron\BulkAvatarQueueHandler();
        $handler->run();
    } catch (\Throwable $e) {
        echo "  BulkAvatar Error: " . $e->getMessage() . "\n";
    }
}

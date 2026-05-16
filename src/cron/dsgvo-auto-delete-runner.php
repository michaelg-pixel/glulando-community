<?php
/**
 * glulando — DSGVO Auto-Delete Runner v1.0 (2026-05-16)
 *
 * Wird taeglich von run.php (mode='daily') aufgerufen.
 * Loescht alle Anfragen mit deletion_scheduled_at <= NOW() und status='pending'.
 *
 * Cron-Setup: laeuft bereits via existierendem daily-Cron-Job
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/src/cron/run.php daily
 */

function runDsgvoAutoDelete(): void
{
    try {
        $stats = \Glulando\Services\DsgvoAutoDeleteService::executePending();
        if ($stats['processed'] > 0 || $stats['failed'] > 0) {
            echo "  DSGVO Auto-Delete: {$stats['processed']} ausgef\u{00fc}hrt, {$stats['failed']} fehlgeschlagen\n";
        }
    } catch (\Throwable $e) {
        echo "  DSGVO Auto-Delete Error: " . $e->getMessage() . "\n";
    }
}

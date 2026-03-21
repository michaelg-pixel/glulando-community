<?php
/**
 * glulando.de — Micro Content Cron Wrapper
 * Wird von cron-hourly.php inkludiert.
 * Ruft MicroContentCron::run() auf.
 */

function runMicroContent(): void
{
    try {
        $stats = \Glulando\Cron\MicroContentCron::run();
        $total = $stats['nuggets'] + $stats['quizzes'] + $stats['reports'];
        if ($total > 0 || $stats['skipped'] > 0) {
            echo "  MicroContent: {$stats['nuggets']} Nuggets, {$stats['quizzes']} Quiz, {$stats['reports']} Reports ({$stats['skipped']} skipped)\n";
        }
    } catch (\Throwable $e) {
        echo "  MicroContent Error: " . $e->getMessage() . "\n";
    }
}

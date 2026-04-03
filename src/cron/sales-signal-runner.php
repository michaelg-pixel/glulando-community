<?php
/**
 * glulando.de — Sales Signal Cron Runner
 * Included von run.php (minutely)
 * Erkennt Kaufsignale in Community-Kommentaren → private Push
 */

function runSalesSignalDetector(): void
{
    try {
        $detector = new \Glulando\Services\SalesSignalDetector();
        $stats = $detector->run();
        if ($stats['detected'] > 0 || $stats['pushed'] > 0) {
            echo "  SalesSignal: {$stats['detected']} detected, {$stats['pushed']} pushed, {$stats['skipped']} skipped\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesSignal Error: " . $e->getMessage() . "\n";
    }
}

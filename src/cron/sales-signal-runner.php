<?php
/**
 * glulando.de — Sales Signal Cron Runner v2.0
 * v2.0: + Community-Reply mit Checkout-Link Statistik
 * Included von run.php (minutely)
 * Erkennt Kaufsignale → Community-Reply mit Checkout-Link + Push → KI-Chat
 */

function runSalesSignalDetector(): void
{
    try {
        $detector = new \Glulando\Services\SalesSignalDetector();
        $stats = $detector->run();
        if ($stats['detected'] > 0 || $stats['pushed'] > 0 || $stats['replied'] > 0) {
            echo "  SalesSignal: {$stats['detected']} detected, {$stats['replied']} replied, {$stats['pushed']} pushed, {$stats['skipped']} skipped\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesSignal Error: " . $e->getMessage() . "\n";
    }
}

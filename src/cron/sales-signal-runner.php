<?php
/**
 * glulando.de — Sales Signal Cron Runner v3.0
 * v3.0: + Sales Reply Queue verarbeiten (verzögerte Replies)
 *         + Proaktive Coach-Posts (hourly)
 * Included von run.php
 */

function runSalesSignalDetector(): void
{
    // 1. Kaufsignale erkennen + Queue befuellen (minutely)
    try {
        $detector = new \Glulando\Services\SalesSignalDetector();
        $stats = $detector->run();
        if ($stats['detected'] > 0 || $stats['queued'] > 0 || $stats['pushed'] > 0) {
            echo "  SalesSignal: {$stats['detected']} detected, {$stats['queued']} queued, {$stats['pushed']} pushed\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesSignal Error: " . $e->getMessage() . "\n";
    }

    // 2. Verzögerte Sales-Replies posten (minutely)
    try {
        $replyService = new \Glulando\Services\SalesReplyService();
        $rStats = $replyService->processQueue(3);
        if ($rStats['posted'] > 0 || $rStats['failed'] > 0) {
            echo "  SalesReply: {$rStats['posted']} posted, {$rStats['failed']} failed\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesReply Error: " . $e->getMessage() . "\n";
    }
}

/**
 * Proaktive Coach-Posts mit Kurs-Empfehlung (hourly).
 */
function runProactiveSalesPosts(): void
{
    try {
        $svc = new \Glulando\Services\ProactiveSalesPostService();
        $stats = $svc->run();
        if ($stats['posted'] > 0) {
            echo "  ProactiveSales: {$stats['posted']} Posts erstellt\n";
        }
    } catch (\Throwable $e) {
        echo "  ProactiveSales Error: " . $e->getMessage() . "\n";
    }
}

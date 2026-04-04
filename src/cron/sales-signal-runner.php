<?php
/**
 * glulando.de — Sales Signal Cron Runner v4.0
 * v4.0: + Sales Chat Room Follow-Ups (minutely), Cleanup (daily)
 * v3.0: + Sales Reply Queue + Proaktive Posts
 * Included von run.php
 */

function runSalesSignalDetector(): void
{
    // 1. Kaufsignale erkennen + Sales-Chatraeume erstellen (minutely)
    try {
        $detector = new \Glulando\Services\SalesSignalDetector();
        $stats = $detector->run();
        if ($stats['detected'] > 0 || $stats['rooms'] > 0) {
            echo "  SalesSignal: {$stats['detected']} detected, {$stats['queued']} queued, {$stats['rooms']} rooms\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesSignal Error: " . $e->getMessage() . "\n";
    }

    // 2. Verzoegerte Sales-Replies im Feed posten (minutely)
    try {
        $replyService = new \Glulando\Services\SalesReplyService();
        $rStats = $replyService->processQueue(3);
        if ($rStats['posted'] > 0 || $rStats['failed'] > 0) {
            echo "  SalesReply: {$rStats['posted']} posted, {$rStats['failed']} failed\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesReply Error: " . $e->getMessage() . "\n";
    }

    // 3. Follow-Up Nachrichten in Sales-Chatraeumen (minutely)
    try {
        $chatService = new \Glulando\Services\SalesChatRoomService();
        $fStats = $chatService->processFollowUps(3);
        if ($fStats['sent'] > 0 || $fStats['expired'] > 0) {
            echo "  SalesFollowUp: {$fStats['sent']} sent, {$fStats['expired']} expired\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesFollowUp Error: " . $e->getMessage() . "\n";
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

/**
 * Cleanup archivierter Sales-Chatraeume (daily).
 */
function runSalesChatCleanup(): void
{
    try {
        $count = \Glulando\Services\SalesChatRoomService::cleanupArchived();
        if ($count > 0) echo "  SalesChat Cleanup: {$count} archiviert\n";
    } catch (\Throwable $e) {
        echo "  SalesChat Cleanup Error: " . $e->getMessage() . "\n";
    }
}

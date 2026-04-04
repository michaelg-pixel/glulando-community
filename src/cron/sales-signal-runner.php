<?php
/**
 * glulando.de — Sales Signal Cron Runner v5.0
 * v5.0: + Coupon-Cleanup (abgelaufene Gutscheine expiren)
 * v4.0: + Sales Chat Room Follow-Ups (minutely), Cleanup (daily)
 * v3.0: + Sales Reply Queue + Proaktive Posts
 */

function runSalesSignalDetector(): void
{
    try {
        $detector = new \Glulando\Services\SalesSignalDetector();
        $stats = $detector->run();
        if ($stats['detected'] > 0 || $stats['rooms'] > 0) {
            echo "  SalesSignal: {$stats['detected']} detected, {$stats['queued']} queued, {$stats['rooms']} rooms\n";
        }
    } catch (\Throwable $e) { echo "  SalesSignal Error: " . $e->getMessage() . "\n"; }

    try {
        $rStats = (new \Glulando\Services\SalesReplyService())->processQueue(3);
        if ($rStats['posted'] > 0 || $rStats['failed'] > 0) echo "  SalesReply: {$rStats['posted']} posted, {$rStats['failed']} failed\n";
    } catch (\Throwable $e) { echo "  SalesReply Error: " . $e->getMessage() . "\n"; }

    try {
        $fStats = (new \Glulando\Services\SalesChatRoomService())->processFollowUps(3);
        if ($fStats['sent'] > 0 || $fStats['expired'] > 0) echo "  SalesFollowUp: {$fStats['sent']} sent, {$fStats['expired']} expired\n";
    } catch (\Throwable $e) { echo "  SalesFollowUp Error: " . $e->getMessage() . "\n"; }
}

function runProactiveSalesPosts(): void
{
    try {
        $stats = (new \Glulando\Services\ProactiveSalesPostService())->run();
        if ($stats['posted'] > 0) echo "  ProactiveSales: {$stats['posted']} Posts\n";
    } catch (\Throwable $e) { echo "  ProactiveSales Error: " . $e->getMessage() . "\n"; }
}

function runSalesChatCleanup(): void
{
    try {
        $archived = \Glulando\Services\SalesChatRoomService::cleanupArchived();
        if ($archived > 0) echo "  SalesChat Cleanup: {$archived} archiviert\n";
    } catch (\Throwable $e) { echo "  SalesChat Cleanup Error: " . $e->getMessage() . "\n"; }

    // v5.0: Abgelaufene Gutscheine expiren
    try {
        $expired = \Glulando\Services\SalesCouponService::cleanupExpired();
        if ($expired > 0) echo "  Coupons expired: {$expired}\n";
    } catch (\Throwable $e) { echo "  Coupon Cleanup Error: " . $e->getMessage() . "\n"; }
}

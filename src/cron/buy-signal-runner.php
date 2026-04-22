<?php
/**
 * glulando.de — Buy-Signal-Runner v1.0
 *
 * Minutely. Fuehrt 2 Schritte aus:
 *   1) CommunityBuySignalScanner — findet Kaufsignale in Member-Kommentaren
 *      und fuettert sales_reply_queue.
 *   2) SalesReplyService::processQueue — postet faellige Sales-Replies
 *      mit Kurs-Empfehlung und Checkout-Link.
 */

function runBuySignalScanner(): void
{
    try {
        $scanner = new \Glulando\Services\CommunityBuySignalScanner();
        $s = $scanner->scanAll();
        if ($s['queued'] > 0 || $s['scanned'] > 0) {
            echo "  BuySignal: scanned={$s['scanned']} queued={$s['queued']} skipped={$s['skipped']}\n";
        }
    } catch (\Throwable $e) {
        echo "  BuySignal Scanner Error: " . $e->getMessage() . "\n";
        error_log("[BuySignalRunner] scan: " . $e->getMessage());
    }

    try {
        $svc = new \Glulando\Services\SalesReplyService();
        $r = $svc->processQueue(3);
        if (($r['posted'] ?? 0) > 0 || ($r['failed'] ?? 0) > 0) {
            echo "  SalesReply: posted={$r['posted']} skipped={$r['skipped']} failed={$r['failed']}\n";
        }
    } catch (\Throwable $e) {
        echo "  SalesReply Queue Error: " . $e->getMessage() . "\n";
        error_log("[BuySignalRunner] queue: " . $e->getMessage());
    }
}

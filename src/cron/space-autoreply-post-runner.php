<?php
/**
 * glulando.de — Space Auto-Reply Post Runner v1.0
 * 
 * Bugfix: processAutoReplyQueue() in run.php macht JOIN comments
 * und ueberspringt daher Posts (comment_id=0, source_type='post').
 * Diese Funktion ruft SpaceAutoReplyService::processQueue() auf,
 * das beide Typen korrekt verarbeitet.
 */

function runSpaceAutoReplyPosts(): void
{
    try {
        $svc = new \Glulando\Services\SpaceAutoReplyService();
        $processed = $svc->processQueue(5);
        if ($processed > 0) {
            echo "  Space-AutoReply Posts: {$processed} beantwortet\n";
        }
    } catch (\Throwable $e) {
        echo "  Space-AutoReply Error: " . $e->getMessage() . "\n";
    }
}

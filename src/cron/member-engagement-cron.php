<?php
/**
 * member-engagement-cron.php v1.0
 * Daily cron wrapper for autonomous KI member engagement.
 */

function runMemberEngagement(): void
{
    try {
        $svc = new \Glulando\Services\MemberEngagementService();
        $stats = $svc->run();
        echo "  Engagement: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['failed']} fail ({$stats['processed']} processed)\n";
    } catch (\Throwable $e) {
        echo "  Engagement Error: " . $e->getMessage() . "\n";
    }
}

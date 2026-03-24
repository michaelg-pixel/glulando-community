<?php
/**
 * member-engagement-cron.php v1.1
 * v1.1: Credits-Ausgabe im Log
 */

function runMemberEngagement(): void
{
    try {
        $svc = new \Glulando\Services\MemberEngagementService();
        $stats = $svc->run();
        echo "  Engagement: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['failed']} fail, {$stats['credits_used']} Credits ({$stats['processed']} processed)\n";
    } catch (\Throwable $e) {
        echo "  Engagement Error: " . $e->getMessage() . "\n";
    }
}

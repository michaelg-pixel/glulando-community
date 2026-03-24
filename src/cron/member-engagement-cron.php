<?php
/**
 * member-engagement-cron.php v2.0
 * v2.0: Kein Credit-Tracking mehr — kostenloser Retention-Motor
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

<?php
/**
 * glulando.de — Course Engagement Cron Runner
 * Included von run.php (hourly)
 * Feiert Meilensteine, ermutigt Erfolgs-Posts
 */

function runCourseEngagement(): void
{
    try {
        $svc = new \Glulando\Services\CourseEngagementService();
        $stats = $svc->run();
        if ($stats['milestones'] > 0 || $stats['completions'] > 0) {
            echo "  CourseEngagement: {$stats['milestones']} Meilensteine, {$stats['completions']} Abschluesse\n";
        }
    } catch (\Throwable $e) {
        echo "  CourseEngagement Error: " . $e->getMessage() . "\n";
    }
}

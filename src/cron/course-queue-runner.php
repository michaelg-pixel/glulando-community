<?php
/**
 * glulando.de — Course Queue Runner
 * Included von run.php (minutely)
 */

function runCourseGenerationQueue(): void
{
    try {
        $handler = new \Glulando\Cron\CourseGenerationQueueHandler();
        $handler->run();
    } catch (\Throwable $e) {
        echo "  CourseQueue Error: " . $e->getMessage() . "\n";
    }
}

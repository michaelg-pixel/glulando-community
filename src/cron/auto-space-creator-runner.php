<?php
/**
 * glulando.de — Autonomous Space Creator Runner
 * Wird vom daily Cron aufgerufen.
 */
function runAutonomousSpaceCreator(): void
{
    try {
        $svc = new \Glulando\Services\AutonomousSpaceCreator();
        $stats = $svc->run();
        echo "  AutoSpaceCreator: {$stats['analyzed']} analyzed, {$stats['created']} created, {$stats['skipped']} skipped\n";
    } catch (\Throwable $e) {
        echo "  AutoSpaceCreator Error: " . $e->getMessage() . "\n";
    }
}

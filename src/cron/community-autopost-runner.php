<?php
/**
 * glulando — Community AutoPost Cron Runner v1.0
 * Wird von run.php im hourly-Block aufgerufen
 */

function runCommunityAutoPost(): void
{
    try {
        $count = \Glulando\Controllers\CommunityAutoPostController::cronAutoPost();
        if ($count > 0) echo "  AutoPost: {$count} Posts erstellt\n";
    } catch (\Throwable $e) {
        echo "  AutoPost Error: " . $e->getMessage() . "\n";
    }
}

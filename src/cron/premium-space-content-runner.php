<?php
/**
 * glulando.de — Premium Space Content Runner
 * Wird vom hourly Cron aufgerufen.
 */

function runPremiumSpaceContent(): void
{
    try {
        $engine = new \Glulando\Services\PremiumSpaceContentEngine();
        $stats = $engine->run();
        $total = $stats['text_posts'] + $stats['video_posts'];
        if ($total > 0 || $stats['skipped'] > 0) {
            echo "  PremiumSpaces: {$stats['text_posts']}T {$stats['video_posts']}V {$stats['skipped']}S\n";
        }
    } catch (\Throwable $e) {
        echo "  PremiumSpaces Error: " . $e->getMessage() . "\n";
    }
}

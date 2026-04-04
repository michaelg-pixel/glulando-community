<?php
/**
 * glulando.de — Space Seeding Runner v1.0
 * Fake Members + KI-Agent Activity in Spaces.
 * Aufgerufen von run.php im minutely-Block.
 */

function runSpaceSeeding(): void
{
    try {
        $svc = new \Glulando\Services\SpaceSeedingService();
        $stats = $svc->run();
        $total = $stats['posts'] + $stats['comments'];
        if ($total > 0) {
            $parts = [];
            if ($stats['posts']) $parts[] = "{$stats['posts']}P";
            if ($stats['comments']) $parts[] = "{$stats['comments']}C";
            echo "  SpaceSeeding: " . implode(' ', $parts) . "\n";
        }
    } catch (\Throwable $e) {
        echo "  SpaceSeeding Error: " . $e->getMessage() . "\n";
    }
}

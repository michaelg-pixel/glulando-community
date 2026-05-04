<?php
/**
 * glulando.de — Space Auto-Post Runner v1.0
 *
 * Wrapper fuer SpaceAutoPostService::cronRun(). Wird stuendlich
 * aufgerufen und picked nur Spaces, deren naechster Slot faellig ist.
 */

function runSpaceAutoPost(): void
{
    try {
        $count = \Glulando\Services\SpaceAutoPostService::cronRun();
        if ($count > 0) {
            echo "  Space-AutoPost: {$count} Posts in Spaces erstellt\n";
        }
    } catch (\Throwable $e) {
        echo "  Space-AutoPost Error: " . $e->getMessage() . "\n";
    }
}

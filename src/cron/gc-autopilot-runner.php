<?php
/**
 * gc-autopilot-runner.php v2.0 — Vollautonomer Lifecycle
 * Daily: Neue Sessions erstellen
 * Minutely: Auto-Start, Auto-Welcome, Auto-Pitch, Auto-End
 */

function runGcAutopilot(): void
{
    try {
        $count = \Glulando\Controllers\GroupCoachingAutopilotController::cronCheck();
        if ($count > 0) echo "  GC-Autopilot: {$count} neue Sessions erstellt\n";
    } catch (\Throwable $e) {
        echo "  GC-Autopilot Error: " . $e->getMessage() . "\n";
    }

    // Abgelaufene Vorschläge
    try {
        $db = \Glulando\Core\Database::getInstance();
        $expired = $db->execute("UPDATE gc_autopilot_proposals SET status='expired' WHERE status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
        if ($expired) echo "  GC-Autopilot: {$expired} Vorschlaege abgelaufen\n";
    } catch (\Throwable $e) {}
}

/** Minutely: Auto-Start + Auto-End + Auto-Pitch Lifecycle */
function runGcLifecycle(): void
{
    try {
        $stats = \Glulando\Controllers\GroupCoachingAutopilotController::cronLifecycle();
        $parts = [];
        if ($stats['started']) $parts[] = "{$stats['started']} gestartet";
        if ($stats['ended']) $parts[] = "{$stats['ended']} beendet";
        if ($stats['pitched']) $parts[] = "{$stats['pitched']} Kurse gepitcht";
        if (!empty($parts)) echo "  GC-Lifecycle: " . implode(', ', $parts) . "\n";
    } catch (\Throwable $e) {
        echo "  GC-Lifecycle Error: " . $e->getMessage() . "\n";
    }
}

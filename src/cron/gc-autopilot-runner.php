<?php
/**
 * gc-autopilot-runner.php — Daily Cron für GC-Autopilot
 * Prüft alle Communities mit aktivem Autopilot und generiert Vorschläge.
 */

function runGcAutopilot(): void
{
    try {
        $count = \Glulando\Controllers\GroupCoachingAutopilotController::cronCheck();
        if ($count > 0) echo "  GC-Autopilot: {$count} Communities verarbeitet\n";
    } catch (\Throwable $e) {
        echo "  GC-Autopilot Error: " . $e->getMessage() . "\n";
    }

    // Abgelaufene Vorschläge markieren (älter als 7 Tage, noch pending)
    try {
        $db = \Glulando\Core\Database::getInstance();
        $expired = $db->execute(
            "UPDATE gc_autopilot_proposals SET status = 'expired' WHERE status = 'pending' AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );
        if ($expired) echo "  GC-Autopilot: {$expired} Vorschlaege abgelaufen\n";
    } catch (\Throwable $e) {}
}

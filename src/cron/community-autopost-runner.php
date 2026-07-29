<?php
/**
 * glulando — Community AutoPost Cron Runner v1.1
 * Wird von run.php im hourly-Block aufgerufen
 *
 * v1.1 (2026-07-29): FIX "keine Posts trotz aktivem AutoPost".
 *   cronAutoPost() prueft "if ($now < $tStart || $now > $tEnd) continue;".
 *   Wurde im Admin ein Fenster-Ende <= Fenster-Start gespeichert
 *   (z.B. Posten ab 09:00 / Posten bis 06:00), war die Bedingung NIE
 *   erfuellt -> der komplette Tag fiel aus, ohne Fehlermeldung.
 *   Guard korrigiert solche Fehleingaben vor jedem Lauf auf 23:59.
 */

function runCommunityAutoPost(): void
{
    try {
        // Self-Healing: invertiertes Zeitfenster geradeziehen (nur aktive Configs).
        \Glulando\Core\Database::getInstance()->execute(
            "UPDATE community_ai_config
                SET autopost_time_end = '23:59', updated_at = NOW()
              WHERE autopost_enabled = 1
                AND autopost_time IS NOT NULL
                AND autopost_time_end IS NOT NULL
                AND LEFT(autopost_time_end, 5) <= LEFT(autopost_time, 5)"
        );
    } catch (\Throwable $e) {
        echo "  AutoPost Window-Guard Error: " . $e->getMessage() . "\n";
    }

    try {
        $count = \Glulando\Controllers\CommunityAutoPostController::cronAutoPost();
        if ($count > 0) echo "  AutoPost: {$count} Posts erstellt\n";
    } catch (\Throwable $e) {
        echo "  AutoPost Error: " . $e->getMessage() . "\n";
    }
}

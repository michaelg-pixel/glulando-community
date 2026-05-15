<?php
/**
 * glulando.de — Boost Cleanup Runner v1.0
 *
 * Setzt `is_pinned = 0` und `boost_until = NULL` fuer alle Posts,
 * deren Boost-Zeit abgelaufen ist. Damit fallen die Posts in der
 * Feed-Sortierung (ORDER BY is_pinned DESC, last_activity_at DESC)
 * automatisch wieder an ihre regulaere Position zurueck.
 *
 * WICHTIG: Bedingung `boost_until IS NOT NULL` schliesst
 * manuell gepinnte Posts (Admin-Pin via PostController::pin) aus
 * — diese haben `is_pinned = 1` aber `boost_until = NULL` und
 * sollen nicht angefasst werden.
 *
 * Laeuft jede Minute via cli/cron-minutely.php.
 */

use Glulando\Core\Database;

function runBoostCleanup(): void
{
    try {
        $db = Database::getInstance();
        $affected = $db->execute(
            "UPDATE posts
                SET is_pinned = 0, boost_until = NULL
              WHERE is_pinned = 1
                AND boost_until IS NOT NULL
                AND boost_until <= NOW()"
        );
        if ($affected > 0) {
            echo "  Boost-Cleanup: {$affected} abgelaufene Boost(s) zurueckgesetzt\n";
        }
    } catch (\Throwable $e) {
        echo "  Boost-Cleanup Error: " . $e->getMessage() . "\n";
    }
}

<?php
/**
 * glulando.de — User Access Expiry Runner v1.1
 *
 * v1.1 20.05.2026: Schleife in Batches (500/Durchlauf, max. 50 Durchläufe)
 *       statt hartem LIMIT 1000 — skaliert bei Mass-Churn-Tagen.
 *
 * Wird täglich von cli/cron-daily.php aufgerufen.
 * Sperrt User, deren bezahlte Periode abgelaufen ist
 * (users.paid_access_until < NOW() AND status = 'active').
 */

use Glulando\Core\Database;

function runUserAccessExpiry(): void
{
    try {
        $db = Database::getInstance();

        $totalSuspended = 0;
        $batches = 0;
        $maxBatches = 50;
        $batchSize = 500;

        while ($batches < $maxBatches) {
            $expired = $db->query(
                "SELECT id, email FROM users
                 WHERE paid_access_until IS NOT NULL
                   AND paid_access_until < NOW()
                   AND status = 'active'
                 LIMIT {$batchSize}"
            );

            if (empty($expired)) break;

            foreach ($expired as $u) {
                $db->execute(
                    "UPDATE users SET status = 'suspended', paid_access_until = NULL WHERE id = ?",
                    [$u->id]
                );
                $totalSuspended++;
            }

            $batches++;

            if (count($expired) < $batchSize) break;
        }

        if ($batches >= $maxBatches) {
            error_log("[UserAccessExpiry] WARN: Max-Batches erreicht ({$maxBatches} x {$batchSize}). Rest folgt morgen.");
        }

        error_log("[UserAccessExpiry] Fertig: {$totalSuspended} User gesperrt ({$batches} Batches).");
    } catch (\Throwable $e) {
        error_log("[UserAccessExpiry] Fehler: " . $e->getMessage());
    }
}

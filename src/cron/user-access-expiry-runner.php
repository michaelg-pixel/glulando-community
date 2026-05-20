<?php
/**
 * glulando.de — User Access Expiry Runner v1.0
 *
 * Wird täglich von cli/cron-daily.php aufgerufen.
 * Sperrt User, deren bezahlte Periode abgelaufen ist
 * (users.paid_access_until < NOW() AND status = 'active').
 *
 * Setzt status='suspended' + räumt paid_access_until.
 * Bei Re-Pay reaktiviert CommunityAccessPaymentHandler::activateFromDs24 wieder.
 */

use Glulando\Core\Database;

function runUserAccessExpiry(): void
{
    try {
        $db = Database::getInstance();

        $expired = $db->query(
            "SELECT id, email, name, tenant_id
             FROM users
             WHERE paid_access_until IS NOT NULL
               AND paid_access_until < NOW()
               AND status = 'active'
             LIMIT 1000"
        );

        if (empty($expired)) {
            error_log("[UserAccessExpiry] Keine abgelaufenen Zugänge.");
            return;
        }

        $count = 0;
        foreach ($expired as $u) {
            $db->execute(
                "UPDATE users SET status = 'suspended', paid_access_until = NULL WHERE id = ?",
                [$u->id]
            );
            $count++;
            error_log("[UserAccessExpiry] User {$u->id} ({$u->email}) -> suspended (Periode abgelaufen)");
        }

        error_log("[UserAccessExpiry] Fertig: {$count} User gesperrt.");
    } catch (\Throwable $e) {
        error_log("[UserAccessExpiry] Fehler: " . $e->getMessage());
    }
}

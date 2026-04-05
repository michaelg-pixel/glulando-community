<?php
/**
 * glulando — Group Invite Follow-Up Runner v1.0
 * Sendet bis zu 3 Follow-Up Push Notifications fuer pending Einladungen.
 * Aufgerufen: hourly via run.php
 */

function runGroupInviteFollowUps(): void
{
    try {
        \Glulando\Controllers\GroupInviteController::processFollowUps();
    } catch (\Throwable $e) {
        echo "  GroupInvite Follow-Up Error: " . $e->getMessage() . "\n";
    }
}

function cleanupGroupInvitations(): void
{
    try {
        $db = \Glulando\Core\Database::getInstance();
        // Alte abgelehnte/angenommene Einladungen nach 30 Tagen entfernen
        $cleaned = $db->execute(
            "DELETE FROM group_invitations WHERE status IN ('accepted','declined') AND responded_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        // Pending-Einladungen nach 7 Tagen (3 Follow-Ups gesendet) auf expired setzen
        $expired = $db->execute(
            "UPDATE group_invitations SET status = 'declined' WHERE status = 'pending' AND follow_ups_sent >= 3 AND next_follow_up_at IS NULL AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );
        if ($cleaned || $expired) {
            echo "  GroupInvite Cleanup: {$cleaned} geloescht, {$expired} expired\n";
        }
    } catch (\Throwable $e) {
        echo "  GroupInvite Cleanup Error: " . $e->getMessage() . "\n";
    }
}

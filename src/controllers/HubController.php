<?php
/**
 * glulando — Hub Controller v1.0
 * Member sieht alle Communities uebergreifend (WhatsApp-Style).
 * Wird vom neuen /dashboard Hub verwendet.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class HubController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /hub/communities — Alle Communities des Members */
    public function communities(array $params = []): void
    {
        $userId = $GLOBALS['auth_user']->id ?? 0;

        $communities = $this->db->query(
            "SELECT w.id as webapp_id, w.name, w.emoji, w.logo_url, w.subdomain,
                    w.primary_color, w.primary_color as color,
                    ucm.role as membership_role, ucm.pinned, ucm.muted,
                    ucm.joined_at, ucm.last_seen_at,
                    (SELECT COUNT(*) FROM user_community_memberships m2
                     WHERE m2.webapp_id = w.id) as member_count,
                    (SELECT COUNT(*) FROM user_community_memberships m3
                     WHERE m3.webapp_id = w.id
                     AND m3.last_seen_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)) as online_count,
                    (SELECT crm.content FROM chat_room_messages crm
                     JOIN chat_rooms cr ON cr.id = crm.room_id
                     WHERE cr.webapp_id = w.id
                     ORDER BY crm.created_at DESC LIMIT 1) as last_message,
                    (SELECT crm.created_at FROM chat_room_messages crm
                     JOIN chat_rooms cr ON cr.id = crm.room_id
                     WHERE cr.webapp_id = w.id
                     ORDER BY crm.created_at DESC LIMIT 1) as last_message_at
             FROM user_community_memberships ucm
             JOIN webapps w ON w.id = ucm.webapp_id
             WHERE ucm.user_id = ? AND w.status = 'active'
             ORDER BY ucm.pinned DESC, last_message_at DESC",
            [$userId]
        );

        // Unread-Count separat (effizienter)
        foreach ($communities as &$c) {
            $lastSeen = $c->last_seen_at ?: '2000-01-01';
            $unread = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM chat_room_messages crm
                 JOIN chat_rooms cr ON cr.id = crm.room_id
                 WHERE cr.webapp_id = ? AND crm.created_at > ?
                 AND crm.user_id != ?",
                [$c->webapp_id, $lastSeen, $userId]
            );
            $c->unread_count = (int)($unread->cnt ?? 0);
        }

        Response::success(['communities' => $communities]);
    }

    /** GET /hub/discover — Oeffentliche Communities entdecken */
    public function discover(array $params = []): void
    {
        $userId = $GLOBALS['auth_user']->id ?? 0;

        $communities = $this->db->query(
            "SELECT w.id as webapp_id, w.name, w.emoji, w.logo_url, w.subdomain,
                    w.primary_color, w.description,
                    (SELECT COUNT(*) FROM user_community_memberships m
                     WHERE m.webapp_id = w.id) as member_count
             FROM webapps w
             WHERE w.status = 'active'
             AND w.id NOT IN (
                 SELECT ucm.webapp_id FROM user_community_memberships ucm
                 WHERE ucm.user_id = ?
             )
             ORDER BY member_count DESC
             LIMIT 20",
            [$userId]
        );

        Response::success(['communities' => $communities]);
    }

    /** POST /hub/join/{webappId} — Community beitreten */
    public function join(array $params = []): void
    {
        $userId = $GLOBALS['auth_user']->id ?? 0;
        $webappId = (int)($params['webappId'] ?? 0);

        if (!$webappId) {
            Response::error('webapp_id erforderlich.', 422);
            return;
        }

        $webapp = $this->db->queryOne(
            "SELECT id, name FROM webapps WHERE id = ? AND status = 'active'",
            [$webappId]
        );
        if (!$webapp) {
            Response::error('Community nicht gefunden.', 404);
            return;
        }

        $exists = $this->db->queryOne(
            "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        if ($exists) {
            Response::error('Bereits beigetreten.', 409);
            return;
        }

        $this->db->insert(
            "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
             VALUES (?, ?, 'member', NOW())",
            [$userId, $webappId]
        );

        Response::success(['webapp_id' => $webappId], 'Willkommen bei ' . $webapp->name . '!');
    }

    /** POST /hub/seen/{webappId} — Last-Seen aktualisieren */
    public function seen(array $params = []): void
    {
        $userId = $GLOBALS['auth_user']->id ?? 0;
        $webappId = (int)($params['webappId'] ?? 0);

        $this->db->execute(
            "UPDATE user_community_memberships SET last_seen_at = NOW()
             WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );

        Response::success(null, 'ok');
    }
}

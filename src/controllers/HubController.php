<?php
/**
 * glulando — Hub Controller v1.1
 * v1.1: + channels() — Unified Spaces + Chat Rooms fuer WhatsApp-Style Hub
 * v1.0: Multi-Community, Discover, Join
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

    /** GET /hub/channels — Unified: Spaces + Chat Rooms, sorted by activity */
    public function channels(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('Keine WebApp', 404); return; }
        $userId = $user->sub;

        // 1. Spaces with last post info + unread
        $spaces = $this->db->query(
            "SELECT s.id, s.name, s.icon, s.slug, s.description, s.image_url,
                    'space' as channel_type,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT p.content FROM posts p WHERE p.space_id = s.id ORDER BY p.created_at DESC LIMIT 1) as last_message,
                    (SELECT COALESCE(u2.first_name, u2.name) FROM posts p2 JOIN users u2 ON u2.id = p2.user_id WHERE p2.space_id = s.id ORDER BY p2.created_at DESC LIMIT 1) as last_sender,
                    (SELECT p3.created_at FROM posts p3 WHERE p3.space_id = s.id ORDER BY p3.created_at DESC LIMIT 1) as last_message_at,
                    COALESCE(
                        (SELECT COUNT(*) FROM posts p4 WHERE p4.space_id = s.id
                         AND p4.created_at > COALESCE(
                             (SELECT csm.last_seen_at FROM community_space_members csm WHERE csm.space_id = s.id AND csm.user_id = ?),
                             '2000-01-01')
                         AND p4.user_id != ?
                        ), 0) as unread_count
             FROM community_spaces s
             WHERE s.webapp_id = ? AND s.status = 'active'",
            [$userId, $userId, $webappId]
        );

        // 2. Chat Rooms (DMs + Groups)
        $rooms = $this->db->query(
            "SELECT cr.id, cr.name, cr.type, cr.avatar_emoji as icon,
                    'chat' as channel_type,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = cr.id) as member_count,
                    cr.last_message_at,
                    (SELECT crm.content FROM chat_room_messages crm WHERE crm.room_id = cr.id ORDER BY crm.created_at DESC LIMIT 1) as last_message,
                    (SELECT COALESCE(u.first_name, u.name) FROM chat_room_messages crm2 JOIN users u ON u.id = crm2.user_id WHERE crm2.room_id = cr.id ORDER BY crm2.created_at DESC LIMIT 1) as last_sender,
                    COALESCE(
                        (SELECT COUNT(*) FROM chat_room_messages crm3
                         WHERE crm3.room_id = cr.id
                         AND crm3.created_at > COALESCE(
                             (SELECT cm.last_read_at FROM chat_room_members cm WHERE cm.room_id = cr.id AND cm.user_id = ?),
                             '2000-01-01')
                         AND crm3.user_id != ?
                        ), 0) as unread_count
             FROM chat_rooms cr
             JOIN chat_room_members crmb ON crmb.room_id = cr.id AND crmb.user_id = ?
             WHERE cr.webapp_id = ? AND cr.is_active = 1",
            [$userId, $userId, $userId, $webappId]
        );

        // DMs: resolve partner name + avatar
        foreach ($rooms as &$r) {
            $r->partner_avatar = null;
            if ($r->type === 'dm') {
                $partner = $this->db->queryOne(
                    "SELECT u.name, u.first_name, u.last_name, u.avatar_url
                     FROM chat_room_members cm JOIN users u ON u.id = cm.user_id
                     WHERE cm.room_id = ? AND cm.user_id != ? LIMIT 1",
                    [$r->id, $userId]
                );
                if ($partner) {
                    $r->name = $partner->first_name ? trim($partner->first_name . ' ' . $partner->last_name) : $partner->name;
                    $r->partner_avatar = $partner->avatar_url;
                }
            }
        }

        // Combine + sort by last_message_at DESC
        $channels = array_merge($spaces ?: [], $rooms ?: []);
        usort($channels, function ($a, $b) {
            $at = $a->last_message_at ?? '2000-01-01';
            $bt = $b->last_message_at ?? '2000-01-01';
            return strcmp($bt, $at);
        });

        Response::success(['channels' => $channels]);
    }

    /** POST /hub/space-seen/{spaceId} — Space last_seen aktualisieren */
    public function spaceSeen(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $spaceId = (int)($params['spaceId'] ?? 0);
        $this->db->execute(
            "UPDATE community_space_members SET last_seen_at = NOW() WHERE space_id = ? AND user_id = ?",
            [$spaceId, $user->sub]
        );
        Response::success(null, 'ok');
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

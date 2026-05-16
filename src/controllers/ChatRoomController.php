<?php
/**
 * glulando — ChatRoom Controller v1.9
 * v1.9: togglePin() + index() liefert is_pinned, ORDER BY is_pinned DESC zuerst
 * v1.8: leave() deaktiviert DMs bei <=1 Mitglied (kein Partner mehr → sinnlos)
 * v1.7: generate invite_token on group create, return invite_link for secret groups
 * v1.6: deleteGroup() — eigener Endpoint ohne Body-Parsing
 * v1.4: create()/update() — description, is_public, avatar_url
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChatRoomController
{
    private Database $db;
    private const MSG_LIMIT = 40;
    private const MAX_MSG = 2000;
    private const MAX_GROUP = 50;
    private const GROUP_COST = 5;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /chat-rooms */
    public function index(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();

        // v1.9: is_pinned in SELECT + ORDER BY priorisiert
        $rooms = $this->db->query(
            "SELECT cr.id, cr.type, cr.name, cr.avatar_emoji, cr.avatar_url, cr.is_public, cr.max_members, cr.last_message_at,
                    crm2.last_read_at, crm2.is_muted, crm2.is_pinned,
                    (SELECT COUNT(*) FROM chat_room_messages m
                     WHERE m.room_id = cr.id AND m.created_at > COALESCE(crm2.last_read_at, '1970-01-01')
                     AND m.sender_id != ? AND m.is_deleted = 0) as unread,
                    (SELECT m2.content FROM chat_room_messages m2
                     WHERE m2.room_id = cr.id AND m2.is_deleted = 0
                     ORDER BY m2.created_at DESC LIMIT 1) as last_msg,
                    (SELECT u2.name FROM chat_room_messages m3
                     JOIN users u2 ON u2.id = m3.sender_id
                     WHERE m3.room_id = cr.id AND m3.is_deleted = 0
                     ORDER BY m3.created_at DESC LIMIT 1) as last_sender,
                    (SELECT COUNT(*) FROM chat_room_members cm WHERE cm.room_id = cr.id) as member_count
             FROM chat_rooms cr
             JOIN chat_room_members crm2 ON crm2.room_id = cr.id AND crm2.user_id = ?
             WHERE cr.webapp_id = ? AND cr.is_active = 1
             ORDER BY crm2.is_pinned DESC,
                      CASE WHEN cr.last_message_at IS NULL THEN 1 ELSE 0 END,
                      cr.last_message_at DESC,
                      cr.created_at DESC",
            [$u->sub, $u->sub, $wid]
        );

        $result = [];
        foreach ($rooms as $r) {
            $item = [
                'id' => $r->id, 'type' => $r->type, 'name' => $r->name,
                'emoji' => $r->avatar_emoji, 'avatar_url' => $r->avatar_url ?? null,
                'is_public' => (bool) ($r->is_public ?? 0),
                'unread' => (int) $r->unread,
                'is_muted' => (bool) $r->is_muted,
                'is_pinned' => (bool) ($r->is_pinned ?? 0),
                'member_count' => (int) $r->member_count,
                'last_message' => $r->last_msg ? mb_substr($r->last_msg, 0, 80) : null,
                'last_sender' => $r->last_sender,
                'last_message_at' => $r->last_message_at,
            ];
            if ($r->type === 'dm') {
                $partner = $this->db->queryOne(
                    "SELECT u.id, u.name, u.first_name, u.avatar_url
                     FROM chat_room_members cm JOIN users u ON u.id = cm.user_id
                     WHERE cm.room_id = ? AND cm.user_id != ? LIMIT 1",
                    [$r->id, $u->sub]
                );
                $item['partner'] = $partner ? [
                    'id' => $partner->id,
                    'name' => $partner->first_name ?: $partner->name ?: 'Unbekannt',
                    'avatar' => $partner->avatar_url,
                ] : null;
            }
            $result[] = $item;
        }

        Response::success(['rooms' => $result]);
    }

    /** POST /chat-rooms */
    public function create(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $in = $this->input();
        $type = $in['type'] ?? 'dm';

        if ($type === 'group') {
            $name = trim($in['name'] ?? '');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                Response::error('Gruppenname muss 2-100 Zeichen haben.', 422); return;
            }
            $bal = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$u->sub, $wid]);
            if (((int) ($bal->balance ?? 0)) < self::GROUP_COST) {
                Response::error('Nicht genug Credits (' . self::GROUP_COST . ' benoetigt).', 422); return;
            }

            $emoji       = mb_substr($in['emoji'] ?? '', 0, 10) ?: null;
            $avatarUrl   = isset($in['avatar_url']) ? mb_substr(trim($in['avatar_url']), 0, 500) : null;
            $description = isset($in['description']) ? mb_substr(trim($in['description']), 0, 500) : null;
            $isPublic    = !empty($in['is_public']) ? 1 : 0;
            $maxM        = min(max((int) ($in['max_members'] ?? 20), 3), self::MAX_GROUP);

            $inviteToken = bin2hex(random_bytes(16));

            $roomId = $this->db->insert(
                "INSERT INTO chat_rooms (webapp_id, type, name, avatar_emoji, avatar_url, description, is_public, created_by, max_members, invite_token) VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$wid, 'group', $name, $emoji, $avatarUrl, $description, $isPublic, $u->sub, $maxM, $inviteToken]
            );
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'owner')", [$roomId, $u->sub]);
            $this->db->insert("INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')", [$roomId, $u->sub, 'Gruppe erstellt']);
            $this->db->execute("UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? WHERE user_id = ? AND webapp_id = ?", [self::GROUP_COST, self::GROUP_COST, $u->sub, $wid]);
            $this->db->insert(
                "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, feature_key, description) VALUES (?,?,?,'usage','chat_room_create','Gruppenraum erstellt')",
                [$u->sub, $wid, self::GROUP_COST]
            );
            $this->inviteMembers($roomId, $wid, $u->sub, $in['member_ids'] ?? []);

            $inviteLink = null;
            if (!$isPublic) {
                $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $inviteLink = $scheme . '://' . $host . '/join-group/' . $inviteToken;
            }

            Response::success([
                'room_id' => $roomId,
                'invite_token' => $inviteToken,
                'invite_link' => $inviteLink,
            ], 'Gruppe erstellt.', 201);
        } else {
            Response::error('Nutze POST /chat-rooms/dm/{userId} fuer DMs.', 422);
        }
    }

    /** POST /chat-rooms/dm/{userId} */
    public function startDm(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $targetId = (int) ($params['id'] ?? 0);

        if ($targetId === (int) $u->sub) { Response::error('Du kannst dir nicht selbst schreiben.', 422); return; }

        $target = $this->db->queryOne(
            "SELECT u.id, u.name, u.first_name FROM users u WHERE u.id = ? AND u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)",
            [$targetId, $wid]
        );
        if (!$target) { Response::error('User nicht gefunden.', 404); return; }

        $existing = $this->db->queryOne(
            "SELECT cr.id FROM chat_rooms cr
             JOIN chat_room_members m1 ON m1.room_id = cr.id AND m1.user_id = ?
             JOIN chat_room_members m2 ON m2.room_id = cr.id AND m2.user_id = ?
             WHERE cr.webapp_id = ? AND cr.type = 'dm' AND cr.is_active = 1 LIMIT 1",
            [$u->sub, $targetId, $wid]
        );

        if ($existing) { Response::success(['room_id' => $existing->id, 'is_new' => false]); return; }

        $roomId = $this->db->insert("INSERT INTO chat_rooms (webapp_id, type, created_by, max_members) VALUES (?,'dm',?,2)", [$wid, $u->sub]);
        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'owner')", [$roomId, $u->sub]);
        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'member')", [$roomId, $targetId]);
        Response::success(['room_id' => $roomId, 'is_new' => true], '', 201);
    }

    /** PATCH /chat-rooms/{id} */
    public function update(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $room = $this->getRoomAsMember($roomId, $u->sub);
        if (!$room) { Response::error('Raum nicht gefunden.', 404); return; }
        if ($room->type !== 'group') { Response::error('DMs kann man nicht bearbeiten.', 422); return; }

        $membership = $this->db->queryOne("SELECT role FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $u->sub]);
        if (!in_array($membership->role ?? '', ['owner', 'admin'])) { Response::error('Nur Owner/Admin duerfen das.', 403); return; }

        $in = $this->input();
        $sets = []; $bind = [];
        if (isset($in['name']))          { $sets[] = "name = ?";          $bind[] = mb_substr(trim($in['name']), 0, 100); }
        if (isset($in['description']))   { $sets[] = "description = ?";   $bind[] = mb_substr(trim($in['description']), 0, 500); }
        if (isset($in['avatar_emoji']))  { $sets[] = "avatar_emoji = ?";  $bind[] = mb_substr($in['avatar_emoji'], 0, 10); }
        if (isset($in['avatar_url']))    { $sets[] = "avatar_url = ?";    $bind[] = mb_substr(trim($in['avatar_url']), 0, 500); }
        if (isset($in['is_public']))     { $sets[] = "is_public = ?";     $bind[] = $in['is_public'] ? 1 : 0; }
        if (empty($sets)) { Response::error('Nichts zu aendern.', 422); return; }

        $bind[] = $roomId;
        $this->db->execute("UPDATE chat_rooms SET " . implode(', ', $sets) . " WHERE id = ?", $bind);
        Response::success(null, 'Aktualisiert.');
    }

    /** DELETE /chat-rooms/{id} — normales Verlassen */
    public function leave(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $room = $this->getRoomAsMember($roomId, $u->sub);
        if (!$room) { Response::error('Raum nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $u->sub]);
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$u->sub]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')",
            [$roomId, $u->sub, ($userName->name ?? 'Jemand') . ' hat den Raum verlassen']
        );

        // v1.8: DMs werden bei <=1 verbleibendem Mitglied sofort deaktiviert.
        $remaining = $this->db->queryOne("SELECT COUNT(*) as c FROM chat_room_members WHERE room_id = ?", [$roomId]);
        $cnt = (int) ($remaining->c ?? 0);
        $threshold = ($room->type === 'dm') ? 1 : 0;
        if ($cnt <= $threshold) {
            $this->db->execute("UPDATE chat_rooms SET is_active = 0 WHERE id = ?", [$roomId]);
        }
        Response::success(null, 'Raum verlassen.');
    }

    /** DELETE /chat-rooms/{id}/delete-group */
    public function deleteGroup(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $room = $this->getRoomAsMember($roomId, $u->sub);
        if (!$room) { Response::error('Gruppe nicht gefunden.', 404); return; }
        if ($room->type !== 'group') { Response::error('Nur Gruppen koennen geloescht werden.', 422); return; }
        $membership = $this->db->queryOne("SELECT role FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $u->sub]);
        if (($membership->role ?? '') !== 'owner') { Response::error('Nur der Owner kann die Gruppe loeschen.', 403); return; }
        $this->db->execute("DELETE FROM chat_room_members WHERE room_id = ?", [$roomId]);
        $this->db->execute("UPDATE chat_rooms SET is_active = 0 WHERE id = ?", [$roomId]);
        Response::success(['deleted' => true], 'Gruppe geloescht.');
    }

    /**
     * v1.9: POST /chat-rooms/{id}/pin — Toggle is_pinned fuer aktuellen User.
     * Pin ist personal (pro Mitgliedschaft), nicht global pro Raum.
     */
    public function togglePin(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        if ($roomId <= 0) { Response::error('Ungueltige Raum-ID', 422); return; }

        $m = $this->db->queryOne(
            "SELECT id, is_pinned FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        if (!$m) { Response::error('Kein Zugriff auf diesen Raum', 403); return; }

        $newVal = ((int) ($m->is_pinned ?? 0)) ? 0 : 1;
        $this->db->execute(
            "UPDATE chat_room_members SET is_pinned = ? WHERE id = ?",
            [$newVal, $m->id]
        );

        Response::success(['is_pinned' => (bool) $newVal], $newVal ? 'Angepinnt' : 'Loesgepinnt');
    }

    /** GET /chat-rooms/unread-count */
    public function unreadCount(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(sub.unread), 0) as total FROM (
                SELECT (SELECT COUNT(*) FROM chat_room_messages m
                        WHERE m.room_id = cr.id
                        AND m.created_at > COALESCE(crm.last_read_at, '1970-01-01')
                        AND m.sender_id != ? AND m.is_deleted = 0) as unread
                FROM chat_rooms cr
                JOIN chat_room_members crm ON crm.room_id = cr.id AND crm.user_id = ?
                WHERE cr.webapp_id = ? AND cr.is_active = 1
            ) sub",
            [$u->sub, $u->sub, $wid]
        );
        Response::success(['unread' => (int) ($row->total ?? 0)]);
    }

    // ── Helpers ──

    private function inviteMembers(int $roomId, int $wid, int $ownerId, array $ids): void
    {
        $ids = array_unique(array_map('intval', array_slice($ids, 0, self::MAX_GROUP - 1)));
        foreach ($ids as $mid) {
            if ($mid === $ownerId || $mid <= 0) continue;
            $exists = $this->db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$mid, $wid]);
            if (!$exists) continue;
            $already = $this->db->queryOne("SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $mid]);
            if ($already) continue;
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'member')", [$roomId, $mid]);
        }
    }

    public function getRoomAsMember(int $roomId, int $userId): ?object
    {
        return $this->db->queryOne(
            "SELECT cr.* FROM chat_rooms cr JOIN chat_room_members crm ON crm.room_id = cr.id AND crm.user_id = ? WHERE cr.id = ? AND cr.is_active = 1",
            [$userId, $roomId]
        );
    }

    public function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    public function webappId(): int { $wid = (int) ($GLOBALS['webapp_id'] ?? 0); if (!$wid) { Response::error('Keine WebApp.', 400); exit; } return $wid; }
    public function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

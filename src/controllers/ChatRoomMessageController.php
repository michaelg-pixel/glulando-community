<?php
/**
 * glulando — ChatRoom Message Controller v1.2
 * v1.2: + @Mention-Push (ChatRoomMentionService), + KI-Coach auf @coach
 *       (ChatRoomCoachService), + Rate-Limit gegen Spam, is_ai im Payload.
 * v1.1: + Sales-Chat-Responder Hook (KI antwortet auf Member-Nachrichten in Sales-Rooms)
 * v1.0: Nachrichten senden, laden, bearbeiten, loeschen + Member-Verwaltung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChatRoomMessageController
{
    private Database $db;
    private const MSG_LIMIT = 40;
    private const MAX_MSG = 2000;
    private const EDIT_WINDOW = 900;

    /** v1.2: Spam-Schutz — max. N Nachrichten pro Minute je User */
    private const RATE_PER_MIN = 25;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /chat-rooms/{id}/messages */
    public function getMessages(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        if (!$this->isMember($roomId, $u->sub)) {
            Response::error('Kein Zugriff.', 403); return;
        }

        $before = (int) ($_GET['before'] ?? 0);
        $limit = min((int) ($_GET['limit'] ?? self::MSG_LIMIT), 100);

        $where = "m.room_id = ? AND m.is_deleted = 0";
        $bind = [$roomId];
        if ($before > 0) { $where .= " AND m.id < ?"; $bind[] = $before; }
        $bind[] = $limit;

        $msgs = $this->db->query(
            "SELECT m.*, u.name as sender_name, u.first_name as sender_first, u.avatar_url as sender_avatar
             FROM chat_room_messages m JOIN users u ON u.id = m.sender_id
             WHERE {$where} ORDER BY m.created_at DESC LIMIT ?",
            $bind
        );

        $result = array_map(fn($m) => $this->fmt($m, $u->sub), array_reverse($msgs));

        $room = $this->db->queryOne("SELECT cr.*, (SELECT COUNT(*) FROM chat_room_members WHERE room_id = cr.id) as member_count FROM chat_rooms cr WHERE cr.id = ?", [$roomId]);
        $roomData = ['id' => $room->id, 'type' => $room->type, 'name' => $room->name, 'emoji' => $room->avatar_emoji, 'member_count' => (int) $room->member_count];

        if ($room->type === 'dm') {
            $partner = $this->db->queryOne(
                "SELECT u.id, u.name, u.first_name, u.avatar_url FROM chat_room_members cm JOIN users u ON u.id = cm.user_id WHERE cm.room_id = ? AND cm.user_id != ? LIMIT 1",
                [$roomId, $u->sub]
            );
            $roomData['partner'] = $partner ? ['id' => $partner->id, 'name' => $partner->first_name ?: $partner->name, 'avatar' => $partner->avatar_url] : null;
        }

        if ($room->type === 'group') {
            $members = $this->db->query(
                "SELECT u.id, u.name, u.first_name, u.avatar_url, cm.role
                 FROM chat_room_members cm JOIN users u ON u.id = cm.user_id
                 WHERE cm.room_id = ? ORDER BY cm.role ASC, u.name ASC",
                [$roomId]
            );
            $roomData['members'] = array_map(fn($m) => [
                'id' => $m->id, 'name' => $m->first_name ?: $m->name, 'avatar' => $m->avatar_url, 'role' => $m->role,
            ], $members);
        }

        Response::success(['room' => $roomData, 'messages' => $result, 'has_more' => count($msgs) >= $limit]);
    }

    /** POST /chat-rooms/{id}/messages */
    public function send(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        if (!$this->isMember($roomId, $u->sub)) {
            Response::error('Kein Zugriff.', 403); return;
        }

        // v1.2: Rate-Limit
        $recent = $this->db->queryOne(
            "SELECT COUNT(*) c FROM chat_room_messages
             WHERE sender_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 MINUTE)",
            [$u->sub]
        );
        if ((int) ($recent->c ?? 0) >= self::RATE_PER_MIN) {
            Response::error('Zu viele Nachrichten. Bitte kurz warten.', 429); return;
        }

        $in = $this->input();
        $content = trim($in['content'] ?? '');
        $type = $in['message_type'] ?? 'text';
        $media = $in['media_url'] ?? null;
        $replyTo = !empty($in['reply_to_id']) ? (int) $in['reply_to_id'] : null;

        if (!in_array($type, ['text', 'image', 'voice', 'file'])) $type = 'text';
        if (empty($content) && empty($media)) { Response::error('Nachricht leer.', 422); return; }
        if (mb_strlen($content) > self::MAX_MSG) { Response::error('Max ' . self::MAX_MSG . ' Zeichen.', 422); return; }

        $msgId = $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type, media_url, reply_to_id) VALUES (?,?,?,?,?,?)",
            [$roomId, $u->sub, $content ?: null, $type, $media, $replyTo]
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        $msg = $this->db->queryOne(
            "SELECT m.*, u.name as sender_name, u.first_name as sender_first, u.avatar_url as sender_avatar
             FROM chat_room_messages m JOIN users u ON u.id = m.sender_id WHERE m.id = ?",
            [$msgId]
        );

        Response::success(['message' => $this->fmt($msg, $u->sub)], '', 201);

        // ── Nachgelagert, nicht blockierend fuer den Absender ──
        if ($type === 'text' && !empty($content)) {
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

            // v1.1: Sales-Chat-Responder
            try {
                (new \Glulando\Services\SalesChatResponder())->handleMessage($roomId, (int) $u->sub, $content);
            } catch (\Throwable $e) {
                error_log('SalesChatResponder Hook: ' . $e->getMessage());
            }

            // v1.2: Push nur bei @Erwaehnung
            try {
                (new \Glulando\Services\ChatRoomMentionService())->handle($roomId, (int) $u->sub, $content);
            } catch (\Throwable $e) {
                error_log('ChatRoomMention Hook: ' . $e->getMessage());
            }

            // v1.2: KI-Coach nur bei direkter Ansprache (@coach)
            try {
                (new \Glulando\Services\ChatRoomCoachService())->handle($roomId, (int) $u->sub, $content, (int) $msgId);
            } catch (\Throwable $e) {
                error_log('ChatRoomCoach Hook: ' . $e->getMessage());
            }
        }
    }

    /** PATCH /chat-rooms/messages/{id} */
    public function edit(array $params = []): void
    {
        $u = $this->auth();
        $msgId = (int) ($params['id'] ?? 0);
        $msg = $this->db->queryOne("SELECT * FROM chat_room_messages WHERE id = ? AND sender_id = ? AND is_deleted = 0", [$msgId, $u->sub]);
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        $age = time() - strtotime($msg->created_at);
        if ($age > self::EDIT_WINDOW) { Response::error('Bearbeitung nur innerhalb 15 Min.', 422); return; }

        $in = $this->input();
        $content = trim($in['content'] ?? '');
        if (empty($content)) { Response::error('Nachricht leer.', 422); return; }

        $this->db->execute("UPDATE chat_room_messages SET content = ?, is_edited = 1, updated_at = NOW() WHERE id = ?", [$content, $msgId]);
        Response::success(null, 'Bearbeitet.');
    }

    /** DELETE /chat-rooms/messages/{id} */
    public function delete(array $params = []): void
    {
        $u = $this->auth();
        $msgId = (int) ($params['id'] ?? 0);
        $msg = $this->db->queryOne("SELECT * FROM chat_room_messages WHERE id = ? AND sender_id = ? AND is_deleted = 0", [$msgId, $u->sub]);
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        $this->db->execute("UPDATE chat_room_messages SET is_deleted = 1, content = NULL, media_url = NULL WHERE id = ?", [$msgId]);
        Response::success(null, 'Geloescht.');
    }

    /** POST /chat-rooms/{id}/members */
    public function addMember(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT * FROM chat_rooms WHERE id = ? AND type = 'group' AND is_active = 1", [$roomId]);
        if (!$room) { Response::error('Gruppe nicht gefunden.', 404); return; }

        $role = $this->db->queryOne("SELECT role FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $u->sub]);
        if (!in_array($role->role ?? '', ['owner', 'admin'])) { Response::error('Keine Berechtigung.', 403); return; }

        $in = $this->input();
        $targetId = (int) ($in['user_id'] ?? 0);
        if (!$targetId) { Response::error('user_id fehlt.', 422); return; }

        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM chat_room_members WHERE room_id = ?", [$roomId]);
        if (((int) $count->c) >= $room->max_members) { Response::error('Gruppe ist voll.', 422); return; }

        $already = $this->db->queryOne("SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $targetId]);
        if ($already) { Response::error('Bereits Mitglied.', 422); return; }

        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        $target = $this->db->queryOne(
            "SELECT u.id, u.name FROM users u WHERE u.id = ? AND u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)",
            [$targetId, $wid]
        );
        if (!$target) { Response::error('User nicht gefunden.', 404); return; }

        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'member')", [$roomId, $targetId]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')",
            [$roomId, $u->sub, ($target->name ?? 'Jemand') . ' wurde hinzugefuegt']
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        Response::success(null, 'Eingeladen.', 201);
    }

    /** DELETE /chat-rooms/{id}/members/{uid} */
    public function removeMember(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $targetId = (int) ($params['uid'] ?? 0);

        $role = $this->db->queryOne("SELECT role FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $u->sub]);
        if (($role->role ?? '') !== 'owner') { Response::error('Nur Owner darf entfernen.', 403); return; }
        if ($targetId === (int) $u->sub) { Response::error('Du kannst dich nicht selbst entfernen.', 422); return; }

        $this->db->execute("DELETE FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $targetId]);
        $target = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$targetId]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')",
            [$roomId, $u->sub, ($target->name ?? 'Jemand') . ' wurde entfernt']
        );
        Response::success(null, 'Entfernt.');
    }

    /** PATCH /chat-rooms/{id}/mute */
    public function mute(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $this->db->execute(
            "UPDATE chat_room_members SET is_muted = NOT is_muted WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        Response::success(null, 'Stummschaltung geaendert.');
    }

    /** POST /chat-rooms/{id}/read */
    public function markRead(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        $this->db->execute(
            "UPDATE chat_room_members SET last_read_at = NOW() WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        Response::success(null, 'Gelesen.');
    }

    // ── Helpers ──

    private function isMember(int $roomId, int $userId): bool
    {
        $r = $this->db->queryOne("SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?", [$roomId, $userId]);
        return (bool) $r;
    }

    private function fmt(object $m, int $myId): array
    {
        return [
            'id' => $m->id, 'content' => $m->content, 'message_type' => $m->message_type,
            'media_url' => $m->media_url ?? null, 'reply_to_id' => $m->reply_to_id ?? null,
            'is_mine' => ((int) $m->sender_id) === $myId, 'is_edited' => (bool) ($m->is_edited ?? false),
            'is_ai' => (bool) ($m->is_ai ?? false),
            'sender' => [
                'id' => $m->sender_id,
                'name' => $m->sender_first ?? $m->sender_name ?? '',
                'avatar' => $m->sender_avatar ?? null,
            ],
            'created_at' => $m->created_at,
        ];
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

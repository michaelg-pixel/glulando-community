<?php
/**
 * glulando — ChatRoom Reaction Controller v1.0
 * Reaktionen auf chat_room_messages (Gruppen + DMs).
 * Tabelle: chat_room_message_reactions (message_id, user_id, emoji)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChatRoomReactionController
{
    private Database $db;

    /** Erlaubte Emojis — identisch zum Feed-Reaktions-Set */
    private const ALLOWED = ['❤️', '🔥', '💡', '👏', '🎯', '😂', '👍'];

    private const MAX_IDS = 100;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /chat-rooms/messages/{id}/react — Body: { emoji } — Toggle */
    public function toggle(array $params = []): void
    {
        $u = $this->auth();
        $msgId = (int) ($params['id'] ?? 0);
        if ($msgId <= 0) { Response::error('Ungueltige Nachricht.', 422); return; }

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $emoji = trim((string) ($in['emoji'] ?? ''));
        if (!in_array($emoji, self::ALLOWED, true)) {
            Response::error('Emoji nicht erlaubt.', 422); return;
        }

        // Zugriff: Nachricht muss in einem Raum liegen, in dem der User Mitglied ist
        $msg = $this->db->queryOne(
            "SELECT m.id, m.room_id FROM chat_room_messages m
             JOIN chat_room_members cm ON cm.room_id = m.room_id AND cm.user_id = ?
             WHERE m.id = ? AND m.is_deleted = 0",
            [$u->sub, $msgId]
        );
        if (!$msg) { Response::error('Kein Zugriff.', 403); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM chat_room_message_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?",
            [$msgId, $u->sub, $emoji]
        );

        if ($existing) {
            $this->db->execute("DELETE FROM chat_room_message_reactions WHERE id = ?", [$existing->id]);
            $active = false;
        } else {
            $this->db->execute(
                "INSERT IGNORE INTO chat_room_message_reactions (message_id, user_id, emoji) VALUES (?,?,?)",
                [$msgId, $u->sub, $emoji]
            );
            $active = true;
        }

        Response::success([
            'message_id' => $msgId,
            'emoji'      => $emoji,
            'active'     => $active,
            'reactions'  => $this->loadFor([$msgId], (int) $u->sub)[$msgId] ?? [],
        ]);
    }

    /** GET /chat-rooms/{id}/reactions?ids=1,2,3 — Map fuer sichtbare Nachrichten */
    public function forRoom(array $params = []): void
    {
        $u = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);

        $member = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        if (!$member) { Response::error('Kein Zugriff.', 403); return; }

        $raw = (string) ($_GET['ids'] ?? '');
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw)), fn($i) => $i > 0));
        $ids = array_slice(array_unique($ids), 0, self::MAX_IDS);
        if (empty($ids)) { Response::success(['reactions' => new \stdClass()]); return; }

        $map = $this->loadFor($ids, (int) $u->sub, $roomId);
        Response::success(['reactions' => empty($map) ? new \stdClass() : $map]);
    }

    // ── Helpers ──

    /**
     * @return array<int, array<int, array{emoji:string,count:int,mine:bool}>>
     */
    private function loadFor(array $ids, int $userId, int $roomId = 0): array
    {
        if (empty($ids)) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $bind = $ids;

        $sql = "SELECT r.message_id, r.emoji, COUNT(*) as cnt,
                       SUM(CASE WHEN r.user_id = ? THEN 1 ELSE 0 END) as mine
                FROM chat_room_message_reactions r";
        array_unshift($bind, $userId);

        if ($roomId > 0) {
            $sql .= " JOIN chat_room_messages m ON m.id = r.message_id AND m.room_id = ?";
            $bind = array_merge([$userId, $roomId], $ids);
        }

        $sql .= " WHERE r.message_id IN ({$ph}) GROUP BY r.message_id, r.emoji ORDER BY cnt DESC";

        $rows = $this->db->query($sql, $bind);

        $map = [];
        foreach ($rows as $r) {
            $mid = (int) $r->message_id;
            if (!isset($map[$mid])) $map[$mid] = [];
            $map[$mid][] = [
                'emoji' => $r->emoji,
                'count' => (int) $r->cnt,
                'mine'  => ((int) $r->mine) > 0,
            ];
        }
        return $map;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

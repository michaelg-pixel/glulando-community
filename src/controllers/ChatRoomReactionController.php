<?php
/**
 * glulando — ChatRoom Reaction Controller v1.1
 * v1.1: forMessages() ersetzt forRoom() — Zugriffspruefung ueber chat_room_members
 *       je Nachricht, dadurch braucht das Frontend keine room_id.
 * v1.0: Reaktionen auf chat_room_messages (Gruppen + DMs).
 * Tabelle: chat_room_message_reactions (message_id, user_id, emoji)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChatRoomReactionController
{
    private Database $db;

    /** Erlaubte Emojis — angelehnt an das Feed-Reaktions-Set */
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
            "SELECT m.id FROM chat_room_messages m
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

        $map = $this->loadFor([$msgId], (int) $u->sub);

        Response::success([
            'message_id' => $msgId,
            'emoji'      => $emoji,
            'active'     => $active,
            'reactions'  => $map[$msgId] ?? [],
        ]);
    }

    /** GET /chat-rooms/messages/reactions?ids=1,2,3 */
    public function forMessages(array $params = []): void
    {
        $u = $this->auth();

        $raw = (string) ($_GET['ids'] ?? '');
        $ids = array_values(array_filter(array_map('intval', explode(',', $raw)), fn($i) => $i > 0));
        $ids = array_values(array_slice(array_unique($ids), 0, self::MAX_IDS));
        if (empty($ids)) { Response::success(['reactions' => new \stdClass()]); return; }

        $map = $this->loadFor($ids, (int) $u->sub);
        Response::success(['reactions' => empty($map) ? new \stdClass() : $map]);
    }

    // ── Helpers ──

    /**
     * Laedt Reaktionen. Nur Nachrichten aus Raeumen, in denen der User Mitglied ist.
     * @return array<int, array<int, array{emoji:string,count:int,mine:bool}>>
     */
    private function loadFor(array $ids, int $userId): array
    {
        if (empty($ids)) return [];
        $ph = implode(',', array_fill(0, count($ids), '?'));

        // Bind-Reihenfolge: SUM-CASE(userId), Membership(userId), IN(ids)
        $bind = array_merge([$userId, $userId], $ids);

        $rows = $this->db->query(
            "SELECT r.message_id, r.emoji, COUNT(*) as cnt,
                    SUM(CASE WHEN r.user_id = ? THEN 1 ELSE 0 END) as mine
             FROM chat_room_message_reactions r
             JOIN chat_room_messages m ON m.id = r.message_id
             JOIN chat_room_members cm ON cm.room_id = m.room_id AND cm.user_id = ?
             WHERE r.message_id IN ({$ph})
             GROUP BY r.message_id, r.emoji
             ORDER BY cnt DESC",
            $bind
        );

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

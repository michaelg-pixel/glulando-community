<?php
/**
 * glulando.de — Bubble Chat Manage Controller v1.0
 * Chat-Verlauf loeschen (komplett + einzeln) + Emoji-Reaktionen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachMemoryService;

class BubbleChatManageController
{
    private Database $db;

    private const ALLOWED_EMOJIS = [
        "\u{1F44D}", "\u{2764}\u{FE0F}", "\u{1F389}", "\u{1F4AF}",
        "\u{1F525}", "\u{1F914}", "\u{1F44F}", "\u{1F60D}",
        "\u{1F64F}", "\u{2705}"
    ];
    // thumbs_up, heart, party, 100, fire, thinking, clap, heart_eyes, pray, check

    /**
     * DELETE /bubble/chat — Kompletten Chat-Verlauf loeschen
     * Body optional: { "clear_memory": true } — loescht auch Coach-Memory
     */
    public function deleteAll(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $clearMemory = (bool) ($input['clear_memory'] ?? false);

        // 1) Reaktionen loeschen
        $this->db()->execute(
            "DELETE r FROM chat_message_reactions r
             INNER JOIN chat_messages m ON r.message_id = m.id
             WHERE m.user_id = ? AND m.webapp_id = ? AND m.agent_key = 'coach'",
            [$user->sub, $wid]
        );

        // 2) Nachrichten loeschen
        $deleted = $this->db()->execute(
            "DELETE FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND agent_key = 'coach'",
            [$user->sub, $wid]
        );

        // 3) Optional: Coach-Memory loeschen
        $memoryCleared = 0;
        if ($clearMemory) {
            $memoryCleared = (new CoachMemoryService())->clearAll($user->sub, $wid);
        }

        Response::success([
            'deleted_messages' => $deleted,
            'memory_cleared'   => $memoryCleared,
        ]);
    }

    /**
     * DELETE /bubble/chat/message/{id} — Einzelne Nachricht loeschen
     */
    public function deleteMessage(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $msgId = (int) ($params['id'] ?? 0);
        if ($msgId <= 0) { Response::error('Ungueltige Nachricht.', 422); return; }

        // Nur eigene Nachrichten loeschen
        $msg = $this->db()->queryOne(
            "SELECT id, role FROM chat_messages WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$msgId, $user->sub, $wid]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        // Reaktionen mit loeschen
        $this->db()->execute("DELETE FROM chat_message_reactions WHERE message_id = ?", [$msgId]);
        $this->db()->execute("DELETE FROM chat_messages WHERE id = ?", [$msgId]);

        Response::success(['deleted' => true, 'id' => $msgId]);
    }

    /**
     * POST /bubble/chat/message/{id}/react — Emoji-Reaktion setzen
     * Body: { "emoji": "thumbs_up" } oder direkt Unicode
     */
    public function addReaction(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $msgId = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $emoji = trim($input['emoji'] ?? '');

        // Emoji-Alias Mapping
        $emoji = $this->resolveEmoji($emoji);
        if (!$emoji) { Response::error('Ungueltiges Emoji.', 422); return; }

        // Nachricht muss existieren und zum User/Webapp gehoeren
        $msg = $this->db()->queryOne(
            "SELECT id FROM chat_messages WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$msgId, $user->sub, $wid]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        // Max 3 Reaktionen pro Nachricht pro User
        $count = $this->db()->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_message_reactions WHERE message_id = ? AND user_id = ?",
            [$msgId, $user->sub]
        );
        if ((int) ($count->cnt ?? 0) >= 3) {
            Response::error('Maximal 3 Reaktionen pro Nachricht.', 422); return;
        }

        // Upsert — falls schon existiert, ignorieren
        try {
            $this->db()->insert(
                "INSERT IGNORE INTO chat_message_reactions (message_id, user_id, webapp_id, emoji) VALUES (?, ?, ?, ?)",
                [$msgId, $user->sub, $wid, $emoji]
            );
        } catch (\Exception $e) {
            // Duplicate — kein Fehler
        }

        Response::success(['reacted' => true, 'emoji' => $emoji, 'message_id' => $msgId]);
    }

    /**
     * DELETE /bubble/chat/message/{id}/react — Reaktion entfernen
     * Body: { "emoji": "thumbs_up" }
     */
    public function removeReaction(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $msgId = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $emoji = $this->resolveEmoji(trim($input['emoji'] ?? ''));
        if (!$emoji) { Response::error('Ungueltiges Emoji.', 422); return; }

        $this->db()->execute(
            "DELETE FROM chat_message_reactions WHERE message_id = ? AND user_id = ? AND emoji = ?",
            [$msgId, $user->sub, $emoji]
        );

        Response::success(['removed' => true, 'emoji' => $emoji, 'message_id' => $msgId]);
    }

    /**
     * GET /bubble/chat/reactions — Reaktionen fuer die letzten Chat-Nachrichten laden
     * Query: ?limit=50
     */
    public function getReactions(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $limit = min(100, max(10, (int) ($_GET['limit'] ?? 50)));

        $rows = $this->db()->query(
            "SELECT r.message_id, r.emoji, r.user_id, r.created_at
             FROM chat_message_reactions r
             INNER JOIN chat_messages m ON r.message_id = m.id
             WHERE m.user_id = ? AND m.webapp_id = ? AND m.agent_key = 'coach'
             ORDER BY r.created_at DESC LIMIT ?",
            [$user->sub, $wid, $limit]
        );

        // Gruppieren nach message_id
        $grouped = [];
        foreach ($rows as $r) {
            $mid = (int) $r->message_id;
            if (!isset($grouped[$mid])) $grouped[$mid] = [];
            $grouped[$mid][] = [
                'emoji'   => $r->emoji,
                'user_id' => (int) $r->user_id,
            ];
        }

        Response::success(['reactions' => $grouped]);
    }

    // ═══════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════

    private function resolveEmoji(string $input): ?string
    {
        // Alias-Map fuer Frontend-Komfort
        $aliases = [
            'thumbs_up' => "\u{1F44D}", 'heart' => "\u{2764}\u{FE0F}",
            'party' => "\u{1F389}", '100' => "\u{1F4AF}",
            'fire' => "\u{1F525}", 'thinking' => "\u{1F914}",
            'clap' => "\u{1F44F}", 'heart_eyes' => "\u{1F60D}",
            'pray' => "\u{1F64F}", 'check' => "\u{2705}",
        ];

        // Alias aufloesen
        if (isset($aliases[$input])) return $aliases[$input];

        // Direkt Unicode pruefen
        if (in_array($input, self::ALLOWED_EMOJIS, true)) return $input;

        return null;
    }

    private function db(): Database
    {
        if (!isset($this->db)) $this->db = Database::getInstance();
        return $this->db;
    }
}

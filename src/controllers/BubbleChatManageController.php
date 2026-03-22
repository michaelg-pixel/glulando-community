<?php
/**
 * glulando.de — Bubble Chat Manage Controller v2.1
 * v2.1: Chat loeschen = NUR sichtbare Nachrichten. Lernsystem bleibt KOMPLETT erhalten.
 *       coach_memory, agent_learnings, analytics, feedback = NICHT geloescht.
 * v2.0: (revertiert) DSGVO-Vollloeschung
 * v1.0: Basis
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BubbleChatManageController
{
    private Database $db;

    private const ALLOWED_EMOJIS = [
        "\u{1F44D}", "\u{2764}\u{FE0F}", "\u{1F389}", "\u{1F4AF}",
        "\u{1F525}", "\u{1F914}", "\u{1F44F}", "\u{1F60D}",
        "\u{1F64F}", "\u{2705}"
    ];

    /**
     * DELETE /bubble/chat — Sichtbaren Chat-Verlauf loeschen.
     * Lerndaten (coach_memory, agent_learnings, analytics, feedback) bleiben erhalten.
     */
    public function deleteAll(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $uid = $user->sub;

        // 1) Reaktionen loeschen
        $this->db()->execute(
            "DELETE r FROM chat_message_reactions r
             INNER JOIN chat_messages m ON r.message_id = m.id
             WHERE m.user_id = ? AND m.webapp_id = ? AND m.agent_key = 'coach'",
            [$uid, $wid]
        );

        // 2) chat_messages (sichtbarer Chat)
        $deletedChat = $this->db()->execute(
            "DELETE FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND agent_key = 'coach'",
            [$uid, $wid]
        );

        // 3) coaching_messages (Bubble-Sessions) — nur Nachrichten, nicht Sessions
        $sessions = $this->db()->query(
            "SELECT id FROM coaching_sessions WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'",
            [$uid, $wid]
        );
        $deletedCoaching = 0;
        foreach ($sessions as $s) {
            $deletedCoaching += $this->db()->execute(
                "DELETE FROM coaching_messages WHERE session_id = ?", [$s->id]
            );
        }

        // 4) Bubble-Sessions auf completed setzen (nicht loeschen — fuer Statistik)
        $this->db()->execute(
            "UPDATE coaching_sessions SET status = 'completed', ended_at = NOW()
             WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble' AND status = 'active'",
            [$uid, $wid]
        );

        // NICHT geloescht (absichtlich):
        // - coach_memory (gelerntes Wissen ueber den User)
        // - agent_learnings (Community-Patterns, Admin-Stil)
        // - agent_context (laeuft via TTL automatisch ab)
        // - bubble_feedback (Qualitaetsdaten)
        // - bubble_conversation_analytics (Nutzungsdaten)
        // - bubble_scheduled_messages (offene Erinnerungen bleiben)

        Response::success([
            'deleted_messages' => $deletedChat + $deletedCoaching,
            'learning_preserved' => true,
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

        $msg = $this->db()->queryOne(
            "SELECT id, role FROM chat_messages WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$msgId, $user->sub, $wid]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        $this->db()->execute("DELETE FROM chat_message_reactions WHERE message_id = ?", [$msgId]);
        $this->db()->execute("DELETE FROM chat_messages WHERE id = ?", [$msgId]);

        Response::success(['deleted' => true, 'id' => $msgId]);
    }

    // ═══ Reactions ═══

    public function addReaction(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $msgId = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $emoji = $this->resolveEmoji(trim($input['emoji'] ?? ''));
        if (!$emoji) { Response::error('Ungueltiges Emoji.', 422); return; }

        $msg = $this->db()->queryOne(
            "SELECT id FROM chat_messages WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$msgId, $user->sub, $wid]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        $count = $this->db()->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_message_reactions WHERE message_id = ? AND user_id = ?",
            [$msgId, $user->sub]
        );
        if ((int) ($count->cnt ?? 0) >= 3) {
            Response::error('Maximal 3 Reaktionen pro Nachricht.', 422); return;
        }

        try {
            $this->db()->insert(
                "INSERT IGNORE INTO chat_message_reactions (message_id, user_id, webapp_id, emoji) VALUES (?, ?, ?, ?)",
                [$msgId, $user->sub, $wid, $emoji]
            );
        } catch (\Exception $e) {}

        Response::success(['reacted' => true, 'emoji' => $emoji, 'message_id' => $msgId]);
    }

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

        $grouped = [];
        foreach ($rows as $r) {
            $mid = (int) $r->message_id;
            if (!isset($grouped[$mid])) $grouped[$mid] = [];
            $grouped[$mid][] = ['emoji' => $r->emoji, 'user_id' => (int) $r->user_id];
        }

        Response::success(['reactions' => $grouped]);
    }

    // ═══ Helpers ═══

    private function resolveEmoji(string $input): ?string
    {
        $aliases = [
            'thumbs_up' => "\u{1F44D}", 'heart' => "\u{2764}\u{FE0F}",
            'party' => "\u{1F389}", '100' => "\u{1F4AF}",
            'fire' => "\u{1F525}", 'thinking' => "\u{1F914}",
            'clap' => "\u{1F44F}", 'heart_eyes' => "\u{1F60D}",
            'pray' => "\u{1F64F}", 'check' => "\u{2705}",
        ];
        if (isset($aliases[$input])) return $aliases[$input];
        if (in_array($input, self::ALLOWED_EMOJIS, true)) return $input;
        return null;
    }

    private function db(): Database
    {
        if (!isset($this->db)) $this->db = Database::getInstance();
        return $this->db;
    }
}

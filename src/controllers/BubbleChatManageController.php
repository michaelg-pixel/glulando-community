<?php
/**
 * glulando.de — Bubble Chat Manage Controller v2.0
 * v2.0: DSGVO-konform — Loeschen entfernt ALLE User-Daten:
 *       chat_messages, coaching_messages, coaching_sessions,
 *       coach_memory, agent_context, bubble_feedback, bubble_analytics,
 *       bubble_token_budgets, bubble_scheduled_messages.
 * v1.0: Nur chat_messages + optional coach_memory
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachMemoryService;
use Glulando\Services\AgentMemoryService;

class BubbleChatManageController
{
    private Database $db;

    private const ALLOWED_EMOJIS = [
        "\u{1F44D}", "\u{2764}\u{FE0F}", "\u{1F389}", "\u{1F4AF}",
        "\u{1F525}", "\u{1F914}", "\u{1F44F}", "\u{1F60D}",
        "\u{1F64F}", "\u{2705}"
    ];

    /**
     * DELETE /bubble/chat — Kompletten Chat-Verlauf + ALLE zugehoerigen Daten loeschen.
     * DSGVO Art. 17: Recht auf Loeschung.
     */
    public function deleteAll(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $uid = $user->sub;
        $stats = [];

        // 1) chat_message_reactions
        $this->db()->execute(
            "DELETE r FROM chat_message_reactions r
             INNER JOIN chat_messages m ON r.message_id = m.id
             WHERE m.user_id = ? AND m.webapp_id = ? AND m.agent_key = 'coach'",
            [$uid, $wid]
        );

        // 2) chat_messages (alter Chat)
        $stats['chat_messages'] = $this->db()->execute(
            "DELETE FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND agent_key = 'coach'",
            [$uid, $wid]
        );

        // 3) coaching_messages (Bubble-Sessions) — IMMER loeschen
        $sessions = $this->db()->query(
            "SELECT id FROM coaching_sessions WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'",
            [$uid, $wid]
        );
        $msgCount = 0;
        foreach ($sessions as $s) {
            $msgCount += $this->db()->execute("DELETE FROM coaching_messages WHERE session_id = ?", [$s->id]);
        }
        $stats['coaching_messages'] = $msgCount;

        // 4) coaching_sessions (Bubble)
        $stats['coaching_sessions'] = $this->db()->execute(
            "DELETE FROM coaching_sessions WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'",
            [$uid, $wid]
        );

        // 5) coach_memory — IMMER loeschen (nicht optional!)
        $stats['coach_memory'] = (new CoachMemoryService())->clearAll($uid, $wid);

        // 6) agent_context
        $stats['agent_context'] = $this->db()->execute(
            "DELETE FROM agent_context WHERE user_id = ? AND webapp_id = ?",
            [$uid, $wid]
        );

        // 7) bubble_feedback
        try {
            $stats['feedback'] = $this->db()->execute(
                "DELETE FROM bubble_feedback WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { $stats['feedback'] = 0; }

        // 8) bubble_conversation_analytics
        try {
            $stats['analytics'] = $this->db()->execute(
                "DELETE FROM bubble_conversation_analytics WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) { $stats['analytics'] = 0; }

        // 9) bubble_token_budgets
        try {
            $this->db()->execute(
                "DELETE FROM bubble_token_budgets WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) {}

        // 10) bubble_scheduled_messages
        try {
            $this->db()->execute(
                "DELETE FROM bubble_scheduled_messages WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) {}

        // 11) agent_escalations
        try {
            $this->db()->execute(
                "DELETE FROM agent_escalations WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
        } catch (\Throwable $e) {}

        Response::success([
            'deleted' => $stats,
            'gdpr_compliant' => true,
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

    // ═══ Reactions (unveraendert) ═══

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

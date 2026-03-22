<?php
/**
 * glulando.de — Agent Memory Service v1.0
 * Conversation-Memory fuer die KI-Bubble.
 * Laedt Chat-Verlauf + Langzeit-Memories fuer den System-Prompt.
 * Generiert Zusammenfassungen alle 10 Nachrichten.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentMemoryService
{
    private Database $db;
    private CoachMemoryService $coachMemory;
    private const MAX_RECENT = 20;
    private const SUMMARY_INTERVAL = 10;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->coachMemory = new CoachMemoryService();
    }

    /**
     * Kompletten Memory-Kontext fuer System-Prompt laden.
     * Kombiniert: Langzeit-Memory + Chat-Verlauf + Session-Kontext.
     */
    public function getFullContext(int $userId, int $webappId): string
    {
        $parts = [];

        // 1. Langzeit-Memories (coach_memory)
        $memoryBlock = $this->coachMemory->getMemoryPromptBlock($userId, $webappId);
        if ($memoryBlock) $parts[] = $memoryBlock;

        // 2. Zusammenfassungen aelterer Gespraeche
        $summaries = $this->getOlderSummaries($userId, $webappId, 5);
        if ($summaries) {
            $parts[] = "FRUEHERE GESPRAECHE (Zusammenfassungen):\n" . $summaries;
        }

        // 3. Letzte Nachrichten (aktuelles Gespraech)
        $recent = $this->getRecentMessages($userId, $webappId, self::MAX_RECENT);
        if ($recent) {
            $parts[] = "AKTUELLER CHAT-VERLAUF:\n" . $recent;
        }

        return implode("\n\n", $parts);
    }

    /**
     * Letzte N Nachrichten aus Bubble-Sessions laden.
     */
    public function getRecentMessages(int $userId, int $webappId, int $limit = 20): string
    {
        $rows = $this->db->query(
            "SELECT cm.content, cm.is_ai_generated, cm.created_at
             FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cs.session_type = 'bubble'
               AND cm.is_test_mode = 0 AND cm.message_type = 'text'
             ORDER BY cm.created_at DESC
             LIMIT ?",
            [$userId, $webappId, $limit]
        );

        if (empty($rows)) return '';

        $rows = array_reverse($rows);
        $lines = [];
        foreach ($rows as $r) {
            $role = $r->is_ai_generated ? 'Coach' : 'User';
            $text = mb_substr($r->content, 0, 300);
            $lines[] = "[{$role}]: {$text}";
        }

        return implode("\n", $lines);
    }

    /**
     * Zusammenfassungen aelterer Sessions laden.
     */
    public function getOlderSummaries(int $userId, int $webappId, int $limit = 5): string
    {
        $rows = $this->db->query(
            "SELECT cm.summary, cm.created_at
             FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cs.member_id = ? AND cs.webapp_id = ? AND cs.session_type = 'bubble'
               AND cm.summary IS NOT NULL AND cm.summary != ''
             ORDER BY cm.created_at DESC
             LIMIT ?",
            [$userId, $webappId, $limit]
        );

        if (empty($rows)) return '';

        $lines = [];
        foreach ($rows as $r) {
            $date = date('d.m.', strtotime($r->created_at));
            $lines[] = "- [{$date}] {$r->summary}";
        }
        return implode("\n", $lines);
    }

    /**
     * Pruefen ob eine Zusammenfassung faellig ist.
     * Alle SUMMARY_INTERVAL Nachrichten wird zusammengefasst.
     */
    public function shouldSummarize(int $sessionId): bool
    {
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM coaching_messages
             WHERE session_id = ? AND summary IS NULL AND is_test_mode = 0",
            [$sessionId]
        );
        return ((int) $count->cnt % self::SUMMARY_INTERVAL) === 0 && (int) $count->cnt > 0;
    }

    /**
     * Letzte N Nachrichten einer Session fuer Zusammenfassung holen.
     */
    public function getMessagesForSummary(int $sessionId, int $count = 10): array
    {
        return $this->db->query(
            "SELECT id, content, is_ai_generated FROM coaching_messages
             WHERE session_id = ? AND summary IS NULL AND is_test_mode = 0
             ORDER BY created_at DESC LIMIT ?",
            [$sessionId, $count]
        );
    }

    /**
     * Zusammenfassung speichern (bei der letzten Nachricht des Blocks).
     */
    public function saveSummary(int $messageId, string $summary): void
    {
        $this->db->execute(
            "UPDATE coaching_messages SET summary = ? WHERE id = ?",
            [mb_substr($summary, 0, 1000), $messageId]
        );
    }

    /**
     * Aktive Bubble-Session holen oder erstellen.
     */
    public function getOrCreateBubbleSession(int $userId, int $webappId, int $coachId): int
    {
        // Aktive Session der letzten 2 Stunden?
        $session = $this->db->queryOne(
            "SELECT id FROM coaching_sessions
             WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'
               AND status = 'active' AND updated_at > DATE_SUB(NOW(), INTERVAL 2 HOUR)
             ORDER BY updated_at DESC LIMIT 1",
            [$userId, $webappId]
        );

        if ($session) return (int) $session->id;

        // Neue Session
        return $this->db->insert(
            "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, title, status, session_type, started_at, created_at, updated_at)
             VALUES (?, ?, ?, 'Bubble-Chat', 'active', 'bubble', NOW(), NOW(), NOW())",
            [$webappId, $coachId, $userId]
        );
    }

    /**
     * Nachricht speichern.
     */
    public function saveMessage(int $sessionId, int $senderId, string $content, bool $isAi = false, ?string $sentiment = null, ?array $actions = null): int
    {
        return $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, sentiment, suggested_actions, created_at)
             VALUES (?, ?, ?, 'text', ?, ?, ?, NOW())",
            [$sessionId, $senderId, $content, $isAi ? 1 : 0, $sentiment ?? 'neutral', $actions ? json_encode($actions) : null]
        );
    }

    /**
     * Chat-Verlauf fuer DSGVO loeschen.
     */
    public function deleteUserHistory(int $userId, int $webappId): int
    {
        $sessions = $this->db->query(
            "SELECT id FROM coaching_sessions WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'",
            [$userId, $webappId]
        );
        $count = 0;
        foreach ($sessions as $s) {
            $count += $this->db->execute("DELETE FROM coaching_messages WHERE session_id = ?", [$s->id]);
        }
        $this->db->execute(
            "DELETE FROM coaching_sessions WHERE member_id = ? AND webapp_id = ? AND session_type = 'bubble'",
            [$userId, $webappId]
        );
        return $count;
    }
}

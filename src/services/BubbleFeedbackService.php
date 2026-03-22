<?php
/**
 * glulando.de — Bubble Feedback Service v1.0
 * Thumbs Up/Down, Knowledge Gap Detection, Response Quality Scoring.
 * Drei Systeme die zusammen die Bubble-Qualitaet steigern.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleFeedbackService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ══════════════════════════════════════════
    // FEEDBACK (Thumbs Up/Down)
    // ══════════════════════════════════════════

    /**
     * Feedback speichern.
     */
    public function saveFeedback(int $webappId, int $userId, string $rating, ?int $messageId = null, ?int $sessionId = null, ?string $reason = null, ?string $aiExcerpt = null, ?string $userQuestion = null, ?string $topic = null): int
    {
        return $this->db->insert(
            "INSERT INTO bubble_feedback (webapp_id, user_id, message_id, session_id, rating, reason, ai_response_excerpt, user_question_excerpt, topic, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webappId, $userId, $messageId, $sessionId, $rating,
             $reason ? mb_substr($reason, 0, 255) : null,
             $aiExcerpt ? mb_substr($aiExcerpt, 0, 500) : null,
             $userQuestion ? mb_substr($userQuestion, 0, 500) : null,
             $topic]
        );
    }

    /**
     * Feedback-Stats fuer Admin-Dashboard.
     */
    public function getStats(int $webappId, int $days = 30): array
    {
        $total = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    SUM(CASE WHEN rating = 'up' THEN 1 ELSE 0 END) as thumbs_up,
                    SUM(CASE WHEN rating = 'down' THEN 1 ELSE 0 END) as thumbs_down
             FROM bubble_feedback WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$webappId, $days]
        );

        $up = (int) ($total->thumbs_up ?? 0);
        $down = (int) ($total->thumbs_down ?? 0);
        $all = $up + $down;

        $byTopic = $this->db->query(
            "SELECT topic, COUNT(*) as total,
                    SUM(CASE WHEN rating = 'up' THEN 1 ELSE 0 END) as up_count,
                    SUM(CASE WHEN rating = 'down' THEN 1 ELSE 0 END) as down_count
             FROM bubble_feedback WHERE webapp_id = ? AND topic IS NOT NULL
               AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY topic ORDER BY total DESC LIMIT 10",
            [$webappId, $days]
        );

        return [
            'total'            => $all,
            'thumbs_up'        => $up,
            'thumbs_down'      => $down,
            'satisfaction_pct'  => $all > 0 ? round($up / $all * 100, 1) : 0,
            'by_topic'         => $byTopic,
        ];
    }

    /**
     * Schlechteste Antworten (fuer Prompt-Optimierung).
     */
    public function getWorstResponses(int $webappId, int $limit = 10): array
    {
        return $this->db->query(
            "SELECT user_question_excerpt, ai_response_excerpt, reason, topic, COUNT(*) as down_count
             FROM bubble_feedback WHERE webapp_id = ? AND rating = 'down'
               AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY user_question_excerpt ORDER BY down_count DESC LIMIT ?",
            [$webappId, $limit]
        );
    }

    // ══════════════════════════════════════════
    // KNOWLEDGE GAP DETECTION
    // ══════════════════════════════════════════

    /**
     * Knowledge Gap loggen wenn RAG-Suche schlecht war.
     */
    public function logKnowledgeGap(int $webappId, string $question, float $maxScore, int $chunksFound, ?string $topic = null): void
    {
        // Threshold: Score < 0.5 ODER weniger als 3 Chunks
        if ($maxScore >= 0.5 && $chunksFound >= 3) return;

        // Aehnliche Gap schon vorhanden?
        $normalized = mb_strtolower(trim($question));
        $existing = $this->db->queryOne(
            "SELECT id, occurrence_count FROM bubble_knowledge_gaps
             WHERE webapp_id = ? AND status = 'open'
               AND LOWER(question) LIKE ? LIMIT 1",
            [$webappId, '%' . mb_substr($normalized, 0, 50) . '%']
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE bubble_knowledge_gaps SET occurrence_count = occurrence_count + 1, updated_at = NOW()
                 WHERE id = ?",
                [$existing->id]
            );
            return;
        }

        $this->db->insert(
            "INSERT INTO bubble_knowledge_gaps (webapp_id, question, topic, rag_max_score, rag_chunks_found, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$webappId, mb_substr($question, 0, 1000), $topic, $maxScore, $chunksFound]
        );
    }

    /**
     * Offene Knowledge Gaps fuer Admin.
     */
    public function getKnowledgeGaps(int $webappId, int $limit = 20): array
    {
        return $this->db->query(
            "SELECT id, question, topic, rag_max_score, rag_chunks_found, occurrence_count, created_at
             FROM bubble_knowledge_gaps
             WHERE webapp_id = ? AND status = 'open'
             ORDER BY occurrence_count DESC, created_at DESC LIMIT ?",
            [$webappId, $limit]
        );
    }

    /**
     * Gap als bearbeitet markieren.
     */
    public function resolveGap(int $id, string $status = 'content_created'): void
    {
        $this->db->execute(
            "UPDATE bubble_knowledge_gaps SET status = ? WHERE id = ?",
            [$status, $id]
        );
    }

    /**
     * Top-Gap-Themen (fuer Wochen-Report).
     */
    public function getTopGapTopics(int $webappId, int $limit = 5): array
    {
        return $this->db->query(
            "SELECT topic, SUM(occurrence_count) as total, COUNT(*) as unique_questions
             FROM bubble_knowledge_gaps WHERE webapp_id = ? AND status = 'open' AND topic IS NOT NULL
             GROUP BY topic ORDER BY total DESC LIMIT ?",
            [$webappId, $limit]
        );
    }

    // ══════════════════════════════════════════
    // RESPONSE QUALITY SCORING
    // ══════════════════════════════════════════

    /**
     * Schneller Quality-Check einer KI-Antwort.
     * Heuristik-basiert (kein API-Call): Score 1-5.
     */
    public static function scoreResponse(string $response, string $question, bool $ragUsed = false): int
    {
        $score = 3; // Basis

        $rLen = mb_strlen($response);
        $qLen = mb_strlen($question);

        // Zu kurz fuer eine komplexe Frage?
        if ($rLen < 50 && $qLen > 100) $score--;

        // Angemessene Laenge?
        if ($rLen >= 100 && $rLen <= 800) $score++;

        // Konkrete Inhalte (Zahlen, Listen, Schritte)?
        if (preg_match('/\d+/', $response)) $score++;
        if (preg_match('/\b(schritt|tipp|beispiel|empfehlung)\b/iu', $response)) $score++;

        // Halluzinations-Indikatoren (vage Formulierungen)
        $vague = ['ich bin nicht sicher', 'moeglicherweise', 'es koennte sein',
            'ich weiss leider nicht', 'dazu habe ich keine information'];
        foreach ($vague as $v) {
            if (mb_stripos($response, $v) !== false) { $score--; break; }
        }

        // RAG genutzt = tendenziell besser
        if ($ragUsed) $score++;

        // Clamp 1-5
        return max(1, min(5, $score));
    }

    /**
     * Quality-Score in Analytics speichern.
     */
    public function logQuality(int $analyticsId, int $score): void
    {
        $this->db->execute(
            "UPDATE bubble_conversation_analytics SET quality_score = ? WHERE id = ?",
            [$score, $analyticsId]
        );
    }
}

<?php
/**
 * BubbleFeedbackController v1.0
 * Feature 2: POST /bubble/feedback — 👍/👎 Feedback speichern + AgentLearning
 * Feature 10: POST /bubble/pin — KI-Antwort in Wissensbasis speichern
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AgentLearningService;
use Glulando\Services\RagService;

class BubbleFeedbackController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /api/v1/bubble/feedback */
    public function submitFeedback(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input     = json_decode(file_get_contents('php://input'), true) ?: [];
        $messageId = (int)($input['message_id'] ?? 0);
        $rating    = $input['rating'] ?? ''; // 'up' | 'down'
        $comment   = mb_substr(trim($input['comment'] ?? ''), 0, 200);

        if (!in_array($rating, ['up', 'down'])) { Response::error('rating muss up oder down sein.', 422); return; }

        // Sicherstellen dass Message zur WebApp gehoert
        $msg = $this->db->queryOne(
            "SELECT id, content, agent_key FROM chat_messages WHERE id = ? AND webapp_id = ? AND user_id = ? LIMIT 1",
            [$messageId, $wid, $user->sub]
        );
        if (!$msg) { Response::error('Nachricht nicht gefunden.', 404); return; }

        // Feedback speichern (Upsert)
        $existing = $this->db->queryOne(
            "SELECT id FROM bubble_message_feedback WHERE message_id = ? AND user_id = ?",
            [$messageId, $user->sub]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE bubble_message_feedback SET rating = ?, comment = ?, updated_at = NOW() WHERE id = ?",
                [$rating, $comment ?: null, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO bubble_message_feedback (message_id, webapp_id, user_id, rating, comment, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                [$messageId, $wid, $user->sub, $rating, $comment ?: null]
            );
        }

        // Bei negativem Feedback: AgentLearning-Signal senden
        if ($rating === 'down') {
            try {
                $learning = new AgentLearningService();
                $topic    = $comment ?: 'quality_feedback';
                $learning->observe($wid, 'negative_feedback', $topic, [
                    'message_id' => $messageId,
                    'reason'     => $comment,
                    'content_preview' => mb_substr($msg->content, 0, 200),
                    'summary' => "Negative Rueckmeldung auf Antwort: {$comment}",
                ]);
            } catch (\Throwable $e) {
                error_log("BubbleFeedback AgentLearning Fehler: " . $e->getMessage());
            }
        }

        Response::success(['message' => 'Feedback gespeichert.']);
    }

    /** POST /api/v1/bubble/pin */
    public function pinToKnowledge(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $input     = json_decode(file_get_contents('php://input'), true) ?: [];
        $messageId = (int)($input['message_id'] ?? 0);
        $content   = mb_substr(trim($input['content'] ?? ''), 0, 800);

        if (empty($content)) { Response::error('Kein Inhalt zum Speichern.', 422); return; }

        // Pruefen ob schon gepinnt
        $existing = $this->db->queryOne(
            "SELECT id FROM bubble_pinned_answers WHERE message_id = ? AND webapp_id = ?",
            [$messageId, $wid]
        );
        if ($existing) { Response::success(['message' => 'Bereits gespeichert.']); return; }

        // In RAG-Wissensbasis speichern
        try {
            $rag = new RagService();
            $rag->addDocument($wid, [
                'title'   => 'Gespeicherte KI-Antwort (' . date('d.m.Y') . ')',
                'content' => $content,
                'source'  => 'bubble_pin',
                'user_id' => $user->sub,
            ]);
        } catch (\Throwable $e) {
            error_log("BubblePin RAG Fehler: " . $e->getMessage());
            // Nicht fataler Fehler — weiter mit DB-Speicherung
        }

        // DB-Record fuer Tracking
        $this->db->insert(
            "INSERT INTO bubble_pinned_answers (message_id, webapp_id, user_id, content, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$messageId, $wid, $user->sub, $content]
        );

        Response::success(['message' => 'In Wissensbasis gespeichert.']);
    }
}

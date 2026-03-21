<?php
/**
 * glulando.de — Micro Content Controller v1.0
 * Member-facing: aktuelle Micro-Contents abrufen + Quiz beantworten.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MicroContentController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/micro-content — Heutige Inhalte fuer den Member */
    public function today(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $items = $this->db->query(
            "SELECT id, content_type, title, body, quiz_data, created_at, answered_at, answer_correct
             FROM micro_content_log
             WHERE webapp_id = ? AND user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             ORDER BY created_at DESC LIMIT 5",
            [$wid, $user->sub]
        );

        $result = array_map(function($item) {
            $data = [
                'id' => (int)$item->id,
                'type' => $item->content_type,
                'title' => $item->title,
                'body' => $item->body,
                'created_at' => $item->created_at,
            ];
            if ($item->content_type === 'quiz' && $item->quiz_data) {
                $quiz = json_decode($item->quiz_data, true);
                $data['quiz'] = [
                    'question' => $quiz['question'] ?? '',
                    'options' => $quiz['options'] ?? [],
                ];
                // Korrekte Antwort nur zeigen wenn schon beantwortet
                if ($item->answered_at) {
                    $data['quiz']['correct'] = (int)($quiz['correct'] ?? 0);
                    $data['quiz']['explanation'] = $quiz['explanation'] ?? '';
                    $data['answered'] = true;
                    $data['answer_correct'] = (bool)$item->answer_correct;
                } else {
                    $data['answered'] = false;
                }
            }
            return $data;
        }, $items);

        Response::success(['items' => $result]);
    }

    /** POST /bubble/micro-content/{id}/answer — Quiz beantworten */
    public function answerQuiz(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $answer = $input['answer'] ?? null;
        if ($answer === null || !is_int($answer)) { Response::error('Antwort fehlt (answer: 0-3).', 422); return; }

        $item = $this->db->queryOne(
            "SELECT id, quiz_data, answered_at FROM micro_content_log WHERE id = ? AND webapp_id = ? AND user_id = ? AND content_type = 'quiz'",
            [$id, $wid, $user->sub]
        );
        if (!$item) { Response::error('Quiz nicht gefunden.', 404); return; }
        if ($item->answered_at) { Response::error('Bereits beantwortet.', 409); return; }

        $quiz = json_decode($item->quiz_data, true);
        $correct = (int)($quiz['correct'] ?? -1);
        $isCorrect = ($answer === $correct);

        $this->db->execute(
            "UPDATE micro_content_log SET answered_at = NOW(), answer_correct = ? WHERE id = ?",
            [$isCorrect ? 1 : 0, $id]
        );

        // Gamification: Punkte fuer richtige Antwort
        if ($isCorrect) {
            try {
                $this->db->insert(
                    "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id) VALUES (?, ?, 5, 'earn', 'Quiz richtig beantwortet', 'micro_content', ?)",
                    [$wid, $user->sub, $id]
                );
            } catch (\Exception $e) {}
        }

        Response::success([
            'correct' => $isCorrect,
            'correct_answer' => $correct,
            'explanation' => $quiz['explanation'] ?? '',
            'points_earned' => $isCorrect ? 5 : 0,
        ]);
    }
}

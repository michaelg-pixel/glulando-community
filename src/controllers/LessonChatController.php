<?php
/**
 * LessonChatController v1.0
 * Persistenter Chat-Verlauf fuer Kurs-Lektionen
 * GET  /lesson-chat/{videoId} — Verlauf laden
 * POST /lesson-chat           — Nachricht speichern
 * DELETE /lesson-chat/{videoId} — Verlauf loeschen
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LessonChatController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /lesson-chat/{videoId} */
    public function history(array $params): void
    {
        $user = $this->auth();
        $videoId = (int)($params['videoId'] ?? 0);
        if (!$videoId) { Response::success(['messages' => []]); return; }

        $msgs = $this->db->query(
            "SELECT role, content, created_at FROM lesson_chat_messages WHERE user_id = ? AND video_id = ? ORDER BY created_at ASC LIMIT 200",
            [$user->sub, $videoId]
        );

        $items = array_map(fn($m) => [
            'role' => $m->role,
            'content' => $m->content,
            'created_at' => $m->created_at
        ], $msgs);

        Response::success(['messages' => $items]);
    }

    /** POST /lesson-chat */
    public function store(array $params): void
    {
        $user = $this->auth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int)($input['course_id'] ?? 0);
        $videoId = (int)($input['video_id'] ?? 0);
        $role = in_array($input['role'] ?? '', ['user', 'agent']) ? $input['role'] : null;
        $content = trim($input['content'] ?? '');

        if (!$videoId || !$role || empty($content)) {
            Response::error('video_id, role und content erforderlich.', 422);
            return;
        }

        $this->db->insert(
            "INSERT INTO lesson_chat_messages (user_id, course_id, video_id, role, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$user->sub, $courseId, $videoId, $role, mb_substr($content, 0, 5000)]
        );

        Response::success(null, 'Gespeichert.');
    }

    /** DELETE /lesson-chat/{videoId} */
    public function clear(array $params): void
    {
        $user = $this->auth();
        $videoId = (int)($params['videoId'] ?? 0);
        if (!$videoId) { Response::error('videoId fehlt.', 422); return; }

        $deleted = $this->db->execute(
            "DELETE FROM lesson_chat_messages WHERE user_id = ? AND video_id = ?",
            [$user->sub, $videoId]
        );

        Response::success(['deleted' => $deleted], 'Verlauf gel\u00f6scht.');
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

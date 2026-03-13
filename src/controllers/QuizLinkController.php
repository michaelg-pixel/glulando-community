<?php
/**
 * glulando.de — Quiz Link Controller v1.0
 * Link/Unlink Quizzes zu Kursen via quiz_course_assignments
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class QuizLinkController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /admin/quizzes/{id}/link/{courseId} */
    public function link(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $webappId = $GLOBALS['webapp_id'] ?? null;

        $quizId = (int)($params['id'] ?? 0);
        $courseId = (int)($params['courseId'] ?? 0);

        // Validierung
        $quiz = $this->db->queryOne("SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?", [$quizId, $webappId]);
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); return; }

        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        // Duplikat-Check
        $exists = $this->db->queryOne(
            "SELECT id FROM quiz_course_assignments WHERE quiz_id = ? AND course_id = ?",
            [$quizId, $courseId]
        );
        if ($exists) { Response::success(null, 'Bereits verknuepft.'); return; }

        // Auch pruefen ob Quiz direkt diesem Kurs zugeordnet ist
        $direct = $this->db->queryOne("SELECT id FROM quizzes WHERE id = ? AND course_id = ?", [$quizId, $courseId]);
        if ($direct) { Response::success(null, 'Quiz gehoert bereits zu diesem Kurs.'); return; }

        $this->db->insert(
            "INSERT INTO quiz_course_assignments (quiz_id, course_id) VALUES (?, ?)",
            [$quizId, $courseId]
        );

        Response::success(null, 'Quiz verknuepft.');
    }

    /** DELETE /admin/quizzes/{id}/unlink/{courseId} */
    public function unlink(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $webappId = $GLOBALS['webapp_id'] ?? null;

        $quizId = (int)($params['id'] ?? 0);
        $courseId = (int)($params['courseId'] ?? 0);

        $quiz = $this->db->queryOne("SELECT id, course_id FROM quizzes WHERE id = ? AND webapp_id = ?", [$quizId, $webappId]);
        if (!$quiz) { Response::error('Quiz nicht gefunden.', 404); return; }

        // Assignment entfernen
        $this->db->execute(
            "DELETE FROM quiz_course_assignments WHERE quiz_id = ? AND course_id = ?",
            [$quizId, $courseId]
        );

        // Falls Quiz direkt dem Kurs zugeordnet ist, course_id auf NULL
        if ((int)$quiz->course_id === $courseId) {
            $this->db->execute("UPDATE quizzes SET course_id = 0 WHERE id = ?", [$quizId]);
        }

        Response::success(null, 'Quiz entfernt.');
    }
}

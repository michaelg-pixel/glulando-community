<?php
/**
 * glulando.de — Agent Executor Extended v1.0
 * Erweiterte KI-Aktionen: Lektionen, Webinare, Quizzes, Kurs-Status
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AgentExecutorExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/agent/execute-ext
     */
    public function execute(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($role->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); return;
        }

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $action = $input['action'] ?? '';
        $p      = $input['params'] ?? [];

        $result = match ($action) {
            'update_lesson'        => $this->updateLesson($wid, $p),
            'reorder_lessons'      => $this->reorderLessons($wid, $p),
            'update_webinar'       => $this->updateWebinar($wid, $p),
            'update_quiz'          => $this->updateQuiz($wid, $p),
            'add_quiz_question'    => $this->addQuizQuestion($wid, $p),
            'toggle_course_status' => $this->toggleCourseStatus($wid, $p),
            'toggle_quiz_status'   => $this->toggleQuizStatus($wid, $p),
            'send_member_mail'     => $this->sendMemberMail($wid, $user->sub, $p),
            default                => ['ok' => false, 'error' => 'Unbekannte Aktion: ' . $action],
        };

        if ($result['ok'] ?? false) {
            Response::success($result, $result['message'] ?? 'Aktion ausgefuehrt.');
        } else {
            Response::error($result['error'] ?? 'Fehler.', 400);
        }
    }

    /** Lektion/Modul bearbeiten (Titel, Beschreibung, Drip) */
    private function updateLesson(int $wid, array $p): array
    {
        $lessonId = (int)($p['lesson_id'] ?? 0);
        if (!$lessonId) return ['ok' => false, 'error' => 'Lesson-ID benoetigt.'];

        $lesson = $this->db->queryOne(
            "SELECT cm.* FROM course_modules cm JOIN courses c ON c.id = cm.course_id WHERE cm.id = ? AND c.webapp_id = ?",
            [$lessonId, $wid]
        );
        if (!$lesson) return ['ok' => false, 'error' => 'Lektion nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))       { $fields[] = "title = ?";       $vals[] = $p['title']; }
        if (isset($p['description']))  { $fields[] = "description = ?"; $vals[] = $p['description']; }
        if (isset($p['drip_days']))    { $fields[] = "drip_days = ?";   $vals[] = (int)$p['drip_days']; }
        if (!empty($p['drip_type']))   { $fields[] = "drip_type = ?";   $vals[] = $p['drip_type']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen.'];

        $vals[] = $lessonId;
        $this->db->execute("UPDATE course_modules SET " . implode(', ', $fields) . " WHERE id = ?", $vals);

        return ['ok' => true, 'message' => 'Lektion "' . $lesson->title . '" aktualisiert.', 'lesson_id' => $lessonId];
    }

    /** Lektionen umsortieren */
    private function reorderLessons(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        $order   = $p['order'] ?? []; // [{id: 1, sort_order: 0}, ...]
        if (!$courseId || !is_array($order) || empty($order)) {
            return ['ok' => false, 'error' => 'Course-ID und Order benoetigt.'];
        }
        $course = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        foreach ($order as $item) {
            $id = (int)($item['id'] ?? 0);
            $so = (int)($item['sort_order'] ?? 0);
            if ($id > 0) {
                $this->db->execute(
                    "UPDATE course_modules SET sort_order = ? WHERE id = ? AND course_id = ?",
                    [$so, $id, $courseId]
                );
            }
        }
        return ['ok' => true, 'message' => count($order) . ' Lektionen umsortiert.'];
    }

    /** Webinar bearbeiten */
    private function updateWebinar(int $wid, array $p): array
    {
        $webinarId = (int)($p['webinar_id'] ?? 0);
        if (!$webinarId) return ['ok' => false, 'error' => 'Webinar-ID benoetigt.'];

        $webinar = $this->db->queryOne(
            "SELECT * FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $wid]
        );
        if (!$webinar) return ['ok' => false, 'error' => 'Webinar nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))           { $fields[] = "title = ?";           $vals[] = $p['title']; }
        if (isset($p['description']))      { $fields[] = "description = ?";     $vals[] = $p['description']; }
        if (!empty($p['cta_text']))        { $fields[] = "cta_text = ?";        $vals[] = $p['cta_text']; }
        if (!empty($p['cta_button_text'])) { $fields[] = "cta_button_text = ?"; $vals[] = $p['cta_button_text']; }
        if (!empty($p['cta_url']))         { $fields[] = "cta_url = ?";         $vals[] = $p['cta_url']; }
        if (!empty($p['offer_title']))     { $fields[] = "offer_title = ?";     $vals[] = $p['offer_title']; }
        if (isset($p['offer_price']))      { $fields[] = "offer_price = ?";     $vals[] = (float)$p['offer_price']; }
        if (!empty($p['scarcity_text']))   { $fields[] = "scarcity_text = ?";   $vals[] = $p['scarcity_text']; }
        if (!empty($p['video_url']))       { $fields[] = "video_url = ?";       $vals[] = $p['video_url']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen.'];

        $vals[] = $webinarId;
        $this->db->execute("UPDATE webinars SET " . implode(', ', $fields) . " WHERE id = ?", $vals);

        return ['ok' => true, 'message' => 'Webinar "' . $webinar->title . '" aktualisiert.', 'webinar_id' => $webinarId, 'changes' => count($fields)];
    }

    /** Quiz bearbeiten */
    private function updateQuiz(int $wid, array $p): array
    {
        $quizId = (int)($p['quiz_id'] ?? 0);
        if (!$quizId) return ['ok' => false, 'error' => 'Quiz-ID benoetigt.'];

        $quiz = $this->db->queryOne(
            "SELECT * FROM quizzes WHERE id = ? AND webapp_id = ?", [$quizId, $wid]
        );
        if (!$quiz) return ['ok' => false, 'error' => 'Quiz nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))       { $fields[] = "title = ?";       $vals[] = $p['title']; }
        if (isset($p['description']))  { $fields[] = "description = ?"; $vals[] = $p['description']; }
        if (isset($p['pass_percent'])){ $fields[] = "pass_percent = ?"; $vals[] = (int)$p['pass_percent']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen.'];

        $vals[] = $quizId;
        $this->db->execute("UPDATE quizzes SET " . implode(', ', $fields) . " WHERE id = ?", $vals);

        return ['ok' => true, 'message' => 'Quiz "' . $quiz->title . '" aktualisiert.', 'quiz_id' => $quizId];
    }

    /** Quiz-Frage hinzufuegen */
    private function addQuizQuestion(int $wid, array $p): array
    {
        $quizId  = (int)($p['quiz_id'] ?? 0);
        $question = trim($p['question'] ?? '');
        $options  = $p['options'] ?? [];
        $correct  = (int)($p['correct_index'] ?? 0);
        if (!$quizId || !$question) return ['ok' => false, 'error' => 'Quiz-ID und Frage benoetigt.'];

        $quiz = $this->db->queryOne("SELECT id FROM quizzes WHERE id = ? AND webapp_id = ?", [$quizId, $wid]);
        if (!$quiz) return ['ok' => false, 'error' => 'Quiz nicht gefunden.'];

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) as mx FROM quiz_questions WHERE quiz_id = ?", [$quizId]
        );
        $newOrder = ((int)($maxOrder->mx ?? 0)) + 1;

        $qid = $this->db->insert(
            "INSERT INTO quiz_questions (quiz_id, question, options, correct_index, sort_order, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$quizId, $question, json_encode($options), $correct, $newOrder]
        );

        return ['ok' => true, 'message' => 'Frage hinzugefuegt: "' . mb_substr($question, 0, 50) . '..."', 'question_id' => $qid];
    }

    /** Kurs veroeffentlichen / zurueckziehen */
    private function toggleCourseStatus(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        $status   = ($p['status'] ?? '') === 'published' ? 'published' : 'draft';
        if (!$courseId) return ['ok' => false, 'error' => 'Course-ID benoetigt.'];

        $course = $this->db->queryOne("SELECT id, title, status FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        $this->db->execute("UPDATE courses SET status = ? WHERE id = ?", [$status, $courseId]);
        $label = $status === 'published' ? 'veroeffentlicht' : 'als Entwurf gespeichert';

        return ['ok' => true, 'message' => 'Kurs "' . $course->title . '" ' . $label . '.', 'course_id' => $courseId, 'new_status' => $status];
    }

    /** Quiz veroeffentlichen / zurueckziehen */
    private function toggleQuizStatus(int $wid, array $p): array
    {
        $quizId = (int)($p['quiz_id'] ?? 0);
        if (!$quizId) return ['ok' => false, 'error' => 'Quiz-ID benoetigt.'];

        $quiz = $this->db->queryOne("SELECT id, title, published FROM quizzes WHERE id = ? AND webapp_id = ?", [$quizId, $wid]);
        if (!$quiz) return ['ok' => false, 'error' => 'Quiz nicht gefunden.'];

        $newStatus = ($quiz->published ?? 0) ? 0 : 1;
        $this->db->execute("UPDATE quizzes SET published = ? WHERE id = ?", [$newStatus, $quizId]);

        return ['ok' => true, 'message' => 'Quiz "' . $quiz->title . '" ' . ($newStatus ? 'veroeffentlicht' : 'deaktiviert') . '.', 'quiz_id' => $quizId];
    }

    /** Admin-Mail an Member senden */
    private function sendMemberMail(int $wid, int $adminId, array $p): array
    {
        $memberId = (int)($p['member_id'] ?? 0);
        $subject  = trim($p['subject'] ?? '');
        $body     = trim($p['body'] ?? '');
        if (!$memberId || !$subject || !$body) return ['ok' => false, 'error' => 'Member-ID, Betreff und Text benoetigt.'];

        $member = $this->db->queryOne(
            "SELECT u.email, u.name FROM users u WHERE u.id = ? AND EXISTS (SELECT 1 FROM user_webapps uw WHERE uw.user_id = u.id AND uw.webapp_id = ?)",
            [$memberId, $wid]
        );
        if (!$member) return ['ok' => false, 'error' => 'Member nicht gefunden.'];

        // Speichere als Notification
        $this->db->insert(
            "INSERT INTO notifications (webapp_id, user_id, type, title, message, created_at) VALUES (?, ?, 'admin_mail', ?, ?, NOW())",
            [$wid, $memberId, $subject, $body]
        );

        return ['ok' => true, 'message' => 'Nachricht an ' . ($member->name ?? $member->email) . ' gesendet.'];
    }
}

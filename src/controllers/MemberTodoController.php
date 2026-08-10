<?php
/**
 * glulando.de — MemberTodoController v1.0 (10.08.2026)
 *
 * To-Do-Board (Kanban) des Mitgliederbereichs — JSON-CRUD.
 * Ausgelagert aus PlatformMemberAreaController v1.15 (Bloecke v1.9/v1.12/v1.13).
 * Logik unveraendert: Idempotenz fuer lektion-verknuepfte To-Dos, Notizen,
 * Sortierung, Besitzpruefung pro Datensatz.
 *
 * Aufruf weiterhin ueber PlatformMemberAreaController (Weiterleitungen),
 * damit public/index.php unveraendert bleibt.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Helpers\MemberAreaSession as S;
use Glulando\Services\MemberCourseStructure;

class MemberTodoController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function board(): void
    {
        $user = S::currentUser();
        if (!$user) { S::redirect('/mitglied'); return; }
        $uid = (int)$user->sub;

        if (!S::hasConsent($uid)) {
            S::rememberNext('/mitglied/todos');
            S::redirect('/mitglied/consent');
            return;
        }

        $todos = $this->db->query(
            "SELECT id, title, note, status, course_id, lesson_id, course_slug, course_title, sort_order
             FROM member_todos
             WHERE user_id = ? AND webapp_id = ?
             ORDER BY sort_order ASC, id ASC",
            [$uid, S::MASTER_WEBAPP_ID]
        );

        $cols = ['offen' => [], 'in_arbeit' => [], 'erledigt' => []];
        foreach ($todos as $t) {
            $key = isset($cols[$t->status]) ? $t->status : 'offen';
            $cols[$key][] = $t;
        }

        S::view('mitglied-todos', [
            'user'  => $user,
            'cols'  => $cols,
            'coach' => (new MemberCourseStructure())->coach(),
        ]);
    }

    public function create(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = S::currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;

        $body  = $this->jsonBody();
        $title = trim((string)($body['title'] ?? ''));
        if ($title === '') { http_response_code(400); echo json_encode(['ok' => false, 'error' => 'empty']); return; }
        $title = mb_substr($title, 0, 300);

        $note = array_key_exists('note', $body) ? trim((string)$body['note']) : '';
        $note = $note !== '' ? mb_substr($note, 0, 5000) : null;

        $courseId = isset($body['course_id']) ? (int)$body['course_id'] : 0;
        $courseSlug = null; $courseTitle = null; $lessonId = null;
        if ($courseId > 0) {
            $c = $this->db->queryOne(
                "SELECT c.id, c.slug, c.title FROM courses c
                 WHERE c.id = ? AND c.webapp_id = ? AND c.audience = ?
                   AND EXISTS (SELECT 1 FROM course_enrollments e
                     WHERE e.course_id = c.id AND e.user_id = ? AND e.status = 'active') LIMIT 1",
                [$courseId, S::MASTER_WEBAPP_ID, S::AUDIENCE, $uid]
            );
            if ($c) {
                $courseSlug = $c->slug; $courseTitle = $c->title;
                $lessonId = isset($body['lesson_id']) ? (int)$body['lesson_id'] : null;
            } else {
                $courseId = 0;
            }
        }

        if ($lessonId !== null && $lessonId > 0) {
            $dup = $this->db->queryOne(
                "SELECT id, title, note, status, course_slug, course_title, lesson_id
                 FROM member_todos
                 WHERE user_id = ? AND webapp_id = ? AND lesson_id = ? LIMIT 1",
                [$uid, S::MASTER_WEBAPP_ID, $lessonId]
            );
            if ($dup) {
                echo json_encode([
                    'ok' => true, 'existing' => true,
                    'todo' => [
                        'id' => (int)$dup->id, 'title' => $dup->title, 'note' => $dup->note,
                        'status' => $dup->status, 'course_slug' => $dup->course_slug,
                        'course_title' => $dup->course_title, 'lesson_id' => (int)$dup->lesson_id,
                    ],
                ]);
                return;
            }
        }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) AS m FROM member_todos WHERE user_id = ? AND status = 'offen'",
            [$uid]
        );
        $order = (int)($maxOrder->m ?? 0) + 1;

        $newId = $this->db->insert(
            "INSERT INTO member_todos
                (user_id, webapp_id, title, note, status, course_id, lesson_id, course_slug, course_title, sort_order)
             VALUES (?, ?, ?, ?, 'offen', ?, ?, ?, ?, ?)",
            [$uid, S::MASTER_WEBAPP_ID, $title, $note, ($courseId > 0 ? $courseId : null), $lessonId, $courseSlug, $courseTitle, $order]
        );

        echo json_encode([
            'ok' => true, 'existing' => false,
            'todo' => [
                'id' => (int)$newId, 'title' => $title, 'note' => $note, 'status' => 'offen',
                'course_slug' => $courseSlug, 'course_title' => $courseTitle,
                'lesson_id' => ($lessonId !== null ? (int)$lessonId : null),
            ],
        ]);
    }

    public function update(int $id): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = S::currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }

        $owned = $this->db->queryOne("SELECT id FROM member_todos WHERE id = ? AND user_id = ? LIMIT 1", [$id, $uid]);
        if (!$owned) { http_response_code(403); echo json_encode(['ok' => false]); return; }

        $body = $this->jsonBody();

        if (array_key_exists('status', $body)) {
            $st = (string)$body['status'];
            if (!in_array($st, ['offen', 'in_arbeit', 'erledigt'], true)) {
                http_response_code(400); echo json_encode(['ok' => false, 'error' => 'bad_status']); return;
            }
            $order = isset($body['sort_order']) ? (int)$body['sort_order'] : 0;
            $this->db->execute(
                "UPDATE member_todos SET status = ?, sort_order = ? WHERE id = ? AND user_id = ?",
                [$st, $order, $id, $uid]
            );
        }

        if (array_key_exists('title', $body)) {
            $title = trim((string)$body['title']);
            if ($title !== '') {
                $this->db->execute(
                    "UPDATE member_todos SET title = ? WHERE id = ? AND user_id = ?",
                    [mb_substr($title, 0, 300), $id, $uid]
                );
            }
        }

        if (array_key_exists('note', $body)) {
            $note = trim((string)$body['note']);
            $note = $note !== '' ? mb_substr($note, 0, 5000) : null;
            $this->db->execute("UPDATE member_todos SET note = ? WHERE id = ? AND user_id = ?", [$note, $id, $uid]);
        }

        echo json_encode(['ok' => true]);
    }

    public function delete(int $id): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $user = S::currentUser();
        if (!$user) { http_response_code(401); echo json_encode(['ok' => false]); return; }
        $uid = (int)$user->sub;
        if ($id <= 0) { http_response_code(400); echo json_encode(['ok' => false]); return; }

        $this->db->execute("DELETE FROM member_todos WHERE id = ? AND user_id = ?", [$id, $uid]);
        echo json_encode(['ok' => true]);
    }

    private function jsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $data = $raw ? json_decode($raw, true) : null;
        if (is_array($data)) return $data;
        return $_POST ?: [];
    }
}

<?php
/**
 * glulando.de — Agent Executor Controller v1.0
 * KI-gesteuerte Aktionen auf der Plattform.
 * Wird vom Frontend aufgerufen nachdem der User eine KI-Aktion bestaetigt hat.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\PushService;
use Glulando\Services\CreditService;

class AgentExecutorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/agent/execute
     * Body: { action, params }
     */
    public function execute(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? null;
        $tid  = $GLOBALS['tenant_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($role->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); return;
        }

        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $action = $input['action'] ?? '';
        $p      = $input['params'] ?? [];

        $result = match ($action) {
            'send_push'        => $this->sendPush($wid, $tid, $p),
            'send_push_course' => $this->sendPushCourse($wid, $p),
            'create_post'      => $this->createPost($wid, $user->sub, $p),
            'update_course'    => $this->updateCourse($wid, $p),
            'create_quiz_post' => $this->createQuizPost($wid, $user->sub, $p),
            'pin_post'         => $this->pinPost($wid, $p),
            default            => ['ok' => false, 'error' => 'Unbekannte Aktion: ' . $action],
        };

        if ($result['ok'] ?? false) {
            Response::success($result, $result['message'] ?? 'Aktion ausgefuehrt.');
        } else {
            Response::error($result['error'] ?? 'Fehler.', 400);
        }
    }

    /** Push an alle Members */
    private function sendPush(int $wid, ?int $tid, array $p): array
    {
        $title = trim($p['title'] ?? '');
        $body  = trim($p['body'] ?? '');
        $url   = $p['url'] ?? '/dashboard';
        if (!$title || !$body) return ['ok' => false, 'error' => 'Titel und Text benoetigt.'];

        try {
            $push = new PushService();
            $result = $push->sendToWebApp($wid, [
                'title' => $title, 'body' => $body, 'url' => $url,
                'icon' => '/assets/img/icon-192.png',
            ]);
            return ['ok' => true, 'message' => 'Push an alle Members gesendet.', 'sent' => $result['sent'] ?? 0];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Push-Fehler: ' . $e->getMessage()];
        }
    }

    /** Push an Kurs-Teilnehmer */
    private function sendPushCourse(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        $title   = trim($p['title'] ?? '');
        $body    = trim($p['body'] ?? '');
        if (!$courseId || !$title || !$body) return ['ok' => false, 'error' => 'Kurs-ID, Titel und Text benoetigt.'];

        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        $members = $this->db->query(
            "SELECT DISTINCT ce.user_id FROM course_enrollments ce WHERE ce.course_id = ? AND ce.webapp_id = ?
             UNION SELECT DISTINCT cp.user_id FROM course_progress cp WHERE cp.course_id = ?",
            [$courseId, $wid, $courseId]
        );

        $push = new PushService();
        $sent = 0;
        foreach ($members as $m) {
            try {
                $push->sendToUser((int)$m->user_id, $wid, [
                    'title' => $title, 'body' => $body,
                    'url' => '/courses/' . $courseId, 'icon' => '/assets/img/icon-192.png',
                ]);
                $sent++;
            } catch (\Throwable $e) {}
        }
        return ['ok' => true, 'message' => "Push an {$sent} Kurs-Teilnehmer gesendet.", 'sent' => $sent, 'course' => $course->title];
    }

    /** Community-Post erstellen */
    private function createPost(int $wid, int $userId, array $p): array
    {
        $content = trim($p['content'] ?? '');
        $spaceId = !empty($p['space_id']) ? (int)$p['space_id'] : null;
        $pin     = (bool)($p['pin'] ?? false);
        if (!$content) return ['ok' => false, 'error' => 'Post-Inhalt benoetigt.'];

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, space_id, content, is_pinned, likes_count, comments_count, created_at)
             VALUES (?, ?, ?, ?, ?, 0, 0, NOW())",
            [$wid, $userId, $spaceId, $content, $pin ? 1 : 0]
        );
        return ['ok' => true, 'message' => 'Community-Beitrag veroeffentlicht.', 'post_id' => $postId, 'preview' => mb_substr($content, 0, 80)];
    }

    /** Kurs-Beschreibung / Titel updaten */
    private function updateCourse(int $wid, array $p): array
    {
        $courseId = (int)($p['course_id'] ?? 0);
        if (!$courseId) return ['ok' => false, 'error' => 'Kurs-ID benoetigt.'];

        $course = $this->db->queryOne("SELECT id, title, description FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
        if (!$course) return ['ok' => false, 'error' => 'Kurs nicht gefunden.'];

        $fields = []; $vals = [];
        if (!empty($p['title']))       { $fields[] = "title = ?"; $vals[] = $p['title']; }
        if (!empty($p['description'])) { $fields[] = "description = ?"; $vals[] = $p['description']; }
        if (empty($fields)) return ['ok' => false, 'error' => 'Keine Aenderungen.'];

        $vals[] = $courseId;
        $this->db->execute("UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        return ['ok' => true, 'message' => 'Kurs "' . $course->title . '" aktualisiert.', 'course_id' => $courseId];
    }

    /** Feedback-Post mit Umfrage-Stil */
    private function createQuizPost(int $wid, int $userId, array $p): array
    {
        $question = trim($p['question'] ?? '');
        $courseId = (int)($p['course_id'] ?? 0);
        if (!$question) return ['ok' => false, 'error' => 'Frage benoetigt.'];

        $content = $question;
        if ($courseId) {
            $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $wid]);
            if ($course) $content = "Feedback zu \"" . $course->title . "\":\n\n" . $question;
        }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, is_pinned, likes_count, comments_count, created_at)
             VALUES (?, ?, ?, 1, 0, 0, NOW())",
            [$wid, $userId, $content]
        );
        return ['ok' => true, 'message' => 'Feedback-Post erstellt und angepinnt.', 'post_id' => $postId];
    }

    /** Post pinnen */
    private function pinPost(int $wid, array $p): array
    {
        $postId = (int)($p['post_id'] ?? 0);
        if (!$postId) return ['ok' => false, 'error' => 'Post-ID benoetigt.'];
        $post = $this->db->queryOne("SELECT id FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $wid]);
        if (!$post) return ['ok' => false, 'error' => 'Post nicht gefunden.'];
        $this->db->execute("UPDATE posts SET is_pinned = 1 WHERE id = ?", [$postId]);
        return ['ok' => true, 'message' => 'Post angepinnt.'];
    }
}

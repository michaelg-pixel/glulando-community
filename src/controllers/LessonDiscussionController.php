<?php
/**
 * LessonDiscussionController v1.0
 * Community-Diskussionen pro Lektion.
 * Members können Fragen stellen, antworten, liken.
 * KI kann automatisch antworten (optional).
 *
 * GET    /lessons/{courseId}/{videoId}/discussions
 * POST   /lessons/{courseId}/{videoId}/discussions
 * POST   /lessons/discussions/{id}/like
 * DELETE /lessons/discussions/{id}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LessonDiscussionController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /lessons/{courseId}/{videoId}/discussions
     * Diskussionen einer Lektion laden (mit Antworten).
     */
    public function index(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['courseId'] ?? 0);
        $videoId = $params['videoId'] ?? '';

        if (!$courseId || empty($videoId)) {
            Response::error('courseId und videoId erforderlich.', 422); return;
        }

        // Haupt-Posts laden (parent_id IS NULL)
        $posts = $this->db->query(
            "SELECT d.*, u.name, u.first_name, u.last_name,
                    (SELECT COUNT(*) FROM lesson_discussion_likes WHERE discussion_id = d.id) as likes_count,
                    EXISTS(SELECT 1 FROM lesson_discussion_likes WHERE discussion_id = d.id AND user_id = ?) as user_liked
             FROM lesson_discussions d
             JOIN users u ON u.id = d.user_id
             WHERE d.webapp_id = ? AND d.course_id = ? AND d.video_id = ?
             AND d.parent_id IS NULL AND d.status = 'active'
             ORDER BY d.is_pinned DESC, d.created_at DESC
             LIMIT 50",
            [$user->sub, $webapp->id, $courseId, $videoId]
        );

        $postIds = array_map(fn($p) => $p->id, $posts);
        $replies = [];
        if (!empty($postIds)) {
            $placeholders = implode(',', array_fill(0, count($postIds), '?'));
            $replyRows = $this->db->query(
                "SELECT d.*, u.name, u.first_name, u.last_name,
                        (SELECT COUNT(*) FROM lesson_discussion_likes WHERE discussion_id = d.id) as likes_count,
                        EXISTS(SELECT 1 FROM lesson_discussion_likes WHERE discussion_id = d.id AND user_id = ?) as user_liked
                 FROM lesson_discussions d
                 JOIN users u ON u.id = d.user_id
                 WHERE d.parent_id IN ({$placeholders}) AND d.status = 'active'
                 ORDER BY d.created_at ASC",
                array_merge([$user->sub], $postIds)
            );
            foreach ($replyRows as $r) {
                $replies[(int) $r->parent_id][] = $this->formatPost($r, $user->sub);
            }
        }

        $items = [];
        foreach ($posts as $p) {
            $item = $this->formatPost($p, $user->sub);
            $item['replies'] = $replies[(int) $p->id] ?? [];
            $item['reply_count'] = count($item['replies']);
            $items[] = $item;
        }

        Response::success([
            'discussions' => $items,
            'count' => count($items),
            'course_id' => $courseId,
            'video_id' => $videoId,
        ]);
    }

    /**
     * POST /lessons/{courseId}/{videoId}/discussions
     * Neuen Beitrag oder Antwort erstellen.
     * Body: { "content": "...", "parent_id": null, "video_timestamp": 123 }
     */
    public function create(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['courseId'] ?? 0);
        $videoId = $params['videoId'] ?? '';
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $content = trim($input['content'] ?? '');
        if (empty($content) || mb_strlen($content) < 3) {
            Response::error('Mindestens 3 Zeichen.', 422); return;
        }
        if (mb_strlen($content) > 2000) {
            Response::error('Maximal 2000 Zeichen.', 422); return;
        }

        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;
        $videoTimestamp = !empty($input['video_timestamp']) ? (int) $input['video_timestamp'] : null;

        // Prüfen ob Parent existiert
        if ($parentId) {
            $parent = $this->db->queryOne(
                "SELECT id FROM lesson_discussions WHERE id = ? AND webapp_id = ? AND status = 'active'",
                [$parentId, $webapp->id]
            );
            if (!$parent) {
                Response::error('Ursprungsbeitrag nicht gefunden.', 404); return;
            }
        }

        $id = $this->db->insert(
            "INSERT INTO lesson_discussions (webapp_id, course_id, video_id, user_id, parent_id, content, video_timestamp, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webapp->id, $courseId, $videoId, $user->sub, $parentId, $content, $videoTimestamp]
        );

        $post = $this->db->queryOne(
            "SELECT d.*, u.name, u.first_name, u.last_name
             FROM lesson_discussions d JOIN users u ON u.id = d.user_id WHERE d.id = ?",
            [(int) $id]
        );

        Response::success($this->formatPost($post, $user->sub), 'Beitrag erstellt.', 201);
    }

    /**
     * POST /lessons/discussions/{id}/like
     * Like toggeln.
     */
    public function like(array $params): void
    {
        $user = $this->auth();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM lesson_discussion_likes WHERE discussion_id = ? AND user_id = ?",
            [$id, $user->sub]
        );

        if ($existing) {
            $this->db->execute("DELETE FROM lesson_discussion_likes WHERE id = ?", [$existing->id]);
            Response::success(['liked' => false], 'Like entfernt.');
        } else {
            $this->db->insert(
                "INSERT INTO lesson_discussion_likes (discussion_id, user_id) VALUES (?, ?)",
                [$id, $user->sub]
            );
            Response::success(['liked' => true], 'Geliked.');
        }
    }

    /**
     * DELETE /lessons/discussions/{id}
     * Eigenen Beitrag loeschen.
     */
    public function delete(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->getWebApp($user);
        $id = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id FROM lesson_discussions WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        if (!$post) { Response::error('Nicht gefunden.', 404); return; }

        // Nur eigene Beitraege oder Admin
        $userRole = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRole->role ?? '', ['admin', 'superadmin']);

        if ((int) $post->user_id !== (int) $user->sub && !$isAdmin) {
            Response::error('Keine Berechtigung.', 403); return;
        }

        $this->db->execute("UPDATE lesson_discussions SET status = 'deleted' WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    private function formatPost(object $p, int $currentUserId): array
    {
        $firstName = $p->first_name ?? '';
        $name = $firstName ?: ($p->name ?? 'Anonym');
        $initials = mb_strtoupper(mb_substr($firstName ?: ($p->name ?? '?'), 0, 1));
        if (!empty($p->last_name)) $initials .= mb_strtoupper(mb_substr($p->last_name, 0, 1));

        return [
            'id' => (int) $p->id,
            'user_id' => (int) $p->user_id,
            'user_name' => $name,
            'user_initials' => $initials,
            'content' => $p->content,
            'video_timestamp' => $p->video_timestamp ? (int) $p->video_timestamp : null,
            'timestamp_display' => $p->video_timestamp ? sprintf('%d:%02d', intdiv((int) $p->video_timestamp, 60), (int) $p->video_timestamp % 60) : null,
            'likes_count' => (int) ($p->likes_count ?? 0),
            'user_liked' => (bool) ($p->user_liked ?? false),
            'is_pinned' => (bool) ($p->is_pinned ?? false),
            'is_ai_answer' => (bool) ($p->is_ai_answer ?? false),
            'is_own' => (int) $p->user_id === $currentUserId,
            'parent_id' => $p->parent_id ? (int) $p->parent_id : null,
            'created_at' => $p->created_at,
        ];
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $webapp = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$webappId]);
            if ($webapp) return $webapp;
        }
        $webapp = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $webapp;
    }
}

<?php
/**
 * glulando.de — Scheduled Post Controller v1.0
 * CRUD fuer geplante Community-Posts + Kalender-API
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ScheduledPostController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/admin/scheduled-posts?month=2026-03 */
    public function index(): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $month = $_GET['month'] ?? date('Y-m');
        $start = $month . '-01 00:00:00';
        $end = date('Y-m-t 23:59:59', strtotime($start));

        $posts = $this->db->query(
            "SELECT id, content, media_url, media_type, status, scheduled_at, published_post_id, created_at
             FROM scheduled_posts WHERE webapp_id = ? AND user_id = ? AND scheduled_at BETWEEN ? AND ?
             ORDER BY scheduled_at ASC",
            [$webapp->id, $user->sub, $start, $end]
        );

        // Gruppieren nach Tag
        $calendar = [];
        foreach ($posts as $p) {
            $day = substr($p->scheduled_at, 0, 10);
            $calendar[$day][] = [
                'id' => $p->id,
                'content' => mb_substr($p->content, 0, 120),
                'full_content' => $p->content,
                'media_url' => $p->media_url,
                'media_type' => $p->media_type,
                'status' => $p->status,
                'scheduled_at' => $p->scheduled_at,
                'published_post_id' => $p->published_post_id,
            ];
        }

        Response::success(['calendar' => $calendar, 'month' => $month]);
    }

    /** POST /api/v1/admin/scheduled-posts */
    public function store(): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $content = trim($input['content'] ?? '');
        $scheduledAt = $input['scheduled_at'] ?? null;
        $status = $input['status'] ?? 'scheduled';

        if (empty($content)) Response::error('Inhalt darf nicht leer sein.', 422);
        if (mb_strlen($content) > 5000) Response::error('Max 5000 Zeichen.', 422);
        if (!$scheduledAt) Response::error('Datum erforderlich.', 422);
        if (!in_array($status, ['draft', 'scheduled'])) $status = 'scheduled';

        $ts = strtotime($scheduledAt);
        if (!$ts || $ts < time() - 60) Response::error('Datum muss in der Zukunft liegen.', 422);

        $id = $this->db->insert(
            "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, status, scheduled_at) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $user->sub, $content, $input['media_url'] ?? null, $input['media_type'] ?? null, $status, date('Y-m-d H:i:s', $ts)]
        );

        Response::success(['id' => $id], 'Post geplant.', 201);
    }

    /** PATCH /api/v1/admin/scheduled-posts/{id} */
    public function update(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $post = $this->db->queryOne(
            "SELECT id, status FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $webapp->id, $user->sub]
        );
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);

        $sets = []; $vals = [];
        if (isset($input['content'])) { $sets[] = 'content = ?'; $vals[] = trim($input['content']); }
        if (isset($input['scheduled_at'])) {
            $ts = strtotime($input['scheduled_at']);
            if ($ts && $ts > time()) { $sets[] = 'scheduled_at = ?'; $vals[] = date('Y-m-d H:i:s', $ts); }
        }
        if (isset($input['status']) && in_array($input['status'], ['draft', 'scheduled'])) {
            $sets[] = 'status = ?'; $vals[] = $input['status'];
        }
        if (empty($sets)) Response::error('Nichts zu aktualisieren.', 422);

        $vals[] = $id;
        $this->db->execute("UPDATE scheduled_posts SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert.');
    }

    /** DELETE /api/v1/admin/scheduled-posts/{id} */
    public function destroy(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, status FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$id, $webapp->id, $user->sub]
        );
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);

        $this->db->execute("DELETE FROM scheduled_posts WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    /** POST /api/v1/admin/scheduled-posts/{id}/publish — Manuell sofort posten */
    public function publishNow(array $params): void
    {
        $user = $this->auth();
        $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);

        $sp = $this->db->queryOne(
            "SELECT * FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ? AND status IN ('draft','scheduled')",
            [$id, $webapp->id, $user->sub]
        );
        if (!$sp) Response::error('Nicht gefunden oder bereits veroeffentlicht.', 404);

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, 0, 0, 0, NOW())",
            [$webapp->id, $user->sub, $sp->content, $sp->media_url, $sp->media_type]
        );

        $this->db->execute("UPDATE scheduled_posts SET status = 'published', published_post_id = ? WHERE id = ?", [$postId, $id]);
        Response::success(['post_id' => $postId], 'Sofort veroeffentlicht.');
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = Database::getInstance()->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return $w;
    }
}

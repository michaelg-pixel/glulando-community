<?php
/**
 * glulando.de — Countdown Post Controller v1.0
 * Ermöglicht Admins, einen Countdown-Timer auf Community-Posts zu setzen.
 * Speichert countdown_target in posts.metadata JSON.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CountdownPostController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /community/countdown-posts
     * Liefert alle Posts mit aktivem Countdown für die aktuelle WebApp.
     */
    public function active(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $requestedWid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        $wid = $requestedWid ?: (int)$webapp->id;

        $posts = $this->db->query(
            "SELECT p.id AS post_id, p.metadata, p.is_pinned
             FROM posts p
             WHERE p.webapp_id = ?
               AND p.metadata IS NOT NULL
               AND JSON_EXTRACT(p.metadata, '$.countdown_target') IS NOT NULL
             ORDER BY p.is_pinned DESC, p.created_at DESC",
            [$wid]
        );

        $items = [];
        foreach ($posts as $p) {
            $meta = json_decode($p->metadata, true);
            if (empty($meta['countdown_target'])) continue;
            $items[] = [
                'post_id'          => (int)$p->post_id,
                'countdown_target' => $meta['countdown_target'],
                'countdown_label'  => $meta['countdown_label'] ?? 'Launch Countdown',
                'countdown_emoji'  => $meta['countdown_emoji'] ?? '🚀',
                'is_pinned'        => (bool)$p->is_pinned,
            ];
        }

        Response::success(['countdowns' => $items]);
    }

    /**
     * POST /community/countdown-posts/{id}
     * Setzt oder aktualisiert einen Countdown auf einem Post. Nur Admins.
     * Body: { "countdown_target": "2026-06-10T23:59:00", "countdown_label": "Launch", "countdown_emoji": "🚀" }
     */
    public function set(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);

        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) Response::error('Post nicht gefunden.', 404);
        if ((int)$post->webapp_id !== (int)$webapp->id) Response::error('Kein Zugang.', 403);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $target = $input['countdown_target'] ?? null;

        if (!$target || strtotime($target) === false) {
            Response::error('Ungültiges Datum für countdown_target.', 422);
        }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        $meta['countdown_target'] = $target;
        $meta['countdown_label']  = trim($input['countdown_label'] ?? 'Launch Countdown');
        $meta['countdown_emoji']  = trim($input['countdown_emoji'] ?? '🚀');

        $this->db->execute(
            "UPDATE posts SET metadata = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $postId]
        );

        Response::success([
            'post_id'          => $postId,
            'countdown_target' => $meta['countdown_target'],
            'countdown_label'  => $meta['countdown_label'],
            'countdown_emoji'  => $meta['countdown_emoji'],
        ], 'Countdown gesetzt.');
    }

    /**
     * DELETE /community/countdown-posts/{id}
     * Entfernt den Countdown von einem Post.
     */
    public function remove(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);

        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) Response::error('Post nicht gefunden.', 404);
        if ((int)$post->webapp_id !== (int)$webapp->id) Response::error('Kein Zugang.', 403);

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        unset($meta['countdown_target'], $meta['countdown_label'], $meta['countdown_emoji']);

        $metaJson = empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE);
        $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?", [$metaJson, $postId]);

        Response::success(null, 'Countdown entfernt.');
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function requireAdmin(object $user): void
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($u->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403);
            exit;
        }
    }
}

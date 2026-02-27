<?php
/**
 * glulando.de — Like Controller
 * Block 4: Toggle-Like auf Posts.
 *
 * Endpunkte:
 * - POST /posts/{id}/like → Like/Unlike Toggle
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LikeController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/posts/{id}/like
     * Toggle: Liked → Unlike, Not liked → Like.
     */
    public function toggle(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $postId = (int) ($params['id'] ?? 0);

        // Post existiert?
        $post = $this->db->queryOne(
            "SELECT id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );

        if (!$post) {
            Response::error('Post nicht gefunden.', 404);
        }

        // Existiert bereits ein Like?
        $existing = $this->db->queryOne(
            "SELECT id FROM likes WHERE post_id = ? AND user_id = ?",
            [$postId, $user->sub]
        );

        if ($existing) {
            // Unlike
            $this->db->execute(
                "DELETE FROM likes WHERE post_id = ? AND user_id = ?",
                [$postId, $user->sub]
            );
            $this->db->execute(
                "UPDATE posts SET likes_count = GREATEST(likes_count - 1, 0) WHERE id = ?",
                [$postId]
            );

            $newCount = $this->db->queryOne("SELECT likes_count FROM posts WHERE id = ?", [$postId]);

            Response::success([
                'liked'       => false,
                'likes_count' => (int) $newCount->likes_count,
            ], 'Like entfernt.');
        } else {
            // Like
            $this->db->insert(
                "INSERT INTO likes (post_id, user_id, created_at) VALUES (?, ?, NOW())",
                [$postId, $user->sub]
            );
            $this->db->execute(
                "UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?",
                [$postId]
            );

            $newCount = $this->db->queryOne("SELECT likes_count FROM posts WHERE id = ?", [$postId]);

            Response::success([
                'liked'       => true,
                'likes_count' => (int) $newCount->likes_count,
            ], 'Liked!');
        }
    }

    // ─── Helpers ────────────────────────────────────────────

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }
}

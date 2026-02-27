<?php
/**
 * glulando.de — Comment Controller
 * Block 4: Verschachtelte Kommentare auf Posts.
 *
 * Endpunkte:
 * - POST   /posts/{id}/comments          → Kommentar erstellen
 * - PATCH  /comments/{id}                → Kommentar bearbeiten (nur eigene)
 * - DELETE /comments/{id}                → Kommentar löschen (eigene oder Admin)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommentController
{
    private Database $db;

    private const MAX_COMMENT_LENGTH = 2000;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/posts/{id}/comments
     * Body: { "content": "...", "parent_id": null }
     */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $postId = (int) ($params['id'] ?? 0);

        // Post existiert?
        $post = $this->db->queryOne(
            "SELECT id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );

        if (!$post) {
            Response::error('Post nicht gefunden.', 404);
        }

        $content = trim($input['content'] ?? '');
        if (empty($content)) {
            Response::error('Kommentar darf nicht leer sein.', 422);
        }

        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) {
            Response::error('Kommentar darf maximal ' . self::MAX_COMMENT_LENGTH . ' Zeichen lang sein.', 422);
        }

        // Optional: Parent-Kommentar (für verschachtelte Antworten)
        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;

        if ($parentId) {
            $parentExists = $this->db->queryOne(
                "SELECT id FROM comments WHERE id = ? AND post_id = ?",
                [$parentId, $postId]
            );
            if (!$parentExists) {
                Response::error('Eltern-Kommentar nicht gefunden.', 404);
            }
        }

        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, created_at)
             VALUES (?, ?, ?, ?, NOW())",
            [$postId, $user->sub, $parentId, $content]
        );

        // Comment Count hochzählen
        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?",
            [$postId]
        );

        // Kommentar mit Author laden
        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?",
            [$commentId]
        );

        Response::success([
            'comment' => [
                'id'         => $comment->id,
                'parent_id'  => $comment->parent_id,
                'content'    => $comment->content,
                'is_mine'    => true,
                'author'     => [
                    'id'     => $comment->user_id,
                    'name'   => $comment->author_name,
                    'avatar' => $comment->author_avatar,
                    'role'   => $comment->author_role,
                ],
                'created_at' => $comment->created_at,
            ],
        ], 'Kommentar erstellt', 201);
    }

    /**
     * PATCH /api/v1/comments/{id}
     * Body: { "content": "..." }
     */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();

        $commentId = (int) ($params['id'] ?? 0);

        $comment = $this->db->queryOne(
            "SELECT id, user_id FROM comments WHERE id = ?",
            [$commentId]
        );

        if (!$comment) {
            Response::error('Kommentar nicht gefunden.', 404);
        }

        if ((int) $comment->user_id !== (int) $user->sub) {
            Response::error('Du kannst nur eigene Kommentare bearbeiten.', 403);
        }

        $content = trim($input['content'] ?? '');
        if (empty($content)) {
            Response::error('Kommentar darf nicht leer sein.', 422);
        }

        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) {
            Response::error('Kommentar darf maximal ' . self::MAX_COMMENT_LENGTH . ' Zeichen lang sein.', 422);
        }

        $this->db->execute(
            "UPDATE comments SET content = ? WHERE id = ?",
            [$content, $commentId]
        );

        Response::success(null, 'Kommentar aktualisiert.');
    }

    /**
     * DELETE /api/v1/comments/{id}
     */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();

        $commentId = (int) ($params['id'] ?? 0);

        $comment = $this->db->queryOne(
            "SELECT id, user_id, post_id FROM comments WHERE id = ?",
            [$commentId]
        );

        if (!$comment) {
            Response::error('Kommentar nicht gefunden.', 404);
        }

        // Eigener Kommentar ODER Admin
        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        if ((int) $comment->user_id !== (int) $user->sub && !$isAdmin) {
            Response::error('Keine Berechtigung zum Löschen.', 403);
        }

        // Kind-Kommentare auch löschen
        $childCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM comments WHERE parent_id = ?",
            [$commentId]
        );
        $this->db->execute("DELETE FROM comments WHERE parent_id = ?", [$commentId]);
        $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]);

        // Comment Count aktualisieren
        $totalDeleted = 1 + (int) ($childCount->cnt ?? 0);
        $this->db->execute(
            "UPDATE posts SET comments_count = GREATEST(comments_count - ?, 0) WHERE id = ?",
            [$totalDeleted, $comment->post_id]
        );

        Response::success(null, 'Kommentar gelöscht.');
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

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

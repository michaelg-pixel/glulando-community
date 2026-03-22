<?php
/**
 * glulando.de — Member Posts Controller v1.0
 * Erlaubt Members eigene Posts + Kommentare zu loeschen.
 * Nur eigene Inhalte — keine fremden.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberPostsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /member/posts — Eigene Posts auflisten */
    public function listOwn(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $limit = min(20, max(1, (int) ($_GET['limit'] ?? 10)));

        $posts = $this->db->query(
            "SELECT id, LEFT(content, 100) as preview, likes_count, comments_count, is_pinned, created_at
             FROM posts WHERE webapp_id = ? AND user_id = ?
             ORDER BY created_at DESC LIMIT ?",
            [$wid, $user->sub, $limit]
        );

        Response::success(['posts' => $posts]);
    }

    /** DELETE /member/posts/{id} — Eigenen Post loeschen */
    public function deleteOwn(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $postId = (int) ($params['id'] ?? 0);

        // Nur eigene Posts!
        $post = $this->db->queryOne(
            "SELECT id FROM posts WHERE id = ? AND webapp_id = ? AND user_id = ?",
            [$postId, $wid, $user->sub]
        );
        if (!$post) { Response::error('Post nicht gefunden oder nicht deiner.', 404); return; }

        // Kommentare + Likes + Post loeschen
        $this->db->execute("DELETE FROM comments WHERE post_id = ?", [$postId]);
        try { $this->db->execute("DELETE FROM likes WHERE post_id = ?", [$postId]); } catch (\Throwable $e) {}
        $this->db->execute("DELETE FROM posts WHERE id = ?", [$postId]);

        Response::success(['deleted' => true, 'post_id' => $postId]);
    }

    /** DELETE /member/comments/{id} — Eigenen Kommentar loeschen */
    public function deleteOwnComment(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $commentId = (int) ($params['id'] ?? 0);

        $comment = $this->db->queryOne(
            "SELECT c.id, c.post_id FROM comments c
             JOIN posts p ON p.id = c.post_id
             WHERE c.id = ? AND c.user_id = ? AND p.webapp_id = ?",
            [$commentId, $user->sub, $wid]
        );
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]);
        $this->db->execute(
            "UPDATE posts SET comments_count = GREATEST(0, comments_count - 1) WHERE id = ?",
            [$comment->post_id]
        );

        Response::success(['deleted' => true]);
    }
}

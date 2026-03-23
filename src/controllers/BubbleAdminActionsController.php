<?php
/**
 * glulando.de — Bubble Admin Actions Controller v1.1
 * v1.1: + createPost — KI kann Beitraege direkt in der Community posten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BubbleAdminActionsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/bubble/actions/posts — Neuen Community-Beitrag erstellen.
     * Body: { content, space_id? }
     */
    public function createPost(array $params = []): void
    {
        $wid  = $GLOBALS['webapp_id'] ?? null;
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$wid || !$user) { Response::error('Nicht autorisiert.', 401); return; }

        $input   = json_decode(file_get_contents('php://input'), true) ?: [];
        $content = trim($input['content'] ?? '');
        if (empty($content)) { Response::error('Inhalt darf nicht leer sein.', 422); return; }
        if (mb_strlen($content) > 5000) { Response::error('Max. 5000 Zeichen.', 422); return; }

        $spaceId = !empty($input['space_id']) ? (int) $input['space_id'] : null;

        // Space-Validierung falls angegeben
        if ($spaceId) {
            $space = $this->db->queryOne(
                "SELECT id, name FROM community_spaces WHERE id = ? AND webapp_id = ?",
                [$spaceId, $wid]
            );
            if (!$space) { $spaceId = null; }
        }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, space_id, content, is_pinned, likes_count, comments_count, created_at)
             VALUES (?, ?, ?, ?, 0, 0, 0, NOW())",
            [$wid, $user->sub, $spaceId, $content]
        );

        Response::success([
            'post_id'  => $postId,
            'content'  => mb_substr($content, 0, 100),
            'space_id' => $spaceId,
            'preview'  => mb_substr($content, 0, 80),
        ], 'Beitrag ver\u00f6ffentlicht!');
    }

    /**
     * GET /admin/bubble/actions/posts — Letzte Posts auflisten.
     */
    public function listPosts(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $limit  = min(20, max(1, (int) ($_GET['limit'] ?? 10)));
        $userId = (int) ($_GET['user_id'] ?? 0);

        $sql = "SELECT p.id, p.content, p.user_id, p.is_pinned, p.likes_count, p.comments_count,
                       p.created_at, u.name as author_name, u.first_name as author_first
                FROM posts p JOIN users u ON u.id = p.user_id
                WHERE p.webapp_id = ?";
        $par = [$wid];

        if ($userId > 0) { $sql .= " AND p.user_id = ?"; $par[] = $userId; }
        $sql .= " ORDER BY p.created_at DESC LIMIT ?";
        $par[] = $limit;

        $posts = $this->db->query($sql, $par);

        $result = [];
        foreach ($posts as $p) {
            $result[] = [
                'id'        => (int) $p->id,
                'preview'   => mb_substr(strip_tags($p->content ?? ''), 0, 100),
                'author'    => $p->author_first ?: $p->author_name,
                'user_id'   => (int) $p->user_id,
                'pinned'    => (bool) $p->is_pinned,
                'likes'     => (int) $p->likes_count,
                'comments'  => (int) $p->comments_count,
                'created_at' => $p->created_at,
            ];
        }

        Response::success(['posts' => $result]);
    }

    /**
     * DELETE /admin/bubble/actions/posts/{id} — Post loeschen.
     */
    public function deletePost(array $params = []): void
    {
        $wid    = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        $postId = (int) ($params['id'] ?? 0);
        if ($postId <= 0) { Response::error('Post-ID fehlt.', 422); return; }

        $post = $this->db->queryOne(
            "SELECT id, content, user_id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $wid]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM comments WHERE post_id = ?", [$postId]);
        try { $this->db->execute("DELETE FROM likes WHERE post_id = ?", [$postId]); } catch (\Throwable $e) {}
        try { $this->db->execute("DELETE FROM comment_auto_reply_queue WHERE post_id = ?", [$postId]); } catch (\Throwable $e) {}
        $this->db->execute("DELETE FROM posts WHERE id = ?", [$postId]);

        Response::success(['deleted' => true, 'post_id' => $postId, 'preview' => mb_substr(strip_tags($post->content ?? ''), 0, 80)]);
    }

    /**
     * PATCH /admin/bubble/actions/posts/{id}/pin — Post pinnen/unpinnen.
     */
    public function togglePin(array $params = []): void
    {
        $wid    = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        $postId = (int) ($params['id'] ?? 0);
        $post   = $this->db->queryOne("SELECT id, is_pinned FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $wid]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }

        $newState = $post->is_pinned ? 0 : 1;
        $this->db->execute("UPDATE posts SET is_pinned = ? WHERE id = ?", [$newState, $postId]);
        Response::success(['pinned' => (bool) $newState, 'post_id' => $postId]);
    }

    /**
     * DELETE /admin/bubble/actions/comments/{id} — Kommentar loeschen.
     */
    public function deleteComment(array $params = []): void
    {
        $wid       = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        $commentId = (int) ($params['id'] ?? 0);
        $comment   = $this->db->queryOne(
            "SELECT c.id, c.post_id FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.id = ? AND p.webapp_id = ?",
            [$commentId, $wid]
        );
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); return; }

        $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]);
        $this->db->execute("UPDATE posts SET comments_count = GREATEST(0, comments_count - 1) WHERE id = ?", [$comment->post_id]);
        Response::success(['deleted' => true, 'comment_id' => $commentId]);
    }

    /**
     * GET /admin/bubble/actions/spaces — Spaces fuer Post-Auswahl.
     */
    public function listSpaces(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }
        $spaces = $this->db->query(
            "SELECT id, name, slug FROM community_spaces WHERE webapp_id = ? ORDER BY sort_order ASC, name ASC LIMIT 20",
            [$wid]
        );
        Response::success(['spaces' => $spaces ?: []]);
    }
}

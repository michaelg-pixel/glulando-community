<?php
/**
 * glulando.de — Post Controller v2.1
 * v2.1: reaction_counts + my_reaction im Feed
 *
 * Endpunkte:
 * - GET    /feed              → Community Feed (paginiert, gepinnte zuerst)
 * - POST   /posts             → Neuen Post erstellen
 * - GET    /posts/{id}        → Einzelnen Post mit Kommentaren laden
 * - PATCH  /posts/{id}        → Post bearbeiten (nur eigene)
 * - DELETE /posts/{id}        → Post loeschen (eigene oder Admin)
 * - POST   /posts/{id}/pin    → Post pinnen/unpinnen (Admin only)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PostController
{
    private Database $db;
    private const FEED_LIMIT = 20;
    private const MAX_CONTENT_LENGTH = 5000;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/feed?page=1&limit=20
     */
    public function feed(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min((int) ($_GET['limit'] ?? self::FEED_LIMIT), 50);
        $offset = ($page - 1) * $limit;

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts WHERE webapp_id = ?",
            [$webapp->id]
        );

        $posts = $this->db->query(
            "SELECT p.id, p.user_id, p.content, p.media_url, p.media_type,
                    p.likes_count, p.comments_count, p.is_pinned, p.created_at,
                    u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM posts p
             JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ?
             ORDER BY p.is_pinned DESC, p.created_at DESC
             LIMIT ? OFFSET ?",
            [$webapp->id, $limit, $offset]
        );

        $postIds = array_column($posts, 'id');

        // Meine Reaktionen laden
        $myReactions = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query(
                "SELECT post_id, reaction_type FROM likes WHERE user_id = ? AND post_id IN ({$ph})",
                array_merge([$user->sub], $postIds)
            );
            foreach ($rows as $r) { $myReactions[$r->post_id] = $r->reaction_type; }
        }

        // Reaction Counts pro Post
        $reactionCounts = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query(
                "SELECT post_id, reaction_type, COUNT(*) as cnt FROM likes WHERE post_id IN ({$ph}) GROUP BY post_id, reaction_type",
                $postIds
            );
            foreach ($rows as $r) {
                if (!isset($reactionCounts[$r->post_id])) $reactionCounts[$r->post_id] = [];
                $reactionCounts[$r->post_id][$r->reaction_type] = (int) $r->cnt;
            }
        }

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        $items = array_map(fn($p) => [
            'id'              => $p->id,
            'content'         => $p->content,
            'media_url'       => $p->media_url,
            'media_type'      => $p->media_type,
            'likes_count'     => (int) $p->likes_count,
            'comments_count'  => (int) $p->comments_count,
            'is_pinned'       => (bool) ($p->is_pinned ?? 0),
            'liked_by_me'     => isset($myReactions[$p->id]),
            'my_reaction'     => $myReactions[$p->id] ?? null,
            'reaction_counts' => $reactionCounts[$p->id] ?? [],
            'is_mine'         => (int) $p->user_id === (int) $user->sub,
            'is_admin'        => $isAdmin,
            'author'          => [
                'id'     => $p->user_id,
                'name'   => $p->author_name,
                'avatar' => $p->author_avatar,
                'role'   => $p->author_role,
            ],
            'created_at'      => $p->created_at,
        ], $posts);

        Response::success([
            'posts'      => $items,
            'is_admin'   => $isAdmin,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => (int) $total->cnt,
                'total_pages' => ceil((int) $total->cnt / $limit),
            ],
        ]);
    }

    /**
     * POST /api/v1/posts
     */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $content = trim($input['content'] ?? '');
        $mediaUrl = $input['media_url'] ?? null;
        $mediaType = $input['media_type'] ?? 'none';

        if (empty($content) && empty($mediaUrl)) {
            Response::error('Post braucht entweder Text oder ein Bild.', 422);
        }
        if (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
            Response::error('Post darf maximal ' . self::MAX_CONTENT_LENGTH . ' Zeichen lang sein.', 422);
        }
        if (!in_array($mediaType, ['image', 'video', 'none'])) { $mediaType = 'none'; }
        if ($mediaType !== 'none' && empty($mediaUrl)) { $mediaType = 'none'; }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, likes_count, comments_count, is_pinned, created_at)
             VALUES (?, ?, ?, ?, ?, 0, 0, 0, NOW())",
            [$webapp->id, $user->sub, $content, $mediaUrl, $mediaType]
        );

        $post = $this->db->queryOne(
            "SELECT p.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?",
            [$postId]
        );

        Response::success(['post' => $this->formatPost($post, $user->sub, null, [])], 'Post erstellt', 201);
    }

    /**
     * GET /api/v1/posts/{id}
     */
    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT p.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.id = ? AND p.webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); }

        $myLike = $this->db->queryOne(
            "SELECT reaction_type FROM likes WHERE post_id = ? AND user_id = ?",
            [$postId, $user->sub]
        );

        // Reaction Counts
        $counts = [];
        $rows = $this->db->query(
            "SELECT reaction_type, COUNT(*) as cnt FROM likes WHERE post_id = ? GROUP BY reaction_type",
            [$postId]
        );
        foreach ($rows as $r) { $counts[$r->reaction_type] = (int) $r->cnt; }

        $comments = $this->db->query(
            "SELECT c.id, c.user_id, c.parent_id, c.content, c.created_at,
                    u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM comments c JOIN users u ON u.id = c.user_id
             WHERE c.post_id = ? ORDER BY c.created_at ASC",
            [$postId]
        );

        $commentItems = array_map(fn($c) => [
            'id'         => $c->id,
            'parent_id'  => $c->parent_id,
            'content'    => $c->content,
            'is_mine'    => (int) $c->user_id === (int) $user->sub,
            'author'     => [
                'id' => $c->user_id, 'name' => $c->author_name,
                'avatar' => $c->author_avatar, 'role' => $c->author_role,
            ],
            'created_at' => $c->created_at,
        ], $comments);

        Response::success([
            'post'     => $this->formatPost($post, $user->sub, $myLike->reaction_type ?? null, $counts),
            'comments' => $commentItems,
        ]);
    }

    /**
     * PATCH /api/v1/posts/{id}
     */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $postId = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); }
        if ((int) $post->user_id !== (int) $user->sub) {
            Response::error('Du kannst nur eigene Posts bearbeiten.', 403);
        }

        $content = trim($input['content'] ?? '');
        if (empty($content)) { Response::error('Content darf nicht leer sein.', 422); }
        if (mb_strlen($content) > self::MAX_CONTENT_LENGTH) {
            Response::error('Post darf maximal ' . self::MAX_CONTENT_LENGTH . ' Zeichen lang sein.', 422);
        }

        $this->db->execute("UPDATE posts SET content = ? WHERE id = ?", [$content, $postId]);
        Response::success(null, 'Post aktualisiert.');
    }

    /**
     * DELETE /api/v1/posts/{id}
     */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); }

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        if ((int) $post->user_id !== (int) $user->sub && !$isAdmin) {
            Response::error('Keine Berechtigung.', 403);
        }

        $this->db->execute("DELETE FROM comments WHERE post_id = ?", [$postId]);
        $this->db->execute("DELETE FROM likes WHERE post_id = ?", [$postId]);
        $this->db->execute("DELETE FROM posts WHERE id = ?", [$postId]);

        Response::success(null, 'Post geloescht.');
    }

    /**
     * POST /api/v1/posts/{id}/pin
     */
    public function pin(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($userRecord->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins koennen Posts pinnen.', 403);
        }

        $postId = (int) ($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, is_pinned FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); }

        $newPinned = $post->is_pinned ? 0 : 1;
        $this->db->execute("UPDATE posts SET is_pinned = ? WHERE id = ?", [$newPinned, $postId]);

        Response::success([
            'is_pinned' => (bool) $newPinned,
        ], $newPinned ? 'Post angepinnt.' : 'Post losgeloedt.');
    }

    // ─── Helpers ────────────────────────────────────────────

    private function formatPost(object $post, int $currentUserId, ?string $myReaction, array $reactionCounts): array
    {
        return [
            'id'              => $post->id,
            'content'         => $post->content,
            'media_url'       => $post->media_url,
            'media_type'      => $post->media_type,
            'likes_count'     => (int) $post->likes_count,
            'comments_count'  => (int) $post->comments_count,
            'is_pinned'       => (bool) ($post->is_pinned ?? 0),
            'liked_by_me'     => $myReaction !== null,
            'my_reaction'     => $myReaction,
            'reaction_counts' => $reactionCounts,
            'is_mine'         => (int) $post->user_id === $currentUserId,
            'author'          => [
                'id'     => $post->user_id,
                'name'   => $post->author_name,
                'avatar' => $post->author_avatar ?? null,
                'role'   => $post->author_role,
            ],
            'created_at'      => $post->created_at,
        ];
    }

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

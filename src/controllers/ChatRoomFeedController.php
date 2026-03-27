<?php
/**
 * glulando.de — ChatRoomFeedController v1.0
 * Feed-Posts innerhalb von Gruppen-Chatraeumen
 * Nutzt die posts/comments/likes Tabellen mit chat_room_id Filter
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ChatRoomFeedController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /chat-rooms/{id}/feed?page=1&limit=20
     */
    public function feed(array $params = []): void
    {
        $user = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        if (!$this->isMember($user->sub, $roomId)) {
            Response::error('Kein Zugang.', 403); return;
        }

        $room = $this->db->queryOne("SELECT id, webapp_id FROM chat_rooms WHERE id = ? AND type = 'group'", [$roomId]);
        if (!$room) { Response::error('Gruppe nicht gefunden.', 404); return; }

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min((int) ($_GET['limit'] ?? 20), 50);
        $offset = ($page - 1) * $limit;

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts WHERE chat_room_id = ? AND webapp_id = ?",
            [$roomId, $room->webapp_id]
        );

        $posts = $this->db->query(
            "SELECT p.id, p.user_id, p.content, p.media_url, p.media_type, p.image_url,
                    p.likes_count, p.comments_count, p.is_pinned, p.created_at,
                    u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.chat_room_id = ? AND p.webapp_id = ?
             ORDER BY p.is_pinned DESC, p.created_at DESC LIMIT ? OFFSET ?",
            [$roomId, $room->webapp_id, $limit, $offset]
        );

        $postIds = array_column($posts, 'id');
        $myReactions = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query(
                "SELECT post_id, reaction_type FROM likes WHERE user_id = ? AND post_id IN ({$ph})",
                array_merge([$user->sub], $postIds)
            );
            foreach ($rows as $r) $myReactions[$r->post_id] = $r->reaction_type;
        }

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        $items = array_map(function ($p) use ($user, $myReactions, $isAdmin) {
            return [
                'id' => $p->id, 'content' => $p->content,
                'media_url' => $p->media_url, 'media_type' => $p->media_type,
                'image_url' => $p->image_url ?? null,
                'likes_count' => (int) $p->likes_count,
                'comments_count' => (int) $p->comments_count,
                'is_pinned' => (bool) $p->is_pinned,
                'liked_by_me' => isset($myReactions[$p->id]),
                'is_mine' => (int) $p->user_id === (int) $user->sub,
                'is_admin' => $isAdmin,
                'author' => [
                    'id' => $p->user_id,
                    'name' => $p->author_name,
                    'avatar' => $p->author_avatar ?? null,
                    'role' => $p->author_role
                ],
                'created_at' => $p->created_at,
            ];
        }, $posts);

        Response::success([
            'posts' => $items,
            'is_admin' => $isAdmin,
            'pagination' => [
                'page' => $page, 'limit' => $limit,
                'total' => (int) $total->cnt,
                'total_pages' => max(1, ceil((int) $total->cnt / $limit)),
            ],
        ]);
    }

    /**
     * POST /chat-rooms/{id}/feed
     */
    public function createPost(array $params = []): void
    {
        $user = $this->auth();
        $roomId = (int) ($params['id'] ?? 0);
        if (!$this->isMember($user->sub, $roomId)) {
            Response::error('Kein Zugang.', 403); return;
        }

        $room = $this->db->queryOne("SELECT id, webapp_id FROM chat_rooms WHERE id = ? AND type = 'group'", [$roomId]);
        if (!$room) { Response::error('Gruppe nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $content = trim($input['content'] ?? '');
        $mediaUrl = $input['media_url'] ?? null;
        $mediaType = $input['media_type'] ?? 'none';

        if (empty($content) && empty($mediaUrl)) {
            Response::error('Beitrag braucht Text oder Bild.', 422); return;
        }
        if (mb_strlen($content) > 5000) {
            Response::error('Max 5000 Zeichen.', 422); return;
        }
        if (!in_array($mediaType, ['image', 'video', 'none'])) $mediaType = 'none';

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, chat_room_id, content, media_url, media_type, likes_count, comments_count, is_pinned, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, NOW())",
            [$room->webapp_id, $user->sub, $roomId, $content ?: null, $mediaUrl, $mediaType]
        );

        // Update last_message_at for room sorting
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$roomId]);

        $post = $this->db->queryOne(
            "SELECT p.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?",
            [$postId]
        );

        Response::success([
            'post' => [
                'id' => $post->id, 'content' => $post->content,
                'media_url' => $post->media_url, 'media_type' => $post->media_type,
                'likes_count' => 0, 'comments_count' => 0, 'is_pinned' => false,
                'liked_by_me' => false, 'is_mine' => true,
                'author' => ['id' => $post->user_id, 'name' => $post->author_name, 'avatar' => $post->author_avatar, 'role' => $post->author_role],
                'created_at' => $post->created_at,
            ]
        ], 'Gepostet!', 201);
    }

    private function isMember(int $userId, int $roomId): bool
    {
        $m = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE user_id = ? AND chat_room_id = ? AND is_active = 1",
            [$userId, $roomId]
        );
        return (bool) $m;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

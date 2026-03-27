<?php
/**
 * glulando.de — Comment Controller v1.6
 * v1.6: Skip AI auto-reply for chat room posts (groups)
 * v1.5: + media_url / media_type Support (Bild, Video, Dokument in Kommentaren)
 * v1.4: Duplikat-Schutz (gleicher User, Post, Content innerhalb 5 Sek)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SpaceAiConfigService;

class CommentController
{
    private Database $db;
    private const MAX_COMMENT_LENGTH = 2000;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/posts/{id}/comments */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $postId = (int) ($params['id'] ?? 0);

        $post = $this->db->queryOne("SELECT id, webapp_id, user_id, space_id, chat_room_id FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); }

        $content = trim($input['content'] ?? '');
        $mediaUrl = $input['media_url'] ?? null;
        $mediaType = $input['media_type'] ?? 'none';
        if (!in_array($mediaType, ['image', 'video', 'document', 'none'])) $mediaType = 'none';
        if ($mediaType !== 'none' && empty($mediaUrl)) $mediaType = 'none';

        if (empty($content) && empty($mediaUrl)) { Response::error('Kommentar darf nicht leer sein.', 422); }
        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); }

        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;
        if ($parentId) {
            $parentExists = $this->db->queryOne("SELECT id FROM comments WHERE id = ? AND post_id = ?", [$parentId, $postId]);
            if (!$parentExists) { Response::error('Eltern-Kommentar nicht gefunden.', 404); }
        }

        // v1.4: Duplikat-Check
        if (!empty($content)) {
            $dup = $this->db->queryOne(
                "SELECT id FROM comments WHERE post_id = ? AND user_id = ? AND content = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 SECOND) LIMIT 1",
                [$postId, $user->sub, $content]
            );
            if ($dup) {
                $comment = $this->db->queryOne(
                    "SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
                     FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$dup->id]
                );
                Response::success([
                    'comment' => $this->formatComment($comment, $user->sub),
                    'ai_queued' => false, 'duplicate' => true,
                ], 'Kommentar bereits vorhanden', 200);
                return;
            }
        }

        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, media_url, media_type, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$postId, $user->sub, $parentId, $content ?: '', $mediaUrl, $mediaType]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$postId]);

        // v1.6: Skip AI for chat room posts
        $aiQueued = false;
        if (!$post->chat_room_id) {
            $aiQueued = $this->queueAutoReply($webapp->id, $postId, $commentId, (int)$user->sub, $content, $post->space_id);
        }

        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$commentId]
        );

        Response::success([
            'comment' => $this->formatComment($comment, $user->sub),
            'ai_queued' => $aiQueued,
        ], 'Kommentar erstellt', 201);
    }

    /** PATCH /api/v1/comments/{id} */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();
        $commentId = (int) ($params['id'] ?? 0);
        $comment = $this->db->queryOne("SELECT id, user_id FROM comments WHERE id = ?", [$commentId]);
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); }
        if ((int) $comment->user_id !== (int) $user->sub) { Response::error('Nur eigene Kommentare.', 403); }
        $content = trim($input['content'] ?? '');
        if (empty($content)) { Response::error('Kommentar darf nicht leer sein.', 422); }
        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); }
        $this->db->execute("UPDATE comments SET content = ? WHERE id = ?", [$content, $commentId]);
        Response::success(null, 'Kommentar aktualisiert.');
    }

    /** DELETE /api/v1/comments/{id} */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $commentId = (int) ($params['id'] ?? 0);
        $comment = $this->db->queryOne("SELECT id, user_id, post_id FROM comments WHERE id = ?", [$commentId]);
        if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); }
        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);
        if ((int) $comment->user_id !== (int) $user->sub && !$isAdmin) { Response::error('Keine Berechtigung.', 403); }
        $childCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comments WHERE parent_id = ?", [$commentId]);
        $this->db->execute("DELETE FROM comments WHERE parent_id = ?", [$commentId]);
        $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]);
        $totalDeleted = 1 + (int) ($childCount->cnt ?? 0);
        $this->db->execute("UPDATE posts SET comments_count = GREATEST(comments_count - ?, 0) WHERE id = ?", [$totalDeleted, $comment->post_id]);
        Response::success(null, 'Kommentar geloescht.');
    }

    private function formatComment(object $c, int $currentUserId): array
    {
        return [
            'id' => $c->id, 'parent_id' => $c->parent_id,
            'content' => $c->content,
            'media_url' => $c->media_url ?? null,
            'media_type' => $c->media_type ?? 'none',
            'is_mine' => (int) $c->user_id === $currentUserId,
            'author' => [
                'id' => $c->user_id, 'name' => $c->author_name,
                'avatar' => $c->author_avatar ?? null, 'role' => $c->author_role
            ],
            'created_at' => $c->created_at,
        ];
    }

    private function queueAutoReply(int $webappId, int $postId, int $commentId, int $userId, string $content, ?int $spaceId): bool
    {
        try {
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;
            $mode = 'off'; $delayMin = 2; $maxPerDay = 10;
            if ($spaceId) {
                $spaceCfg = SpaceAiConfigService::getConfig($webappId, $postId);
                if (!$spaceCfg->enabled) return false;
                $mode = $spaceCfg->auto_reply_mode ?? 'off';
                $delayMin = $spaceCfg->auto_reply_delay_minutes ?? 2;
                $maxPerDay = $spaceCfg->max_comments_per_day ?? 10;
            } else {
                $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
                if (!$cfg || !$cfg->enabled) return false;
                $mode = $cfg->auto_reply_mode ?? 'off';
                $maxPerDay = (int)($cfg->max_comments_per_day ?? 10);
            }
            if ($mode === 'off') return false;
            $reason = null;
            if ($mode === 'tagged') {
                if (preg_match('/@(coach|ki|agent|bot)\b/i', $content)) $reason = 'tagged';
            } elseif ($mode === 'questions') {
                if (str_contains($content, '?') || preg_match('/@(coach|ki|agent|bot)\b/i', $content)) $reason = 'question';
            } elseif ($mode === 'all') {
                $reason = 'all';
            }
            if (!$reason) return false;
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')",
                [$webappId]
            );
            if (($todayCount->cnt ?? 0) >= $maxPerDay) return false;
            if ($delayMin < 1) $delayMin = 2;
            $queueDup = $this->db->queryOne(
                "SELECT id FROM comment_auto_reply_queue WHERE comment_id = ? AND status = 'pending'",
                [$commentId]
            );
            if ($queueDup) return true;
            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, ?, ?, ?, ?, 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $commentId, $postId, $userId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("CommentController queueAutoReply: " . $e->getMessage());
            return false;
        }
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

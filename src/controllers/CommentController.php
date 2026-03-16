<?php
/**
 * glulando.de — Comment Controller v1.1
 * v1.1: + Auto-Reply Queue nach Kommentar-Erstellung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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

        $post = $this->db->queryOne("SELECT id, webapp_id, user_id FROM posts WHERE id = ? AND webapp_id = ?", [$postId, $webapp->id]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); }

        $content = trim($input['content'] ?? '');
        if (empty($content)) { Response::error('Kommentar darf nicht leer sein.', 422); }
        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); }

        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;
        if ($parentId) {
            $parentExists = $this->db->queryOne("SELECT id FROM comments WHERE id = ? AND post_id = ?", [$parentId, $postId]);
            if (!$parentExists) { Response::error('Eltern-Kommentar nicht gefunden.', 404); }
        }

        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$postId, $user->sub, $parentId, $content]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$postId]);

        // ── Auto-Reply Queue prüfen ──
        $this->checkAutoReplyQueue($webapp->id, $postId, $commentId, (int)$user->sub, $content);

        $comment = $this->db->queryOne(
            "SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role
             FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$commentId]
        );

        Response::success([
            'comment' => [
                'id' => $comment->id, 'parent_id' => $comment->parent_id,
                'content' => $comment->content, 'is_mine' => true,
                'author' => ['id' => $comment->user_id, 'name' => $comment->author_name,
                    'avatar' => $comment->author_avatar, 'role' => $comment->author_role],
                'created_at' => $comment->created_at,
            ],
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
        Response::success(null, 'Kommentar gelöscht.');
    }

    // ─── Auto-Reply Queue ──────────────────────────────────
    private function checkAutoReplyQueue(int $webappId, int $postId, int $commentId, int $userId, string $content): void
    {
        try {
            $cfg = $this->db->queryOne("SELECT auto_reply_mode, enabled, auto_reply_cooldown_minutes, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$webappId]);
            if (!$cfg || !$cfg->enabled || $cfg->auto_reply_mode === 'off') return;

            // Nicht auf eigene (Admin-)Kommentare antworten → Endlos-Schleife vermeiden
            $adminUser = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$webappId]);
            if ($adminUser && (int)$adminUser->id === $userId) return;

            // Trigger prüfen
            $mode = $cfg->auto_reply_mode;
            $reason = null;

            if ($mode === 'tagged') {
                if (preg_match('/@(coach|ki|agent|bot)\b/i', $content)) $reason = 'tagged';
            } elseif ($mode === 'questions') {
                if (str_contains($content, '?') || preg_match('/@(coach|ki|agent|bot)\b/i', $content)) $reason = 'question';
            } elseif ($mode === 'all') {
                $reason = 'all';
            }
            if (!$reason) return;

            // Cooldown: letzter Auto-Reply für diesen User
            $cooldown = (int)($cfg->auto_reply_cooldown_minutes ?? 60);
            $lastReply = $this->db->queryOne(
                "SELECT created_at FROM comment_auto_reply_queue WHERE webapp_id = ? AND user_id = ? AND status IN ('done','pending','processing') ORDER BY created_at DESC LIMIT 1",
                [$webappId, $userId]
            );
            if ($lastReply && strtotime($lastReply->created_at) > time() - ($cooldown * 60)) return;

            // Tageslimit prüfen
            $todayCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')",
                [$webappId]
            );
            if ((int)($todayCount->cnt ?? 0) >= (int)$cfg->max_comments_per_day) return;

            // In Queue einfügen (Cron verarbeitet)
            $this->db->insert(
                "INSERT IGNORE INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, status, created_at) VALUES (?, ?, ?, ?, ?, 'pending', NOW())",
                [$webappId, $commentId, $postId, $userId, $reason]
            );
        } catch (\Throwable $e) {
            error_log("AutoReply queue error: " . $e->getMessage());
        }
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
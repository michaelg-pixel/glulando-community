<?php
/**
 * glulando.de — Comment Controller v2.4
 * v2.4 (2026-05-10): queueAutoReply uebergibt Admin-Namen der Webapp an
 *      ReplyTriggerHelper. @<AdminName> in einem Kommentar triggert jetzt
 *      auch im 'smart'/'questions'-Mode eine KI-Antwort.
 *      Neue private Methode getAdminNames().
 * v2.3 (2026-05-10): create() sucht Post ohne webapp_id-Constraint, nutzt
 *      post->webapp_id direkt fuer alle Folge-Operationen.
 *      → Loest Cross-Tenant-Kommentar-Bug (Admin in fremder Community).
 *      Zugangs-Check: user->tenant_id ODER user_community_memberships ODER superadmin.
 * v2.2: getWebApp() nutzt active_webapp_id (Cross-Tenant-Ansatz, abgeloest durch v2.3)
 * v2.1: Trigger-Logik in ReplyTriggerHelper
 * v2.0: @fake_member-Mention skippt AutoReply-Queue
 * v1.9: Gamification-Hook onCommentCreated
 * v1.8: Bump last_activity_at
 * v1.7: CommentNotificationService
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SpaceAiConfigService;
use Glulando\Services\CommentNotificationService;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\ReplyTriggerHelper;

class CommentController
{
    private Database $db;
    private const MAX_COMMENT_LENGTH = 2000;

    public function __construct() { $this->db = Database::getInstance(); }

    public function create(array $params): void
    {
        $user    = $this->getAuthUser();
        $input   = $this->getJsonInput();
        $postId  = (int) ($params['id'] ?? 0);

        // v2.3: Post ohne webapp_id-Constraint suchen → Cross-Tenant-sicher
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, user_id, space_id, chat_room_id FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }

        // Zugangs-Check: eigener Tenant ODER Membership ODER superadmin
        if (!$this->canAccessWebapp((int)$user->sub, (int)$post->webapp_id)) {
            Response::error('Kein Zugang zu dieser Community.', 403); return;
        }

        $webappId = (int)$post->webapp_id;

        $content   = trim($input['content'] ?? '');
        $mediaUrl  = $input['media_url'] ?? null;
        $mediaType = $input['media_type'] ?? 'none';
        if (!in_array($mediaType, ['image', 'video', 'document', 'none'])) $mediaType = 'none';
        if ($mediaType !== 'none' && empty($mediaUrl)) $mediaType = 'none';

        if (empty($content) && empty($mediaUrl)) { Response::error('Kommentar darf nicht leer sein.', 422); return; }
        if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); return; }

        $parentId = !empty($input['parent_id']) ? (int) $input['parent_id'] : null;
        if ($parentId) {
            $parentExists = $this->db->queryOne("SELECT id FROM comments WHERE id = ? AND post_id = ?", [$parentId, $postId]);
            if (!$parentExists) { Response::error('Eltern-Kommentar nicht gefunden.', 404); return; }
        }

        if (!empty($content)) {
            $dup = $this->db->queryOne(
                "SELECT id FROM comments WHERE post_id = ? AND user_id = ? AND content = ? AND created_at > DATE_SUB(NOW(), INTERVAL 5 SECOND) LIMIT 1",
                [$postId, $user->sub, $content]
            );
            if ($dup) {
                $comment = $this->db->queryOne("SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$dup->id]);
                Response::success(['comment' => $this->formatComment($comment, $user->sub), 'ai_queued' => false, 'duplicate' => true], 'Kommentar bereits vorhanden', 200);
                return;
            }
        }

        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, media_url, media_type, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$postId, $user->sub, $parentId, $content ?: '', $mediaUrl, $mediaType]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]);

        try {
            $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);
            (new CommentNotificationService())->notify($postId, $commentId, $userName->name ?? 'Jemand', (int)$user->sub);
        } catch (\Throwable $e) { error_log("CommentCtrl notify: " . $e->getMessage()); }

        try { MemberActivityHooks::onCommentCreated((int)$user->sub, $webappId, $commentId); } catch (\Throwable $e) {}

        $aiQueued = false;
        if (!$post->chat_room_id) {
            $aiQueued = $this->queueAutoReply($webappId, $postId, $commentId, (int)$user->sub, $content, $post->space_id);
        }

        $comment = $this->db->queryOne("SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$commentId]);
        Response::success(['comment' => $this->formatComment($comment, $user->sub), 'ai_queued' => $aiQueued], 'Kommentar erstellt', 201);
    }

    /**
     * v2.3: Zugangs-Check ohne webapp_id-Constraint in der Post-Query.
     * Gibt true wenn: eigener Tenant, Membership, oder SuperAdmin.
     */
    private function canAccessWebapp(int $userId, int $webappId): bool
    {
        $u = $this->db->queryOne("SELECT role, tenant_id FROM users WHERE id = ?", [$userId]);
        if (!$u) return false;
        if ($u->role === 'superadmin') return true;

        // Eigener Tenant
        $wa = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if ($wa && (int)$wa->tenant_id === (int)$u->tenant_id) return true;

        // Community-Membership
        $mem = $this->db->queryOne(
            "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return $mem !== null;
    }

    public function update(array $params): void
    { $user = $this->getAuthUser(); $input = $this->getJsonInput(); $commentId = (int) ($params['id'] ?? 0); $comment = $this->db->queryOne("SELECT id, user_id FROM comments WHERE id = ?", [$commentId]); if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); } if ((int) $comment->user_id !== (int) $user->sub) { Response::error('Nur eigene Kommentare.', 403); } $content = trim($input['content'] ?? ''); if (empty($content)) { Response::error('Kommentar darf nicht leer sein.', 422); } if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); } $this->db->execute("UPDATE comments SET content = ? WHERE id = ?", [$content, $commentId]); Response::success(null, 'Kommentar aktualisiert.'); }

    public function delete(array $params): void
    { $user = $this->getAuthUser(); $commentId = (int) ($params['id'] ?? 0); $comment = $this->db->queryOne("SELECT id, user_id, post_id FROM comments WHERE id = ?", [$commentId]); if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); } $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']); if ((int) $comment->user_id !== (int) $user->sub && !$isAdmin) { Response::error('Keine Berechtigung.', 403); } $childCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comments WHERE parent_id = ?", [$commentId]); $this->db->execute("DELETE FROM comments WHERE parent_id = ?", [$commentId]); $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]); $totalDeleted = 1 + (int) ($childCount->cnt ?? 0); $this->db->execute("UPDATE posts SET comments_count = GREATEST(comments_count - ?, 0) WHERE id = ?", [$totalDeleted, $comment->post_id]); Response::success(null, 'Kommentar geloescht.'); }

    private function formatComment(object $c, int $currentUserId): array
    { return ['id' => $c->id, 'parent_id' => $c->parent_id, 'content' => $c->content, 'media_url' => $c->media_url ?? null, 'media_type' => $c->media_type ?? 'none', 'is_mine' => (int) $c->user_id === $currentUserId, 'author' => ['id' => $c->user_id, 'name' => $c->author_name, 'avatar' => $c->author_avatar ?? null, 'role' => $c->author_role], 'created_at' => $c->created_at]; }

    private function mentionsFakeMember(int $webappId, string $content): bool
    {
        if (!str_contains($content, '@')) return false;
        preg_match_all('/@(\w+(?:\s*\w+)?)/ui', $content, $matches);
        if (empty($matches[1])) return false;
        $members = $this->db->query("SELECT display_name FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$webappId]);
        if (empty($members)) return false;
        $names = []; $firsts = []; $joined = [];
        foreach ($members as $m) {
            $full = mb_strtolower($m->display_name);
            $names[$full] = 1;
            $firsts[mb_strtolower(explode(' ', $m->display_name)[0])] = 1;
            $joined[str_replace(' ', '', $full)] = 1;
        }
        foreach ($matches[1] as $mention) {
            $key = mb_strtolower(trim($mention));
            if (isset($names[$key]) || isset($firsts[$key]) || isset($joined[str_replace(' ', '', $key)])) return true;
        }
        return false;
    }

    /**
     * v2.4: Liefert Admin/SuperAdmin-Namen (full + first_name) der Webapp.
     * Ergebnis fliesst in ReplyTriggerHelper -> @<AdminName> triggert KI-Reply
     * auch im 'smart'/'questions'-Mode.
     */
    private function getAdminNames(int $webappId): array
    {
        try {
            $rows = $this->db->query(
                "SELECT u.name, u.first_name FROM users u
                 JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role IN ('admin','superadmin')",
                [$webappId]
            );
            $names = [];
            foreach ($rows as $r) {
                if (!empty($r->name)) $names[] = $r->name;
                if (!empty($r->first_name)) $names[] = $r->first_name;
            }
            return array_values(array_unique($names));
        } catch (\Throwable $e) {
            error_log("CommentController getAdminNames: " . $e->getMessage());
            return [];
        }
    }

    private function queueAutoReply(int $webappId, int $postId, int $commentId, int $userId, string $content, ?int $spaceId): bool
    {
        try {
            $author = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
            if (in_array($author->role ?? '', ['admin', 'superadmin'])) return false;
            if ($this->mentionsFakeMember($webappId, $content)) return false;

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

            // v2.4: Admin-Namen mitgeben -> @<AdminName> triggert auch im smart-Mode
            $adminNames = $this->getAdminNames($webappId);
            $reason = ReplyTriggerHelper::getReason($mode, $content, $adminNames);
            if (!$reason) return false;

            $todayCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$webappId]);
            if (($todayCount->cnt ?? 0) >= $maxPerDay) return false;
            if ($delayMin < 1) $delayMin = 2;

            $queueDup = $this->db->queryOne("SELECT id FROM comment_auto_reply_queue WHERE comment_id = ? AND status = 'pending'", [$commentId]);
            if ($queueDup) return true;

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at)
                 VALUES (?, ?, ?, ?, ?, 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                [$webappId, $commentId, $postId, $userId, $reason, $delayMin]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("CommentController queueAutoReply: " . $e->getMessage());
            return false;
        }
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

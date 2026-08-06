<?php
/**
 * glulando.de — Comment Controller v3.0
 * v3.0 (2026-08-06): + Sichtbarkeits-Guard (posts.visible_user_id). create()
 *      nimmt eine Post-ID aus der URL — ohne Pruefung koennte ein Member
 *      durch Durchprobieren von IDs unter einem fremden, userbezogenen
 *      Workshop-Funnel-Post kommentieren. Der Teilnehmer saehe dann einen
 *      fremden Kommentar an einem Post, den nur er sehen darf; zusaetzlich
 *      wuerde der KI-Auto-Reply-Worker auf einen Funnel-Post angesetzt.
 *      Antwort bewusst 404 (nicht 403), damit die Existenz des Posts nicht
 *      bestaetigt wird. Der Guard steht VOR canAccessWebapp(), weil er die
 *      engere Bedingung ist.
 * v2.9 (2026-07-29): + RAETSEL-SPERRE. Solange an einem Post ein Raetsel
 *      laeuft (metadata.riddle, expires_at in der Zukunft), sind Kommentare
 *      komplett gesperrt — fuer Member UND Admins. Ohne die Sperre koennte
 *      jemand die Loesung in die Kommentare schreiben und das Raetsel fuer
 *      alle entwerten. Nach Ablauf oeffnen die Kommentare automatisch,
 *      damit der Coach die Loesung posten kann. Logik in
 *      Services\RiddleCommentGuard (auch von den KI-Pfaden nutzbar).
 * v2.8 (2026-06-12): + MemberActivityHooks::checkPostTraction nach Kommentar
 *      → Post-Autor kann Traction-Bonus erhalten wenn genug echte Member
 *      reagieren/kommentieren. Idempotent + schwellenbasiert im Hook.
 * v2.7 (2026-05-30): Antwortzeit verkuerzt. process_after nutzt jetzt SEKUNDEN
 *      statt MINUTEN. Direkte @Experten-Mention (expert_mention) -> 30s Delay
 *      (Member wartet aktiv). Normaler Auto-Reply -> konfigurierter delayMin
 *      (mind. 60s) in Sekunden. Vorher fix 2 Min fuer alle -> zu langsam.
 * v2.6 (2026-05-11): FIX @-Mention Regex war zu greedy - matched bis zu 2 Woerter
 *      ("@JörgLehmann was" statt nur "JörgLehmann"), wodurch der Lookup fehlschlug
 *      und target_fake_member_id NULL blieb -> Coach antwortete statt Experte.
 *      Neue Regex: nur erstes Wort nach @ (Twitter/Slack-Pattern).
 * v2.5 (2026-05-10): @<FakeExperte> erzeugt jetzt Queue-Eintrag mit
 *      target_fake_member_id -> Worker laesst genau diesen Experten antworten
 *      (statt Skip). findMentionedFakeMember() ersetzt boolschen Check.
 * v2.4: queueAutoReply uebergibt Admin-Namen an ReplyTriggerHelper
 * v2.3: Cross-Tenant-Kommentar-Fix (post->webapp_id Single-Source)
 * v2.2: getWebApp() nutzt active_webapp_id
 * v2.1: Trigger-Logik in ReplyTriggerHelper
 * v2.0: @fake_member-Mention skippt AutoReply-Queue
 * v1.9: Gamification-Hook onCommentCreated
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SpaceAiConfigService;
use Glulando\Services\CommentNotificationService;
use Glulando\Services\MemberActivityHooks;
use Glulando\Services\ReplyTriggerHelper;
use Glulando\Services\RiddleCommentGuard;
use Glulando\Services\PostVisibility;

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

        // v3.0: visible_user_id mitladen (siehe Kopf).
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, user_id, space_id, chat_room_id, visible_user_id FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }

        // v3.0: userbezogener Post -> nur der Adressat darf kommentieren.
        if (!PostVisibility::canSee($post, (int)$user->sub)) {
            Response::error('Post nicht gefunden.', 404); return;
        }

        if (!$this->canAccessWebapp((int)$user->sub, (int)$post->webapp_id)) {
            Response::error('Kein Zugang zu dieser Community.', 403); return;
        }

        // v2.9: Raetsel laeuft -> Kommentare gesperrt (auch fuer Admins)
        if (RiddleCommentGuard::isLocked($postId)) {
            Response::error(RiddleCommentGuard::message($postId), 423); return;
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

        // v2.8: Traction-Bonus fuer den Post-Autor pruefen (schwellenbasiert, idempotent)
        try { MemberActivityHooks::checkPostTraction($postId); } catch (\Throwable $e) {}

        $aiQueued = false;
        if (!$post->chat_room_id) {
            $aiQueued = $this->queueAutoReply($webappId, $postId, $commentId, (int)$user->sub, $content, $post->space_id);
        }

        $comment = $this->db->queryOne("SELECT c.*, u.name as author_name, u.avatar_url as author_avatar, u.role as author_role FROM comments c JOIN users u ON u.id = c.user_id WHERE c.id = ?", [$commentId]);
        Response::success(['comment' => $this->formatComment($comment, $user->sub), 'ai_queued' => $aiQueued], 'Kommentar erstellt', 201);
    }

    private function canAccessWebapp(int $userId, int $webappId): bool
    {
        $u = $this->db->queryOne("SELECT role, tenant_id FROM users WHERE id = ?", [$userId]);
        if (!$u) return false;
        if ($u->role === 'superadmin') return true;
        $wa = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if ($wa && (int)$wa->tenant_id === (int)$u->tenant_id) return true;
        $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        return $mem !== null;
    }

    public function update(array $params): void
    { $user = $this->getAuthUser(); $input = $this->getJsonInput(); $commentId = (int) ($params['id'] ?? 0); $comment = $this->db->queryOne("SELECT id, user_id FROM comments WHERE id = ?", [$commentId]); if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); } if ((int) $comment->user_id !== (int) $user->sub) { Response::error('Nur eigene Kommentare.', 403); } $content = trim($input['content'] ?? ''); if (empty($content)) { Response::error('Kommentar darf nicht leer sein.', 422); } if (mb_strlen($content) > self::MAX_COMMENT_LENGTH) { Response::error('Max ' . self::MAX_COMMENT_LENGTH . ' Zeichen.', 422); } $this->db->execute("UPDATE comments SET content = ? WHERE id = ?", [$content, $commentId]); Response::success(null, 'Kommentar aktualisiert.'); }

    public function delete(array $params): void
    { $user = $this->getAuthUser(); $commentId = (int) ($params['id'] ?? 0); $comment = $this->db->queryOne("SELECT id, user_id, post_id FROM comments WHERE id = ?", [$commentId]); if (!$comment) { Response::error('Kommentar nicht gefunden.', 404); } $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]); $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']); if ((int) $comment->user_id !== (int) $user->sub && !$isAdmin) { Response::error('Keine Berechtigung.', 403); } $childCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comments WHERE parent_id = ?", [$commentId]); $this->db->execute("DELETE FROM comments WHERE parent_id = ?", [$commentId]); $this->db->execute("DELETE FROM comments WHERE id = ?", [$commentId]); $totalDeleted = 1 + (int) ($childCount->cnt ?? 0); $this->db->execute("UPDATE posts SET comments_count = GREATEST(comments_count - ?, 0) WHERE id = ?", [$totalDeleted, $comment->post_id]); Response::success(null, 'Kommentar geloescht.'); }

    private function formatComment(object $c, int $currentUserId): array
    { return ['id' => $c->id, 'parent_id' => $c->parent_id, 'content' => $c->content, 'media_url' => $c->media_url ?? null, 'media_type' => $c->media_type ?? 'none', 'is_mine' => (int) $c->user_id === $currentUserId, 'author' => ['id' => $c->user_id, 'name' => $c->author_name, 'avatar' => $c->author_avatar ?? null, 'role' => $c->author_role], 'created_at' => $c->created_at]; }

    /**
     * v2.6: Sucht im Content nach @<FakeExperte> und gibt die ID zurueck.
     * Regex matched NUR das erste Wort nach @ (Twitter/Slack-Pattern). Vorher
     * war die Regex zu greedy und fing 2 Woerter ein ("JörgLehmann was"),
     * wodurch der Lookup fehlschlug und target_fake_member_id NULL blieb.
     * \p{L} matched Unicode-Letter (ö, ü, ä...).
     */
    private function findMentionedFakeMember(int $webappId, string $content): ?int
    {
        if (!str_contains($content, '@')) return null;
        if (!preg_match_all('/@([\p{L}\p{N}_]+)/u', $content, $matches)) return null;
        if (empty($matches[1])) return null;

        $members = $this->db->query(
            "SELECT id, display_name FROM fake_community_members WHERE webapp_id = ? AND is_active = 1",
            [$webappId]
        );
        if (empty($members)) return null;

        $lookup = []; // key (lowercase) -> id
        foreach ($members as $m) {
            $full   = mb_strtolower($m->display_name);
            $first  = mb_strtolower(explode(' ', $m->display_name)[0] ?? '');
            $joined = str_replace(' ', '', $full);
            $lookup[$full]   = (int)$m->id;
            if ($first !== '') $lookup[$first] = (int)$m->id;
            $lookup[$joined] = (int)$m->id;
        }

        foreach ($matches[1] as $mention) {
            $key = mb_strtolower(trim($mention));
            if ($key !== '' && isset($lookup[$key])) return $lookup[$key];
        }
        return null;
    }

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

            // v2.5: Fake-Mention -> targeted Reply von genau diesem Experten
            $targetFmId = $this->findMentionedFakeMember($webappId, $content);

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

            $reason = null;
            if ($targetFmId !== null) {
                // Direkte @Experten-Mention -> immer triggern, unabhaengig vom Mode
                $reason = 'expert_mention';
            } else {
                $adminNames = $this->getAdminNames($webappId);
                $reason = ReplyTriggerHelper::getReason($mode, $content, $adminNames);
            }
            if (!$reason) return false;

            $todayCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$webappId]);
            if (($todayCount->cnt ?? 0) >= $maxPerDay) return false;

            // v2.7: Delay in Sekunden. Direkte @Experten-Mention -> schnell (30s),
            // da Member aktiv auf Antwort wartet. Sonst konfigurierter Wert (min. 60s).
            if ($reason === 'expert_mention') {
                $delaySec = 30;
            } else {
                $delaySec = (int)$delayMin * 60;
                if ($delaySec < 60) $delaySec = 60;
            }

            $queueDup = $this->db->queryOne("SELECT id FROM comment_auto_reply_queue WHERE comment_id = ? AND status = 'pending'", [$commentId]);
            if ($queueDup) return true;

            $this->db->insert(
                "INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, target_fake_member_id, trigger_reason, source_type, status, process_after, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? SECOND), NOW())",
                [$webappId, $commentId, $postId, $userId, $targetFmId, $reason, $delaySec]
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

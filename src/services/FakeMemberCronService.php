<?php
/**
 * glulando.de — FakeMemberCronService v5.6
 * v5.6 (2026-05-22): KI antwortet NIE auf KI (Coach ODER Experte), in ALLEN
 *      Communities. 3 Lecks geschlossen:
 *      - findCommentablePost: nur noch ECHTE Member-Posts kommentierbar
 *        (fake_member_id IS NULL AND is_ai_generated = 0) statt nur eigene KI aus.
 *      - replyToExistingComment: Reply nur auf ECHTE Member-Kommentare
 *        (c.fake_member_id IS NULL AND c.is_ai_reply = 0).
 *      - insertComment: maybeQueueCoachReply-Call entfernt (queuede Coach-Antwort
 *        auf KI-Kommentare). Methode bleibt (dead, aber harmlos).
 * v5.5 (2026-05-09): KI-Experten erstellen KEINE eigenen Posts mehr.
 *      Experten (persona_type='expert' ODER specialty IS NOT NULL) reagieren
 *      ausschliesslich reaktiv: Comments, Replies, Reactions, Mentions,
 *      ExpertReplies. Posts kommen nur noch vom KI-Coach (Admin-User) ueber
 *      CommunityAutoPostController + ProactiveSalesPostService.
 *      Geaendert: pickAction(), seedNewMember(), createPost() (defensive),
 *      createIntroPost() (defensive). Keine API-Aenderung.
 * v5.4 (LITE Phase 3.2): + Affiliate-Empfehlungen via promoHint($c, $wid)
 * v5.3: Expert-Replies + Mentions laufen AUCH bei fake_members_enabled=0
 * v5.2: coaching_army_mode — specialty agents skip random activity
 * v5.1: getAdminId() Fallback auf tenant.owner_user_id fuer neue Communities
 * v5.0: Country-aware via LangPatch
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberCronService
{
    private Database $db;
    private const INTRO_KEYWORDS = ['vorstell', 'willkommen', 'begr', 'kennenlernen', 'intro', 'neu hier', 'stell dich', 'wer bist', 'about you', 'hello', 'introduce', 'new here'];
    private const MAX_REPLIES_PER_THREAD = 2;
    private const MAX_COMMENT_CHARS = 200;
    private const DAILY_LIMITS = ['high' => ['posts' => 2, 'comments' => 3, 'total' => 6], 'medium' => ['posts' => 1, 'comments' => 2, 'total' => 4], 'low' => ['posts' => 1, 'comments' => 1, 'total' => 2]];
    private const COOLDOWNS = ['high' => 2700, 'medium' => 3600, 'low' => 5400];

    public function __construct() { $this->db = Database::getInstance(); }
    private function maxCommentsForPost(int $postId): int { return ($postId % 5) + 2; }
    private function getLocalHour(): int { try { return (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H'); } catch (\Throwable $e) { return (int)date('H'); } }

    /** v5.5: Zentraler Helper — Experten posten nicht, sie reagieren nur. */
    private static function isExpert(object $m): bool
    {
        return (($m->persona_type ?? '') === 'expert') || !empty($m->specialty);
    }

    /** v5.1: Haupt-Community fuer AI-Calls (hat API-Keys) */
    private function mainWid(): int
    { $w = $this->db->queryOne("SELECT id FROM webapps WHERE status = 'active' ORDER BY id ASC LIMIT 1"); return $w ? (int)$w->id : 1; }

    private function canAct(object $m, int $wid): bool
    { $dayHash = crc32($m->id . '-' . date('Y-z')); if (($dayHash % 100) < 20) return false; $cooldown = self::COOLDOWNS[$m->activity_level] ?? 3600; if ($m->last_activity_at && (time() - strtotime($m->last_activity_at)) < $cooldown) return false; $limits = self::DAILY_LIMITS[$m->activity_level] ?? self::DAILY_LIMITS['medium']; $today = $this->db->queryOne("SELECT COUNT(*) as total FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ? AND DATE(created_at) = CURDATE()", [$m->id, $wid]); if ((int)($today->total ?? 0) >= $limits['total']) return false; return true; }

    private function canDoAction(object $m, int $wid, string $action): bool
    { $limits = self::DAILY_LIMITS[$m->activity_level] ?? self::DAILY_LIMITS['medium']; if ($action === 'reaction') return true; $today = $this->db->queryOne("SELECT SUM(activity_type = 'post') as posts, SUM(activity_type = 'comment') as comments FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ? AND DATE(created_at) = CURDATE()", [$m->id, $wid]); if ($action === 'post' && (int)($today->posts ?? 0) >= $limits['posts']) return false; if ($action === 'comment' && (int)($today->comments ?? 0) >= $limits['comments']) return false; return true; }

    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0, 'mentions' => 0, 'expert_replies' => 0, 'army' => 0];

        // v5.3: Expert-Replies + Mentions laufen AUCH bei fake_members_enabled=0
        $expertOnlyWids = $this->db->query(
            "SELECT DISTINCT fm.webapp_id FROM fake_community_members fm
             LEFT JOIN community_ai_config c ON c.webapp_id = fm.webapp_id
             WHERE fm.is_active = 1 AND fm.specialty IS NOT NULL
               AND (c.fake_members_enabled = 0 OR c.fake_members_enabled IS NULL)"
        );
        foreach ($expertOnlyWids as $ew) {
            $wid = (int)$ew->webapp_id;
            try { $stats['mentions'] += (new FakeMemberMentionService())->handleMentions($wid); } catch (\Throwable $e) { error_log("[FM] mentions: " . $e->getMessage()); }
            try { $stats['expert_replies'] += (new FakeMemberExpertReplyService())->handleExpertReplies($wid); } catch (\Throwable $e) { error_log("[FM] experts: " . $e->getMessage()); }
        }

        $configs = $this->db->query("SELECT webapp_id, coaching_army_mode FROM community_ai_config WHERE fake_members_enabled = 1");
        if (empty($configs)) return $stats;

        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            $armyMode = (bool)($cfg->coaching_army_mode ?? false);

            if ($armyMode) {
                try {
                    $svc = new CoachingArmyService();
                    $stats['army'] += $svc->run($wid);
                    $stats['army'] += $svc->flushPendingResponses($wid);
                } catch (\Throwable $e) { error_log("[FM] army: " . $e->getMessage()); }
            }

            try { $stats['mentions'] += (new FakeMemberMentionService())->handleMentions($wid); } catch (\Throwable $e) { error_log("[FM] mentions: " . $e->getMessage()); }
            try { $stats['expert_replies'] += (new FakeMemberExpertReplyService())->handleExpertReplies($wid); } catch (\Throwable $e) { error_log("[FM] experts: " . $e->getMessage()); }

            $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
            if (empty($members)) continue;

            $newMembers = array_filter($members, fn($m) => empty($m->last_activity_at));
            if (!empty($newMembers)) { $recentSeed = $this->db->queryOne("SELECT id FROM fake_member_activities WHERE webapp_id = ? AND activity_type = 'post' AND created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE) LIMIT 1", [$wid]); if (!$recentSeed) { $eligible = []; foreach ($newMembers as $m) { $dH = ($m->id * 7 + 13) % 72; if (time() >= strtotime($m->created_at) + ($dH * 3600)) $eligible[] = $m; } if (!empty($eligible)) { $m = $eligible[array_rand($eligible)]; try { $ok = $this->seedNewMember($wid, $m); foreach ($ok as $k => $v) { if (isset($stats[$k])) $stats[$k] += $v; } } catch (\Throwable $e) { error_log("[FM] seed: " . $e->getMessage()); } return $stats; } } }

            // v5.2: In army mode, skip specialty agents from random activity
            $eligibleMembers = array_filter($members, function ($m) use ($armyMode) {
                if ($armyMode && !empty($m->specialty)) return false;
                return !empty($m->last_activity_at) && FakeMemberLangPatch::isInTimeWindow($m) && $this->canAct($m, (int)$m->webapp_id);
            });

            $eligible = array_filter($members, function ($m) use ($wid, $armyMode) {
                if ($armyMode && !empty($m->specialty)) return false;
                return !empty($m->last_activity_at) && FakeMemberLangPatch::isInTimeWindow($m) && $this->canAct($m, $wid);
            });

            if (empty($eligible)) continue;
            $picked = null; $candidates = array_values($eligible); shuffle($candidates);
            foreach ($candidates as $m) { $chance = match ($m->activity_level) { 'high' => 3.0, 'medium' => 2.0, 'low' => 0.8, default => 1.5 }; if ((rand(1, 1000) / 10) <= $chance) { $picked = $m; break; } }
            if (!$picked) continue;
            $action = $this->pickAction($wid, $picked);
            if (!$this->canDoAction($picked, $wid, $action)) { if ($action === 'post') $action = 'comment'; elseif ($action === 'comment') $action = 'reaction'; if (!$this->canDoAction($picked, $wid, $action)) continue; }
            try { match ($action) { 'post' => $stats['posts'] += $this->createPost($wid, $picked), 'comment' => $stats['comments'] += $this->createComment($wid, $picked), 'reaction' => $stats['reactions'] += $this->addReaction($wid, $picked) }; } catch (\Throwable $e) { error_log("[FM] {$action}: " . $e->getMessage()); }
        }
        return $stats;
    }

    public function runHourlyMaintenance(): array
    { $stats = ['retired' => 0, 'fading' => 0, 'activated' => 0]; $configs = $this->db->query("SELECT webapp_id, fake_members_retire_threshold, fake_members_min_active, fake_members_auto_retire FROM community_ai_config WHERE fake_members_enabled = 1"); if (empty($configs)) return $stats; foreach ($configs as $cfg) { $wid = (int)$cfg->webapp_id; $stats['activated'] += $this->activateScheduledMembers($wid); if ($cfg->fake_members_auto_retire ?? false) { $r = $this->autoRetireGradual($wid, (int)($cfg->fake_members_retire_threshold ?: 10), (int)($cfg->fake_members_min_active ?? 5)); $stats['retired'] += $r['retired']; $stats['fading'] += $r['fading']; } } return $stats; }

    private function activateScheduledMembers(int $wid): int
    { $pending = $this->db->query("SELECT id, display_name FROM fake_community_members WHERE webapp_id = ? AND is_active = 0 AND join_after IS NOT NULL AND join_after <= NOW() ORDER BY join_after ASC LIMIT 3", [$wid]); if (empty($pending)) return 0; $c = 0; foreach ($pending as $m) { $this->db->execute("UPDATE fake_community_members SET is_active = 1, join_after = NULL WHERE id = ?", [$m->id]); $c++; } return $c; }

    /**
     * v5.5: Experten machen keinen Intro-/Random-Post. Sie sind Experten,
     * keine "neuen Member". Nur Reaction (sanftes Lebenszeichen).
     */
    private function seedNewMember(int $wid, object $m): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0];
        if (self::isExpert($m)) {
            $stats['reactions'] += $this->addReaction($wid, $m);
            $stats['seeded'] = 1;
            if (empty($m->last_activity_at)) $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
            return $stats;
        }
        $roll = rand(1, 100);
        if ($roll <= 35) { $stats['posts'] += $this->createIntroPost($wid, $m); $stats['seeded'] = 1; }
        elseif ($roll <= 75) { $stats['posts'] += $this->createPost($wid, $m); $stats['seeded'] = 1; }
        else { $stats['reactions'] += $this->addReaction($wid, $m); $stats['seeded'] = 1; if (empty($m->last_activity_at)) $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); }
        return $stats;
    }

    private function createIntroPost(int $wid, object $m): int
    {
        // v5.5: Defensive — Experten machen keinen Intro-Post.
        if (self::isExpert($m)) return 0;
        $cfg = $this->db->queryOne("SELECT autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]); $spaceId = $this->findIntroSpace($wid); $spaceName = null; if ($spaceId) { $s = $this->db->queryOne("SELECT name FROM community_spaces WHERE id = ?", [$spaceId]); $spaceName = $s->name ?? null; } $c = $m->country ?? 'DE'; $persona = FakeMemberLangPatch::buildPersonaPrompt($m); $task = FakeMemberLangPatch::introTask($c); $len = $this->randomLength('post'); $emoji = $this->randomEmojiRule(); $spaceHint = $spaceName ? "CATEGORY: \"{$spaceName}\"." : ''; $sys = "{$persona}\nTON: " . ($cfg->autopost_tone ?? 'locker') . "\n{$spaceHint}\nTASK: {$task}\nLENGTH: {$len}\nEMOJIS: {$emoji}" . FakeMemberLangPatch::humanizeRule($c) . FakeMemberLangPatch::promoHint($c, $wid) . "\nRULES: " . FakeMemberLangPatch::casualTone($c) . " CREATIVE. " . FakeMemberLangPatch::onlyPostText($c); $aiWid = $this->mainWid(); $ai = new AiService(); $model = $ai->resolveModel($aiWid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => FakeMemberLangPatch::introTask($c)]], $model, $aiWid, 0.95); $content = trim($r['content'] ?? ''); if (empty($content)) return 0; $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())", [$wid, $adminId, $content, $spaceId, $m->id, $m->display_name, $m->avatar_url]); $this->logActivity($wid, $m->id, 'post', $postId, $content); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); return 1;
    }

    private function createComment(int $wid, object $m): int
    { return rand(1, 100) <= 40 ? $this->replyToExistingComment($wid, $m) : $this->commentOnPost($wid, $m); }

    private function findCommentablePost(int $wid, int $fmId): ?object
    { $posts = $this->db->query("SELECT id, content, display_name_override, comments_count, created_at, TIMESTAMPDIFF(HOUR, created_at, NOW()) as hours_ago FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND created_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE) AND fake_member_id IS NULL AND is_ai_generated = 0 ORDER BY created_at DESC LIMIT 15", [$wid]); if (empty($posts)) return null; $posts = array_filter($posts, function ($p) use ($fmId) { if ((int)$p->comments_count >= $this->maxCommentsForPost((int)$p->id)) return false; return !$this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?", [$p->id, $fmId]); }); if (empty($posts)) return null; $w = []; foreach ($posts as $p) { $n = max(1, (int)(100 / max(1, (int)$p->hours_ago))); for ($i = 0; $i < $n; $i++) $w[] = $p; } return $w[array_rand($w)]; }

    private function commentOnPost(int $wid, object $m): int
    { $post = $this->findCommentablePost($wid, $m->id); if (!$post) return 0; $c = $m->country ?? 'DE'; $existing = $this->db->query("SELECT COALESCE(display_name_override, 'Someone') as name, content FROM comments WHERE post_id = ? ORDER BY created_at ASC LIMIT 8", [$post->id]); $thread = ''; if (!empty($existing)) { $thread = "\n\nALREADY WRITTEN:\n"; foreach ($existing as $cm) $thread .= "- {$cm->name}: \"" . mb_substr($cm->content, 0, 60) . "\"\n"; } $len = $this->randomLength('comment'); $examples = FakeMemberLangPatch::commentExamples($c); $sys = FakeMemberLangPatch::buildPersonaPrompt($m) . "\n\nComment on this post." . $thread . "\nSTYLE: " . $this->getCommentInstruction($m) . "\nLENGTH: {$len}" . FakeMemberLangPatch::humanizeRule($c) . FakeMemberLangPatch::promoHint($c, $wid) . "\nEXAMPLES of real people: {$examples}\nRULES: " . FakeMemberLangPatch::casualTone($c) . " " . FakeMemberLangPatch::onlyCommentText($c); $aiWid = $this->mainWid(); $ai = new AiService(); $model = $ai->resolveModel($aiWid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post by " . ($post->display_name_override ?? 'Coach') . ":\n\"{$post->content}\"\n\nYour comment:"]], $model, $aiWid, 0.95, 120); $comment = trim($r['content'] ?? ''); if (empty($comment)) return 0; return $this->insertComment($wid, $m, $post->id, null, $comment); }

    private function replyToExistingComment(int $wid, object $m): int
    { $target = $this->db->queryOne("SELECT c.id, c.post_id, c.content, COALESCE(c.display_name_override, u.name) as author_name, p.content as post_content, (SELECT COUNT(*) FROM comments c2 WHERE c2.parent_id = c.id) as reply_count FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND c.fake_member_id IS NULL AND c.is_ai_reply = 0 AND c.id NOT IN (SELECT parent_id FROM comments WHERE fake_member_id = ? AND parent_id IS NOT NULL) HAVING reply_count < ? ORDER BY RAND() LIMIT 1", [$wid, $m->id, self::MAX_REPLIES_PER_THREAD]); if (!$target) return $this->commentOnPost($wid, $m); $c = $m->country ?? 'DE'; $maxC = $this->maxCommentsForPost((int)$target->post_id); $pc = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$target->post_id]); if (($pc->comments_count ?? 0) >= $maxC) return 0; $len = $this->randomLength('reply'); $examples = FakeMemberLangPatch::replyExamples($c); $sys = FakeMemberLangPatch::buildPersonaPrompt($m) . "\n\nReply to this comment.\nSTYLE: " . $this->getReplyInstruction($m) . "\nLENGTH: {$len}" . FakeMemberLangPatch::humanizeRule($c) . FakeMemberLangPatch::promoHint($c, $wid) . "\nEXAMPLES: {$examples}\nRULES: " . FakeMemberLangPatch::casualTone($c) . " DIRECT. " . FakeMemberLangPatch::onlyReplyText($c); $aiWid = $this->mainWid(); $ai = new AiService(); $model = $ai->resolveModel($aiWid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$target->author_name}: \"{$target->content}\"\n\nYour reply:"]], $model, $aiWid, 0.95, 100); $reply = trim($r['content'] ?? ''); if (empty($reply)) return 0; return $this->insertComment($wid, $m, $target->post_id, $target->id, $reply); }

    private function insertComment(int $wid, object $m, int $postId, ?int $parentId, string $content): int
    { $adminId = $this->getAdminId($wid); if (!$adminId) return 0; $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $m->id]); if ($dup) return 0; $content = self::enforceCharLimit($content); $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$postId, $adminId, $parentId, $content, $m->id, $m->display_name, $m->avatar_url]); $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]); $this->logActivity($wid, $m->id, 'comment', $postId, $content); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); /* v5.6: maybeQueueCoachReply ENTFERNT — Coach darf nicht auf KI-Kommentar antworten. */ try { (new CommentNotificationService())->notify($postId, $commentId, $m->display_name, $adminId, $m->id); } catch (\Throwable $e) {} return 1; }

    private static function enforceCharLimit(string $text): string
    { $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D"); if (mb_strlen($text) <= self::MAX_COMMENT_CHARS) return $text; $cut = mb_substr($text, 0, self::MAX_COMMENT_CHARS); $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?')); return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut; }

    private function maybeQueueCoachReply(int $wid, int $postId, int $commentId, int $adminId, string $ct): void
    { try { $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$wid]); if (!$cfg || !$cfg->enabled || $cfg->auto_reply_mode === 'off') return; $post = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$postId]); $maxC = $this->maxCommentsForPost($postId); $cc = (int)($post->comments_count ?? 0); $hasQ = str_contains($ct, '?') || preg_match('/\b(wie|was|warum|wann|wo|wer|welche|kennt|hat jemand|weiss jemand|tipps|empfehl|hilfe|rat|how|what|why|when|where|who|which|help|tips|advice|anyone)\b/i', $ct); if ($hasQ) { if ($cc > $maxC + 1) return; } else { if ($cc >= $maxC) return; if (rand(1, 100) > 50) return; } $td = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$wid]); if (($td->cnt ?? 0) >= (int)($cfg->max_comments_per_day ?? 15)) return; $delay = $hasQ ? rand(3, 12) : rand(8, 30); $this->db->insert("INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, ?, ?, ?, 'fake_member', 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())", [$wid, $commentId, $postId, $adminId, $delay]); } catch (\Throwable $e) {} }

    private function getCommentInstruction(object $m): string { return match ($m->persona_type) { 'motivator' => 'Encourage or share experience.', 'questioner' => 'Ask a follow-up question.', 'expert' => 'Give a concrete tip.', 'newbie' => 'Show enthusiasm.', 'storyteller' => '"In my experience..."', 'challenger' => 'Alternative perspective.', default => 'Honest reaction.' }; }
    private function getReplyInstruction(object $m): string { return match ($m->persona_type) { 'motivator' => 'Confirm briefly.', 'questioner' => 'Dig deeper.', 'expert' => 'Add tip.', 'newbie' => 'Grateful.', 'storyteller' => 'Own experience.', 'challenger' => 'Counter-thought.', default => 'Natural.' }; }

    private function createPost(int $wid, object $m): int
    {
        // v5.5: Defensive — Experten posten niemals (nur Replies via FakeMemberExpertReplyService).
        if (self::isExpert($m)) return 0;
        $c = $m->country ?? 'DE'; $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]); $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? AND fake_member_id = ? ORDER BY created_at DESC LIMIT 5", [$wid, $m->id]); $avoid = !empty($recent) ? "\nDO NOT REPEAT:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recent)) : ''; $len = $this->randomLength('post'); $emoji = $this->randomEmojiRule(); $sys = FakeMemberLangPatch::buildPersonaPrompt($m) . "\nTONE: " . ($cfg->autopost_tone ?? 'casual') . "\nTOPICS: " . ($cfg->autopost_topics ?? '') . $avoid . "\nSTYLE: " . FakeMemberLangPatch::postInstruction($c) . "\nLENGTH: {$len}\nEMOJIS: {$emoji}" . FakeMemberLangPatch::humanizeRule($c) . FakeMemberLangPatch::promoHint($c, $wid) . "\nRULES: Authentic. " . FakeMemberLangPatch::casualTone($c) . " CONCRETE. " . FakeMemberLangPatch::onlyPostText($c); $aiWid = $this->mainWid(); $ai = new AiService(); $model = $ai->resolveModel($aiWid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Write a community post.']], $model, $aiWid, 0.95); $content = trim($r['content'] ?? ''); if (empty($content)) return 0; $adminId = $this->getAdminId($wid); if (!$adminId) return 0; $mediaUrl = null; $mediaType = 'none'; try { $img = (new FakeMemberImageService())->maybeGenerateImage($wid, $content, $m); if ($img) { $mediaUrl = $img['media_url']; $mediaType = $img['media_type']; } } catch (\Throwable $e) { error_log("[FM] image: " . $e->getMessage()); } $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())", [$wid, $adminId, $content, $mediaUrl, $mediaType, $m->id, $m->display_name, $m->avatar_url]); $this->logActivity($wid, $m->id, 'post', $postId, $content); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); return 1;
    }

    private function randomLength(string $type): string { if ($type === 'reply') { $r = rand(1, 10); if ($r <= 5) return 'MAX 3-6 words.'; if ($r <= 8) return '1 sentence, max 10 words.'; return '1-2 sentences.'; } if ($type === 'comment') { $r = rand(1, 10); if ($r <= 4) return 'MAX 5-10 words.'; if ($r <= 7) return '1 sentence, max 15 words.'; return '1-2 sentences.'; } return ['1-2 sentences.', '2-3 sentences.', '3-5 sentences.', '5-8 sentences.'][rand(0, 3)]; }
    private function randomEmojiRule(): string { return ['NO emojis.', 'Max 1 emoji.', '1-2 emojis.', '2-3 emojis.'][rand(0, 3)]; }
    private function addReaction(int $wid, object $m): int { $adminId = $this->getAdminId($wid); if (!$adminId) return 0; $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]); if (!$post) return 0; $types = ['like', 'fire', 'clap', 'lightbulb', 'target']; $this->db->insert("INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, ?, NOW())", [$post->id, $adminId, $types[array_rand($types)]]); $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]); $this->logActivity($wid, $m->id, 'reaction', $post->id); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); return 1; }

    /**
     * v5.5: Experten posten nie. Sie reagieren reaktiv (Comments, Replies,
     * Reactions) und antworten ueber FakeMemberExpertReplyService /
     * FakeMemberMentionService auf Fragen. Kein 'post' im Random-Pick.
     */
    private function pickAction(int $wid, object $m): string
    {
        if (self::isExpert($m)) {
            return rand(1, 100) <= 70 ? 'comment' : 'reaction';
        }
        $weights = match ($m->persona_type) {
            'motivator'   => ['post' => 25, 'comment' => 55, 'reaction' => 20],
            'questioner'  => ['post' => 35, 'comment' => 45, 'reaction' => 20],
            'expert'      => ['post' => 30, 'comment' => 50, 'reaction' => 20],
            'newbie'      => ['post' => 15, 'comment' => 35, 'reaction' => 50],
            'storyteller' => ['post' => 40, 'comment' => 40, 'reaction' => 20],
            'challenger'  => ['post' => 20, 'comment' => 55, 'reaction' => 25],
            default       => ['post' => 25, 'comment' => 45, 'reaction' => 30],
        };
        $r = rand(1, 100); $acc = 0;
        foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; }
        return 'comment';
    }

    private function findIntroSpace(int $wid): ?int { $spaces = $this->db->query("SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active'", [$wid]); if (empty($spaces)) return null; foreach ($spaces as $s) { $h = mb_strtolower(($s->name ?? '') . ' ' . ($s->description ?? '')); foreach (self::INTRO_KEYWORDS as $kw) { if (str_contains($h, $kw)) return (int)$s->id; } } return null; }
    private function autoRetireGradual(int $wid, int $threshold, int $minActive): array { $result = ['retired' => 0, 'fading' => 0]; $real = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]); if ((int)($real->c ?? 0) < $threshold) return $result; $tr = min(2, max(0, (int)(((int)$real->c - $threshold) / 5))); if ($tr <= 0) return $result; $ac = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]); $can = max(0, (int)($ac->c ?? 0) - $minActive); if ($can <= 0) return $result; $tr = min($tr, $can); $low = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'low' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]); foreach ($low as $fm) { $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]); $result['retired']++; $tr--; } if ($tr > 0) { $med = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'medium' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]); foreach ($med as $fm) { $this->db->execute("UPDATE fake_community_members SET activity_level = 'low' WHERE id = ?", [$fm->id]); $result['fading']++; } } return $result; }
    private function logActivity(int $wid, int $fmId, string $type, ?int $postId = null, ?string $content = null): void { $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $fmId, $type, $postId, $content ? mb_substr($content, 0, 200) : null]); }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]); if ($a) return (int)$a->id; $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]); return $t ? (int)$t->owner_user_id : null; }
}

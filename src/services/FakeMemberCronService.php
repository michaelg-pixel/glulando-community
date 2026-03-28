<?php
/**
 * glulando.de — FakeMemberCronService v3.0
 * v3.0: Staggered seeding (1 per 20-40 min), 30min cooldown, Umgangssprache,
 *        spread over days, no double-posts
 * v2.9: Varied first action, random length, varied emoji
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberCronService
{
    private Database $db;
    private const INTRO_KEYWORDS = ['vorstell', 'willkommen', 'begr', 'kennenlernen', 'intro', 'neu hier', 'stell dich', 'wer bist', 'about you', 'hello'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0];
        $configs = $this->db->query("SELECT webapp_id FROM community_ai_config WHERE fake_members_enabled = 1");
        if (empty($configs)) return $stats;
        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
            if (empty($members)) continue;
            $hour = (int)date('H');
            $minute = (int)date('i');

            // v3.0: Seed new members — max 1 per 20-40 min, spread over days
            $newMembers = array_filter($members, fn($m) => empty($m->last_activity_at));
            if (!empty($newMembers)) {
                // Check: was a member seeded in last 20 min?
                $recentSeed = $this->db->queryOne("SELECT id FROM fake_member_activities WHERE webapp_id = ? AND activity_type = 'post' AND created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE) LIMIT 1", [$wid]);
                if (!$recentSeed) {
                    // v3.0: Only seed if this member's "slot" is due
                    // Use member ID to create a deterministic delay (0-72h from creation)
                    $eligible = [];
                    foreach ($newMembers as $m) {
                        $delayH = ($m->id * 7 + 13) % 72; // 0-71 hours pseudo-random
                        $created = strtotime($m->created_at);
                        if (time() >= $created + ($delayH * 3600)) $eligible[] = $m;
                    }
                    if (!empty($eligible)) {
                        $m = $eligible[array_rand($eligible)];
                        try { $ok = $this->seedNewMember($wid, $m); foreach ($ok as $k => $v) $stats[$k] += $v; } catch (\Throwable $e) { error_log("[FakeMember] seed: " . $e->getMessage()); }
                        return $stats;
                    }
                }
            }

            // Existing members — max 1 action, 30min cooldown per member
            $eligible = array_filter($members, fn($m) => !empty($m->last_activity_at) && $this->isInTimeWindow($m, $hour));
            if (empty($eligible)) continue;
            $picked = null; $candidates = array_values($eligible); shuffle($candidates);
            foreach ($candidates as $m) {
                // v3.0: 30min cooldown — no double-posts
                if ($m->last_activity_at && (time() - strtotime($m->last_activity_at)) < 1800) continue;
                $chance = match ($m->activity_level) { 'high' => 1.5, 'medium' => 0.8, 'low' => 0.3, default => 0.6 };
                if ((rand(1, 1000) / 10) <= $chance) { $picked = $m; break; }
            }
            if (!$picked) continue;
            $action = $this->pickAction($wid, $picked);
            try {
                switch ($action) {
                    case 'post': $stats['posts'] += $this->createPost($wid, $picked); break;
                    case 'comment': $stats['comments'] += $this->createComment($wid, $picked); break;
                    case 'reaction': $stats['reactions'] += $this->addReaction($wid, $picked); break;
                }
            } catch (\Throwable $e) { error_log("[FakeMember] {$action}: " . $e->getMessage()); }
        }
        return $stats;
    }

    private function seedNewMember(int $wid, object $m): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0];
        $roll = rand(1, 100);
        if ($roll <= 35) { $stats['posts'] += $this->createIntroPost($wid, $m); $stats['seeded'] = 1; }
        elseif ($roll <= 75) { $stats['posts'] += $this->createPost($wid, $m); $stats['seeded'] = 1; }
        else { $stats['reactions'] += $this->addReaction($wid, $m); $stats['seeded'] = 1;
            if (empty($m->last_activity_at)) $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); }
        return $stats;
    }

    private function createIntroPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $spaceId = $this->findIntroSpace($wid); $spaceName = null;
        if ($spaceId) { $s = $this->db->queryOne("SELECT name FROM community_spaces WHERE id = ?", [$spaceId]); $spaceName = $s->name ?? null; }
        $sys = $this->buildIntroPrompt($m, $cfg->autopost_tone ?? null, $spaceName);
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Stelle dich der Community vor.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? ''); if (empty($content)) return 0;
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content, $spaceId, $m->id, $m->display_name, $m->avatar_url]);
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    public function runHourlyMaintenance(): array
    {
        $stats = ['retired' => 0, 'fading' => 0];
        $configs = $this->db->query("SELECT webapp_id, fake_members_retire_threshold, fake_members_min_active FROM community_ai_config WHERE fake_members_enabled = 1 AND fake_members_auto_retire = 1");
        if (empty($configs)) return $stats;
        foreach ($configs as $cfg) { $r = $this->autoRetireGradual((int)$cfg->webapp_id, (int)($cfg->fake_members_retire_threshold ?: 10), (int)($cfg->fake_members_min_active ?? 5)); $stats['retired'] += $r['retired']; $stats['fading'] += $r['fading']; }
        return $stats;
    }

    private function isInTimeWindow(object $m, int $hour): bool
    { return match ($m->preferred_time) { 'morning' => $hour >= 7 && $hour <= 11, 'afternoon' => $hour >= 12 && $hour <= 17, 'evening' => $hour >= 18 && $hour <= 22, default => $hour >= 7 && $hour <= 22 }; }

    // ══ COMMENT ══
    private function createComment(int $wid, object $m): int
    { return rand(1, 100) <= 50 ? $this->replyToExistingComment($wid, $m) : $this->commentOnPost($wid, $m); }

    private function commentOnPost(int $wid, object $m): int
    {
        $post = $this->db->queryOne("SELECT id, content, display_name_override FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND (fake_member_id IS NULL OR fake_member_id != ?) ORDER BY RAND() LIMIT 1", [$wid, $m->id]);
        if (!$post) return 0;
        if ($this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?", [$post->id, $m->id])) return 0;
        $existing = $this->db->query("SELECT COALESCE(display_name_override, 'Jemand') as name, content FROM comments WHERE post_id = ? ORDER BY created_at ASC LIMIT 8", [$post->id]);
        $thread = '';
        if (!empty($existing)) { $thread = "\n\nBEREITS GESCHRIEBEN:\n"; foreach ($existing as $c) $thread .= "- {$c->name}: \"" . mb_substr($c->content, 0, 80) . "\"\n"; }
        $len = $this->randomLength('comment');
        $sys = $this->buildPersonaPrompt($m) . "\n\nKommentiere diesen Post." . $thread . "\nDEIN STIL: " . $this->getCommentInstruction($m) . "\nLAENGE: {$len}" . $this->humanizeRule() . "\nREGELN: Duzen. Kein 'Toller Post!'. INHALTLICH. NUR Kommentar-Text.";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post von " . ($post->display_name_override ?? 'Coach') . ":\n\"{$post->content}\"\n\nDein Kommentar:"]], $model, $wid, 0.95);
        $comment = trim($r['content'] ?? ''); if (empty($comment)) return 0;
        return $this->insertComment($wid, $m, $post->id, null, $comment);
    }

    private function replyToExistingComment(int $wid, object $m): int
    {
        $target = $this->db->queryOne("SELECT c.id, c.post_id, c.content, COALESCE(c.display_name_override, u.name) as author_name, p.content as post_content FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND (c.fake_member_id IS NULL OR c.fake_member_id != ?) AND c.id NOT IN (SELECT parent_id FROM comments WHERE fake_member_id = ? AND parent_id IS NOT NULL) ORDER BY RAND() LIMIT 1", [$wid, $m->id, $m->id]);
        if (!$target) return $this->commentOnPost($wid, $m);
        $len = $this->randomLength('reply');
        $sys = $this->buildPersonaPrompt($m) . "\n\nAntworte auf diesen Kommentar.\nDEIN STIL: " . $this->getReplyInstruction($m) . "\nLAENGE: {$len}" . $this->humanizeRule() . "\nREGELN: Duzen. DIREKT ansprechen. NUR Antwort-Text.";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => "POST: \"" . mb_substr($target->post_content, 0, 150) . "\"\n\n{$target->author_name} schrieb:\n\"{$target->content}\"\n\nDeine Antwort:"]], $model, $wid, 0.95);
        $reply = trim($r['content'] ?? ''); if (empty($reply)) return 0;
        return $this->insertComment($wid, $m, $target->post_id, $target->id, $reply);
    }

    private function insertComment(int $wid, object $m, int $postId, ?int $parentId, string $content): int
    {
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $commentId = $this->db->insert("INSERT INTO comments (webapp_id, post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())", [$wid, $postId, $adminId, $parentId, $content, $m->id, $m->display_name, $m->avatar_url]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$postId]);
        $this->logActivity($wid, $m->id, 'comment', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        $this->queueCoachReply($wid, $postId, $commentId, $adminId);
        return 1;
    }

    private function getCommentInstruction(object $m): string
    { return match ($m->persona_type) { 'motivator' => 'Teile eine EIGENE Erfahrung. Ermutige mit konkretem Detail.', 'questioner' => 'Stelle eine TIEFGEHENDE Folgefrage.', 'expert' => 'Ergaenze einen KONKRETEN Tipp oder Tool.', 'newbie' => 'Zeige Begeisterung. Frage nach Anleitung.', 'storyteller' => 'Kurze Geschichte: "Bei mir war das so..."', 'challenger' => 'Hinterfrage KONSTRUKTIV. Alternative Perspektive.', default => 'Ehrliche Meinung.' }; }

    private function getReplyInstruction(object $m): string
    { return match ($m->persona_type) { 'motivator' => 'Bestaetige und teile aehnliche Erfahrung.', 'questioner' => 'Hake bei Detail nach.', 'expert' => 'Ergaenze Tipp.', 'newbie' => 'Dankbar, frage nach mehr.', 'storyteller' => 'Knuepfe mit eigener Erfahrung an.', 'challenger' => 'Gegengedanke.', default => 'Natuerlich antworten.' }; }

    // ══ POST ══
    private function createPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? AND fake_member_id = ? ORDER BY created_at DESC LIMIT 5", [$wid, $m->id]);
        $avoid = !empty($recent) ? "\nNICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recent)) : '';
        $len = $this->randomLength('post');
        $emoji = $this->randomEmojiRule();
        $sys = $this->buildPersonaPrompt($m) . "\nTON: " . ($cfg->autopost_tone ?? 'locker') . "\nTHEMEN: " . ($cfg->autopost_topics ?? '') . $avoid . "\nDEIN STIL: " . $this->getPostInstruction($m) . "\nLAENGE: {$len}\nEMOJIS: {$emoji}" . $this->humanizeRule() . "\nREGELN: Authentisch. Duzen. KONKRET. NUR Post-Text.";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe einen Community-Post.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? ''); if (empty($content)) return 0;
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content, $m->id, $m->display_name, $m->avatar_url]);
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    private function getPostInstruction(object $m): string
    {
        $all = ['Teile einen konkreten Erfolg oder Durchbruch', 'Beschreibe einen Aha-Moment', 'Stelle eine echte Frage', 'Gib einen konkreten Tipp mit Beispiel', 'Teile deine erste Erfahrung mit dem Thema', 'Erzaehle eine persoenliche Geschichte mit Lektion', 'Hinterfrage eine gaengige Meinung', 'Fordere die Community zu etwas heraus', 'Frage nach Erfahrungen anderer', 'Berichte von einem Rueckschlag und was du gelernt hast', 'Teile einen Behind-the-Scenes-Moment', 'Gib eine Mini-Anleitung'];
        return $all[array_rand($all)];
    }

    /** v3.0: Humanize — occasional informal language for realism */
    private function humanizeRule(): string
    {
        $roll = rand(1, 100);
        if ($roll <= 15) return "\nSPRACHE: Schreibe etwas umgangssprachlich, wie in einer WhatsApp-Nachricht.";
        if ($roll <= 25) return "\nSPRACHE: Ein kleiner Tippfehler oder Abkuerzung ist okay (z.B. 'nen' statt 'einen', 'vllt' statt 'vielleicht').";
        if ($roll <= 35) return "\nSPRACHE: Nutze Umgangssprache (z.B. 'mega', 'krass', 'echt so').";
        return ''; // 65%: normal/formal
    }

    private function randomLength(string $type): string
    {
        if ($type === 'reply') return ['1 Satz, knapp.', '1-2 Saetze.', '2-3 Saetze.'][rand(0, 2)];
        if ($type === 'comment') return ['1 Satz, kurz.', '1-2 Saetze.', '2-4 Saetze, detailliert.'][rand(0, 2)];
        return ['1-2 Saetze, Quick-Thought.', '2-3 Saetze.', '3-5 Saetze.', '5-8 Saetze, ausfuehrlich mit Absaetzen.'][rand(0, 3)];
    }

    private function randomEmojiRule(): string
    { return ['KEINE Emojis.', 'Max 1 Emoji.', '1-2 Emojis.', '2-3 Emojis.'][rand(0, 3)]; }

    // ══ HELPERS ══
    private function queueCoachReply(int $wid, int $postId, int $commentId, int $adminId): void
    {
        try {
            $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$wid]);
            if (!$cfg || !$cfg->enabled || $cfg->auto_reply_mode === 'off') return;
            $todayCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$wid]);
            if (($todayCount->cnt ?? 0) >= (int)($cfg->max_comments_per_day ?? 10)) return;
            $this->db->insert("INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, ?, ?, ?, 'fake_member', 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())", [$wid, $commentId, $postId, $adminId, rand(3, 15)]);
        } catch (\Throwable $e) {}
    }

    private function addReaction(int $wid, object $m): int
    {
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]);
        if (!$post) return 0;
        $types = ['like', 'fire', 'clap', 'lightbulb', 'target'];
        $this->db->insert("INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, ?, NOW())", [$post->id, $adminId, $types[array_rand($types)]]);
        $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'reaction', $post->id);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    private function pickAction(int $wid, object $m): string
    {
        $weights = match ($m->persona_type) { 'motivator' => ['post' => 25, 'comment' => 55, 'reaction' => 20], 'questioner' => ['post' => 35, 'comment' => 45, 'reaction' => 20], 'expert' => ['post' => 30, 'comment' => 50, 'reaction' => 20], 'newbie' => ['post' => 15, 'comment' => 35, 'reaction' => 50], 'storyteller' => ['post' => 40, 'comment' => 40, 'reaction' => 20], 'challenger' => ['post' => 20, 'comment' => 55, 'reaction' => 25], default => ['post' => 25, 'comment' => 45, 'reaction' => 30] };
        $r = rand(1, 100); $acc = 0;
        foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; }
        return 'comment';
    }

    private function buildPersonaPrompt(object $m): string
    {
        $persona = match ($m->persona_type) { 'motivator' => 'Du motivierst andere, teilst eigene Erfolge und Rueckschlaege ehrlich.', 'questioner' => 'Du stellst durchdachte Fragen, bist wissbegierig.', 'expert' => 'Du teilst Fachwissen mit konkreten Beispielen.', 'newbie' => 'Du bist neu, lernbegierig, manchmal unsicher aber enthusiastisch.', 'storyteller' => 'Du erzaehlst persoenliche Geschichten, emotional und authentisch.', 'challenger' => 'Du denkst anders, hinterfragst Status Quo, respektvoll provokant.', default => 'Du bist ein aktives Community-Mitglied.' };
        $style = $m->writing_style ?? '';
        return "Du bist {$m->display_name}, ein ECHTES Community-Mitglied (kein Bot!).\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}" . (!empty($style) ? "\nSCHREIBSTIL: {$style}" : '') . "\nWICHTIG: Schreibe wie ein echter Mensch. Keine Floskeln.";
    }

    private function findIntroSpace(int $wid): ?int
    { $spaces = $this->db->query("SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active'", [$wid]); if (empty($spaces)) return null; foreach ($spaces as $s) { $h = mb_strtolower(($s->name ?? '') . ' ' . ($s->description ?? '')); foreach (self::INTRO_KEYWORDS as $kw) { if (str_contains($h, $kw)) return (int)$s->id; } } return null; }

    private function buildIntroPrompt(object $m, ?string $tone, ?string $spaceName): string
    {
        $persona = $this->buildPersonaPrompt($m);
        $task = ["Vorstellungs-Post: wer du bist, was du machst, warum du hier bist.", "Erzaehle ueber dich und stelle eine Frage.", "Stelle dich kreativ vor."][rand(0, 2)];
        $styles = match ($m->persona_type) { 'motivator' => 'Enthusiastisch.', 'questioner' => 'Frage am Ende.', 'expert' => 'Bescheiden.', 'newbie' => 'Begeistert.', 'storyteller' => 'Geschichte.', 'challenger' => 'Provokant.', default => 'Authentisch.' };
        $len = $this->randomLength('post'); $emoji = $this->randomEmojiRule();
        $spaceHint = $spaceName ? "KATEGORIE: \"{$spaceName}\"." : '';
        return "{$persona}\nTON: " . ($tone ?? 'locker') . "\n{$spaceHint}\nAUFGABE: {$task}\nSTIL: {$styles}\nLAENGE: {$len}\nEMOJIS: {$emoji}" . $this->humanizeRule() . "\nREGELN: Duzen. Kein 'Hallo zusammen, ich bin XY'. KREATIV. NUR Post-Text.";
    }

    private function autoRetireGradual(int $wid, int $threshold, int $minActive): array
    {
        $result = ['retired' => 0, 'fading' => 0];
        $real = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]);
        if ((int)($real->c ?? 0) < $threshold) return $result;
        $tr = min(2, max(0, (int)(((int)$real->c - $threshold) / 5))); if ($tr <= 0) return $result;
        $ac = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
        $can = max(0, (int)($ac->c ?? 0) - $minActive); if ($can <= 0) return $result; $tr = min($tr, $can);
        $low = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'low' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]);
        foreach ($low as $fm) { $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]); $result['retired']++; $tr--; }
        if ($tr > 0) { $med = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'medium' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]); foreach ($med as $fm) { $this->db->execute("UPDATE fake_community_members SET activity_level = 'low' WHERE id = ?", [$fm->id]); $result['fading']++; $tr--; } }
        return $result;
    }

    private function logActivity(int $wid, int $fmId, string $type, ?int $postId = null, ?string $content = null): void
    { $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $fmId, $type, $postId, $content ? mb_substr($content, 0, 200) : null]); }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

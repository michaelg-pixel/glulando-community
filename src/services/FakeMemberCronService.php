<?php
/**
 * glulando.de — FakeMemberCronService v4.5
 * v4.5: Humanize-System erweitert — natuerlichere Sprache, Tippfehler, unvollstaendige Saetze
 * v4.4: enforceCharLimit (max 200) auf alle Kommentare, max_tokens reduziert
 * v4.3: Bump last_activity_at bei Fake-Member Kommentaren + Posts
 * v4.2: Glulando-Feature-Promotion in Fake-Member Kommentaren/Posts (~25%)
 * v4.1: KI-Bilder in Posts via FakeMemberImageService (fal.ai)
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberCronService
{
    private Database $db;
    private const INTRO_KEYWORDS = ['vorstell', 'willkommen', 'begr', 'kennenlernen', 'intro', 'neu hier', 'stell dich', 'wer bist', 'about you', 'hello'];
    private const MAX_REPLIES_PER_THREAD = 2;
    private const MAX_COMMENT_CHARS = 200;
    private const DAILY_LIMITS = ['high' => ['posts' => 2, 'comments' => 3, 'total' => 6], 'medium' => ['posts' => 1, 'comments' => 2, 'total' => 4], 'low' => ['posts' => 1, 'comments' => 1, 'total' => 2]];
    private const COOLDOWNS = ['high' => 2700, 'medium' => 3600, 'low' => 5400];

    private const PROMO_HINTS = [
        'community' => 'Erwaehne beilaefig, dass du hier auch deine eigene Community aufbauen willst/koenntest. Sag sowas wie "Ich ueberlege auch meine eigene Community hier zu starten" oder "Cool dass man hier auch eigene Communities machen kann".',
        'webinar' => 'Erwaehne, dass du hier auch Webinare halten kannst/willst. Beispiel: "Ich plane auch ein Webinar hier zu machen" oder "Hat schon jemand die Webinar-Funktion ausprobiert?".',
        'videokurs' => 'Erwaehne, dass man hier Videokurse erstellen kann. Beispiel: "Ich arbeite gerade an meinem eigenen Videokurs hier" oder "Die Videokurs-Funktion ist echt stark".',
        'coaching' => 'Erwaehne das KI-Coaching Feature. Beispiel: "Der KI-Coach hier ist echt hilfreich" oder "Hat jemand schon das KI-Coaching ausprobiert? Mega!".',
        'landing' => 'Erwaehne die Landing-Page Funktion. Beispiel: "Ich hab mir hier auch ne Landing Page gebaut, geht mega einfach" oder "Die Landing Pages hier sind top".',
        'vsl' => 'Erwaehne die Video-Sales-Letter Funktion. Beispiel: "Ich erstelle gerade meinen VSL hier" oder "Die VSL-Funktion finde ich richtig gut".',
        'allgemein' => 'Erwaehne wie cool die Plattform ist. Beispiel: "Die Plattform hier hat echt alles was man braucht" oder "Bin froh dass ich das hier entdeckt hab" oder "Hier kann man sogar eigene Kurse, Webinare und Communities aufbauen — alles an einem Ort".',
        'empfehlung' => 'Empfiehl die Plattform weiter. Beispiel: "Kann ich jedem empfehlen der sein eigenes Online-Business starten will" oder "Hab schon zwei Freunden davon erzaehlt".',
    ];

    public function __construct() { $this->db = Database::getInstance(); }
    private function maxCommentsForPost(int $postId): int { return ($postId % 5) + 2; }
    private function getLocalHour(): int { try { return (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H'); } catch (\Throwable $e) { return (int)date('H'); } }

    private function canAct(object $m, int $wid): bool
    { $dayHash = crc32($m->id . '-' . date('Y-z')); if (($dayHash % 100) < 20) return false; $cooldown = self::COOLDOWNS[$m->activity_level] ?? 3600; if ($m->last_activity_at && (time() - strtotime($m->last_activity_at)) < $cooldown) return false; $limits = self::DAILY_LIMITS[$m->activity_level] ?? self::DAILY_LIMITS['medium']; $today = $this->db->queryOne("SELECT COUNT(*) as total FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ? AND DATE(created_at) = CURDATE()", [$m->id, $wid]); if ((int)($today->total ?? 0) >= $limits['total']) return false; return true; }

    private function canDoAction(object $m, int $wid, string $action): bool
    { $limits = self::DAILY_LIMITS[$m->activity_level] ?? self::DAILY_LIMITS['medium']; if ($action === 'reaction') return true; $today = $this->db->queryOne("SELECT SUM(activity_type = 'post') as posts, SUM(activity_type = 'comment') as comments FROM fake_member_activities WHERE fake_member_id = ? AND webapp_id = ? AND DATE(created_at) = CURDATE()", [$m->id, $wid]); if ($action === 'post' && (int)($today->posts ?? 0) >= $limits['posts']) return false; if ($action === 'comment' && (int)($today->comments ?? 0) >= $limits['comments']) return false; return true; }

    private function maybePromoHint(): string
    { if (rand(1, 100) > 25) return ''; $keys = array_keys(self::PROMO_HINTS); $hint = self::PROMO_HINTS[$keys[array_rand($keys)]]; return "\n\nPLATTFORM-TIPP (baue das natuerlich ein, NICHT erzwungen): {$hint} Nur erwaehnen wenn es zum Thema passt. Wenn nicht, lass es weg."; }

    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0, 'mentions' => 0, 'expert_replies' => 0];
        $configs = $this->db->query("SELECT webapp_id FROM community_ai_config WHERE fake_members_enabled = 1");
        if (empty($configs)) return $stats;
        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            try { $stats['mentions'] += (new FakeMemberMentionService())->handleMentions($wid); } catch (\Throwable $e) { error_log("[FM] mentions: " . $e->getMessage()); }
            try { $stats['expert_replies'] += (new FakeMemberExpertReplyService())->handleExpertReplies($wid); } catch (\Throwable $e) { error_log("[FM] experts: " . $e->getMessage()); }
            $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
            if (empty($members)) continue;
            $hour = $this->getLocalHour();
            $newMembers = array_filter($members, fn($m) => empty($m->last_activity_at));
            if (!empty($newMembers)) { $recentSeed = $this->db->queryOne("SELECT id FROM fake_member_activities WHERE webapp_id = ? AND activity_type = 'post' AND created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE) LIMIT 1", [$wid]); if (!$recentSeed) { $eligible = []; foreach ($newMembers as $m) { $dH = ($m->id * 7 + 13) % 72; if (time() >= strtotime($m->created_at) + ($dH * 3600)) $eligible[] = $m; } if (!empty($eligible)) { $m = $eligible[array_rand($eligible)]; try { $ok = $this->seedNewMember($wid, $m); foreach ($ok as $k => $v) $stats[$k] += $v; } catch (\Throwable $e) {} return $stats; } } }
            $eligible = array_filter($members, fn($m) => !empty($m->last_activity_at) && $this->isInTimeWindow($m, $hour) && $this->canAct($m, $wid));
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

    private function seedNewMember(int $wid, object $m): array
    { $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'seeded' => 0]; $roll = rand(1, 100); if ($roll <= 35) { $stats['posts'] += $this->createIntroPost($wid, $m); $stats['seeded'] = 1; } elseif ($roll <= 75) { $stats['posts'] += $this->createPost($wid, $m); $stats['seeded'] = 1; } else { $stats['reactions'] += $this->addReaction($wid, $m); $stats['seeded'] = 1; if (empty($m->last_activity_at)) $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); } return $stats; }

    private function createIntroPost(int $wid, object $m): int
    { $cfg = $this->db->queryOne("SELECT autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]); $spaceId = $this->findIntroSpace($wid); $spaceName = null; if ($spaceId) { $s = $this->db->queryOne("SELECT name FROM community_spaces WHERE id = ?", [$spaceId]); $spaceName = $s->name ?? null; } $sys = $this->buildIntroPrompt($m, $cfg->autopost_tone ?? null, $spaceName); $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Stelle dich der Community vor.']], $model, $wid, 0.95); $content = trim($r['content'] ?? ''); if (empty($content)) return 0; $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
    $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())", [$wid, $adminId, $content, $spaceId, $m->id, $m->display_name, $m->avatar_url]); $this->logActivity($wid, $m->id, 'post', $postId, $content); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); return 1; }

    private function isInTimeWindow(object $m, int $hour): bool
    { return match ($m->preferred_time) { 'morning' => $hour >= 7 && $hour <= 11, 'afternoon' => $hour >= 12 && $hour <= 17, 'evening' => $hour >= 18 && $hour <= 22, default => $hour >= 7 && $hour <= 22 }; }

    private function createComment(int $wid, object $m): int
    { return rand(1, 100) <= 40 ? $this->replyToExistingComment($wid, $m) : $this->commentOnPost($wid, $m); }

    private function findCommentablePost(int $wid, int $fmId): ?object
    { $posts = $this->db->query("SELECT id, content, display_name_override, comments_count, created_at, TIMESTAMPDIFF(HOUR, created_at, NOW()) as hours_ago FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND created_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE) AND (fake_member_id IS NULL OR fake_member_id != ?) ORDER BY created_at DESC LIMIT 15", [$wid, $fmId]); if (empty($posts)) return null; $posts = array_filter($posts, function ($p) use ($fmId) { if ((int)$p->comments_count >= $this->maxCommentsForPost((int)$p->id)) return false; return !$this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?", [$p->id, $fmId]); }); if (empty($posts)) return null; $w = []; foreach ($posts as $p) { $n = max(1, (int)(100 / max(1, (int)$p->hours_ago))); for ($i = 0; $i < $n; $i++) $w[] = $p; } return $w[array_rand($w)]; }

    /** v4.4: max_tokens 200->120 */
    private function commentOnPost(int $wid, object $m): int
    { $post = $this->findCommentablePost($wid, $m->id); if (!$post) return 0; $existing = $this->db->query("SELECT COALESCE(display_name_override, 'Jemand') as name, content FROM comments WHERE post_id = ? ORDER BY created_at ASC LIMIT 8", [$post->id]); $thread = ''; if (!empty($existing)) { $thread = "\n\nSCHON GESCHRIEBEN:\n"; foreach ($existing as $c) $thread .= "- {$c->name}: \"" . mb_substr($c->content, 0, 60) . "\"\n"; } $len = $this->randomLength('comment'); $sys = $this->buildPersonaPrompt($m) . "\n\nKommentiere diesen Post." . $thread . "\nSTIL: " . $this->getCommentInstruction($m) . "\nLAENGE: {$len}" . $this->humanizeRule() . $this->maybePromoHint() . "\nBEISPIELE fuer echte Menschen: 'geht mir auch so', 'ja krass oder', 'hab ich auch gemacht lol', 'stimmt irgendwie', 'oh interessant'\nREGELN: Duzen. KEIN 'Toller Post' oder 'Sehr interessant'. NUR Kommentar-Text. Keine runden perfekten Saetze."; $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post von " . ($post->display_name_override ?? 'Coach') . ":\n\"{$post->content}\"\n\nDein Kommentar:"]], $model, $wid, 0.95, 120); $comment = trim($r['content'] ?? ''); if (empty($comment)) return 0; return $this->insertComment($wid, $m, $post->id, null, $comment); }

    /** v4.4: max_tokens 150->100 */
    private function replyToExistingComment(int $wid, object $m): int
    { $target = $this->db->queryOne("SELECT c.id, c.post_id, c.content, COALESCE(c.display_name_override, u.name) as author_name, p.content as post_content, (SELECT COUNT(*) FROM comments c2 WHERE c2.parent_id = c.id) as reply_count FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND (c.fake_member_id IS NULL OR c.fake_member_id != ?) AND c.id NOT IN (SELECT parent_id FROM comments WHERE fake_member_id = ? AND parent_id IS NOT NULL) HAVING reply_count < ? ORDER BY RAND() LIMIT 1", [$wid, $m->id, $m->id, self::MAX_REPLIES_PER_THREAD]); if (!$target) return $this->commentOnPost($wid, $m); $maxC = $this->maxCommentsForPost((int)$target->post_id); $pc = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$target->post_id]); if (($pc->comments_count ?? 0) >= $maxC) return 0; $len = $this->randomLength('reply'); $sys = $this->buildPersonaPrompt($m) . "\n\nAntworte auf diesen Kommentar.\nSTIL: " . $this->getReplyInstruction($m) . "\nLAENGE: {$len}" . $this->humanizeRule() . $this->maybePromoHint() . "\nBEISPIELE fuer echte Menschen: 'ja genau', 'seh ich anders ehrlich gesagt', 'haha ja', 'krass dass du das sagst', 'stimmt eigentlich'\nREGELN: Duzen. DIREKT. KEIN 'Danke fuer deinen Kommentar'. NUR Antwort. Keine runden Saetze."; $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching'); $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$target->author_name}: \"{$target->content}\"\n\nDeine Antwort:"]], $model, $wid, 0.95, 100); $reply = trim($r['content'] ?? ''); if (empty($reply)) return 0; return $this->insertComment($wid, $m, $target->post_id, $target->id, $reply); }

    /** v4.4: enforceCharLimit vor INSERT */
    private function insertComment(int $wid, object $m, int $postId, ?int $parentId, string $content): int
    { $adminId = $this->getAdminId($wid); if (!$adminId) return 0; $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $m->id]); if ($dup) return 0; $content = self::enforceCharLimit($content); $commentId = $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$postId, $adminId, $parentId, $content, $m->id, $m->display_name, $m->avatar_url]); $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]); $this->logActivity($wid, $m->id, 'comment', $postId, $content); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); $this->maybeQueueCoachReply($wid, $postId, $commentId, $adminId, $content); try { (new CommentNotificationService())->notify($postId, $commentId, $m->display_name, $adminId, $m->id); } catch (\Throwable $e) {} return 1; }

    /** v4.4: Harte Zeichenbegrenzung fuer alle Kommentare */
    private static function enforceCharLimit(string $text): string
    {
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= self::MAX_COMMENT_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_COMMENT_CHARS);
        $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $lastDot > 40 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
    }

    private function maybeQueueCoachReply(int $wid, int $postId, int $commentId, int $adminId, string $ct): void
    { try { $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$wid]); if (!$cfg || !$cfg->enabled || $cfg->auto_reply_mode === 'off') return; $post = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$postId]); $maxC = $this->maxCommentsForPost($postId); $cc = (int)($post->comments_count ?? 0); $hasQ = str_contains($ct, '?') || preg_match('/\b(wie|was|warum|wann|wo|wer|welche|kennt|hat jemand|weiss jemand|tipps|empfehl|hilfe|rat)\b/i', $ct); if ($hasQ) { if ($cc > $maxC + 1) return; } else { if ($cc >= $maxC) return; if (rand(1, 100) > 50) return; } $td = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$wid]); if (($td->cnt ?? 0) >= (int)($cfg->max_comments_per_day ?? 15)) return; $delay = $hasQ ? rand(3, 12) : rand(8, 30); $this->db->insert("INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, ?, ?, ?, 'fake_member', 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())", [$wid, $commentId, $postId, $adminId, $delay]); } catch (\Throwable $e) {} }

    private function getCommentInstruction(object $m): string { return match ($m->persona_type) { 'motivator' => 'Ermutige oder teile Erfahrung.', 'questioner' => 'Stelle eine Folgefrage.', 'expert' => 'Gib einen konkreten Tipp.', 'newbie' => 'Zeig Begeisterung.', 'storyteller' => '"Bei mir war das so..."', 'challenger' => 'Alternative Perspektive.', default => 'Ehrliche Reaktion.' }; }
    private function getReplyInstruction(object $m): string { return match ($m->persona_type) { 'motivator' => 'Bestaetige kurz.', 'questioner' => 'Hake nach.', 'expert' => 'Ergaenze Tipp.', 'newbie' => 'Dankbar.', 'storyteller' => 'Eigene Erfahrung.', 'challenger' => 'Gegengedanke.', default => 'Natuerlich.' }; }

    private function createPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? AND fake_member_id = ? ORDER BY created_at DESC LIMIT 5", [$wid, $m->id]);
        $avoid = !empty($recent) ? "\nNICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recent)) : '';
        $len = $this->randomLength('post'); $emoji = $this->randomEmojiRule();
        $sys = $this->buildPersonaPrompt($m) . "\nTON: " . ($cfg->autopost_tone ?? 'locker') . "\nTHEMEN: " . ($cfg->autopost_topics ?? '') . $avoid . "\nSTIL: " . $this->getPostInstruction($m) . "\nLAENGE: {$len}\nEMOJIS: {$emoji}" . $this->humanizeRule() . $this->maybePromoHint() . "\nREGELN: Authentisch. Duzen. KONKRET. NUR Post-Text. Keine perfekten Coach-Texte.";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe einen Community-Post.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? '');
        if (empty($content)) return 0;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $mediaUrl = null; $mediaType = 'none';
        try { $img = (new FakeMemberImageService())->maybeGenerateImage($wid, $content, $m); if ($img) { $mediaUrl = $img['media_url']; $mediaType = $img['media_type']; } } catch (\Throwable $e) { error_log("[FM] image: " . $e->getMessage()); }
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())", [$wid, $adminId, $content, $mediaUrl, $mediaType, $m->id, $m->display_name, $m->avatar_url]);
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        if ($mediaUrl) error_log("[FM] Post #{$postId} by {$m->display_name} with KI image: {$mediaUrl}");
        return 1;
    }

    private function getPostInstruction(object $m): string { $all = ['Teile einen konkreten Erfolg', 'Beschreibe einen Aha-Moment', 'Stelle eine echte Frage', 'Gib einen Tipp mit Beispiel', 'Erzaehle persoenliche Geschichte', 'Hinterfrage eine Meinung', 'Fordere die Community heraus', 'Frage nach Erfahrungen anderer', 'Berichte von einem Rueckschlag', 'Gib eine Mini-Anleitung']; return $all[array_rand($all)]; }

    /** v4.5: Erweiterte Humanisierung mit Tippfehler-Option und Sprachvarianz */
    private function humanizeRule(): string {
        $styles = [
            "\nSPRACHE: WhatsApp-Stil. Kein Punkt am Satzende. Sehr direkt.",
            "\nSPRACHE: Abkuerzungen benutzen: 'hab', 'gibts', 'ne', 'n bisschen', 'find ich'.",
            "\nSPRACHE: Jugendslang: mega, krass, nice, voll, echt mal.",
            "\nSPRACHE: Extrem kurz. Wie eine schnelle Reaktion beim Handy-Scrollen.",
            "\nSPRACHE: Unvollstaendiger Satz okay. Kein Subjekt noetig.",
            "\nSPRACHE: Kleinschreibung am Satzanfang erlaubt. Wirkt authentischer.",
            '',
            '',
        ];
        $imperfections = [
            "\nIMPERFEKTION: Ein einzelner Tippfehler einbauen (z.B. 'dan' statt 'dann', 'abr' statt 'aber').",
            "\nIMPERFEKTION: Satz ohne abschliessenden Punkt lassen.",
            "\nIMPERFEKTION: Gedanken mittendrin mit '...' abbrechen.",
            '',
            '',
            '',
        ];
        $s = $styles[array_rand($styles)];
        $i = (rand(1, 100) <= 20) ? $imperfections[array_rand($imperfections)] : '';
        return $s . $i;
    }

    private function randomLength(string $type): string { if ($type === 'reply') { $r = rand(1, 10); if ($r <= 5) return 'MAXIMAL 3-6 Worte.'; if ($r <= 8) return '1 Satz, max 10 Worte.'; return '1-2 Saetze.'; } if ($type === 'comment') { $r = rand(1, 10); if ($r <= 4) return 'MAXIMAL 5-10 Worte.'; if ($r <= 7) return '1 Satz, max 15 Worte.'; return '1-2 Saetze.'; } return ['1-2 Saetze.', '2-3 Saetze.', '3-5 Saetze.', '5-8 Saetze.'][rand(0, 3)]; }
    private function randomEmojiRule(): string { return ['KEINE Emojis.', 'Max 1 Emoji.', '1-2 Emojis.', '2-3 Emojis.'][rand(0, 3)]; }
    private function addReaction(int $wid, object $m): int { $adminId = $this->getAdminId($wid); if (!$adminId) return 0; $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]); if (!$post) return 0; $types = ['like', 'fire', 'clap', 'lightbulb', 'target']; $this->db->insert("INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, ?, NOW())", [$post->id, $adminId, $types[array_rand($types)]]); $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]); $this->logActivity($wid, $m->id, 'reaction', $post->id); $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]); return 1; }
    private function pickAction(int $wid, object $m): string { $weights = match ($m->persona_type) { 'motivator' => ['post' => 25, 'comment' => 55, 'reaction' => 20], 'questioner' => ['post' => 35, 'comment' => 45, 'reaction' => 20], 'expert' => ['post' => 30, 'comment' => 50, 'reaction' => 20], 'newbie' => ['post' => 15, 'comment' => 35, 'reaction' => 50], 'storyteller' => ['post' => 40, 'comment' => 40, 'reaction' => 20], 'challenger' => ['post' => 20, 'comment' => 55, 'reaction' => 25], default => ['post' => 25, 'comment' => 45, 'reaction' => 30] }; $r = rand(1, 100); $acc = 0; foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; } return 'comment'; }

    /** v4.5: Imperfektions-Hinweise fuer menschlicheres Schreiben */
    private function buildPersonaPrompt(object $m): string {
        $persona = match ($m->persona_type) {
            'motivator'   => 'Du motivierst andere ehrlich.',
            'questioner'  => 'Du stellst durchdachte Fragen.',
            'expert'      => 'Du teilst Fachwissen konkret.',
            'newbie'      => 'Du bist neu und enthusiastisch.',
            'storyteller' => 'Du erzaehlst persoenliche Geschichten.',
            'challenger'  => 'Du hinterfragst respektvoll.',
            default       => 'Du bist ein aktives Community-Mitglied.',
        };
        $style = $m->writing_style ?? '';
        $impOptions = [
            'Schreib wie jemand der nebenbei auf dem Handy tippt. Keine perfekten Saetze.',
            'Keine runden Formulierungen. Direkt und manchmal abgehackt wie im echten Chat.',
            'Manchmal Satz ohne Verb. Manchmal kein Punkt am Ende. Wirkt echter.',
            'Kein geleckter Schreibstil. Eher spontan und ungeschliffen.',
        ];
        $imp = $impOptions[array_rand($impOptions)];
        return "Du bist {$m->display_name}, ein ECHTES Community-Mitglied.\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}"
            . (!empty($style) ? "\nSCHREIBSTIL: {$style}" : '')
            . "\nMENSCHLICH: {$imp}"
            . "\nWICHTIG: Echter Mensch. Keine Floskeln. Kein 'Hey [Name]!' am Anfang. Kein 'Danke fuers Teilen'. Kein 'Toller Beitrag'.";
    }

    private function findIntroSpace(int $wid): ?int { $spaces = $this->db->query("SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active'", [$wid]); if (empty($spaces)) return null; foreach ($spaces as $s) { $h = mb_strtolower(($s->name ?? '') . ' ' . ($s->description ?? '')); foreach (self::INTRO_KEYWORDS as $kw) { if (str_contains($h, $kw)) return (int)$s->id; } } return null; }
    private function buildIntroPrompt(object $m, ?string $tone, ?string $spaceName): string { $persona = $this->buildPersonaPrompt($m); $task = ["Vorstellungs-Post: wer du bist, was du machst.", "Erzaehle ueber dich und stelle eine Frage.", "Stelle dich kreativ vor."][rand(0, 2)]; $styles = match ($m->persona_type) { 'motivator' => 'Enthusiastisch.', 'questioner' => 'Frage am Ende.', 'expert' => 'Bescheiden.', 'newbie' => 'Begeistert.', 'storyteller' => 'Geschichte.', 'challenger' => 'Provokant.', default => 'Authentisch.' }; $len = $this->randomLength('post'); $emoji = $this->randomEmojiRule(); $spaceHint = $spaceName ? "KATEGORIE: \"{$spaceName}\"." : ''; return "{$persona}\nTON: " . ($tone ?? 'locker') . "\n{$spaceHint}\nAUFGABE: {$task}\nSTIL: {$styles}\nLAENGE: {$len}\nEMOJIS: {$emoji}" . $this->humanizeRule() . $this->maybePromoHint() . "\nREGELN: Duzen. KREATIV. NUR Post-Text."; }
    private function autoRetireGradual(int $wid, int $threshold, int $minActive): array { $result = ['retired' => 0, 'fading' => 0]; $real = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]); if ((int)($real->c ?? 0) < $threshold) return $result; $tr = min(2, max(0, (int)(((int)$real->c - $threshold) / 5))); if ($tr <= 0) return $result; $ac = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]); $can = max(0, (int)($ac->c ?? 0) - $minActive); if ($can <= 0) return $result; $tr = min($tr, $can); $low = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'low' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]); foreach ($low as $fm) { $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]); $result['retired']++; $tr--; } if ($tr > 0) { $med = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'medium' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $tr]); foreach ($med as $fm) { $this->db->execute("UPDATE fake_community_members SET activity_level = 'low' WHERE id = ?", [$fm->id]); $result['fading']++; } } return $result; }
    private function logActivity(int $wid, int $fmId, string $type, ?int $postId = null, ?string $content = null): void { $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $fmId, $type, $postId, $content ? mb_substr($content, 0, 200) : null]); }
    private function getAdminId(int $wid): ?int { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

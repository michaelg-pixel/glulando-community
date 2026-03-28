<?php
/**
 * glulando.de — FakeMemberCronService v2.8
 * v2.8: Deep conversation — reply to comments, emotional/expert personas, thread context
 * v2.7: Minutely mode — natural random timestamps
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

            $newMembers = array_filter($members, fn($m) => empty($m->last_activity_at));
            if (!empty($newMembers)) {
                $m = $newMembers[array_rand($newMembers)];
                try { $ok = $this->createPost($wid, $m); $stats['posts'] += $ok; $stats['seeded'] += $ok; } catch (\Throwable $e) { error_log("[FakeMember] seed: " . $e->getMessage()); }
                return $stats;
            }

            $eligible = array_filter($members, fn($m) => $this->isInTimeWindow($m, $hour));
            if (empty($eligible)) continue;
            $picked = null;
            $candidates = array_values($eligible);
            shuffle($candidates);
            foreach ($candidates as $m) {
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

    public function runHourlyMaintenance(): array
    {
        $stats = ['retired' => 0, 'fading' => 0];
        $configs = $this->db->query("SELECT webapp_id, fake_members_retire_threshold, fake_members_min_active FROM community_ai_config WHERE fake_members_enabled = 1 AND fake_members_auto_retire = 1");
        if (empty($configs)) return $stats;
        foreach ($configs as $cfg) {
            $r = $this->autoRetireGradual((int)$cfg->webapp_id, (int)($cfg->fake_members_retire_threshold ?: 10), (int)($cfg->fake_members_min_active ?? 5));
            $stats['retired'] += $r['retired']; $stats['fading'] += $r['fading'];
        }
        return $stats;
    }

    private function isInTimeWindow(object $m, int $hour): bool
    {
        return match ($m->preferred_time) { 'morning' => $hour >= 7 && $hour <= 11, 'afternoon' => $hour >= 12 && $hour <= 17, 'evening' => $hour >= 18 && $hour <= 22, default => $hour >= 7 && $hour <= 22 };
    }

    // ════════════════════════════════════════════════
    // COMMENT v2.8 — Deep conversation with thread context
    // ════════════════════════════════════════════════

    private function createComment(int $wid, object $m): int
    {
        // 50% chance: reply to existing comment, 50%: comment on post
        $replyToComment = rand(1, 100) <= 50;

        if ($replyToComment) {
            return $this->replyToExistingComment($wid, $m);
        }
        return $this->commentOnPost($wid, $m);
    }

    private function commentOnPost(int $wid, object $m): int
    {
        $post = $this->db->queryOne(
            "SELECT id, content, display_name_override FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND (fake_member_id IS NULL OR fake_member_id != ?) ORDER BY RAND() LIMIT 1",
            [$wid, $m->id]
        );
        if (!$post) return 0;
        if ($this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?", [$post->id, $m->id])) return 0;

        // Load existing comments for context
        $existing = $this->db->query(
            "SELECT COALESCE(display_name_override, 'Jemand') as name, content FROM comments WHERE post_id = ? ORDER BY created_at ASC LIMIT 8",
            [$post->id]
        );
        $thread = '';
        if (!empty($existing)) {
            $thread = "\n\nBEREITS GESCHRIEBEN (beziehe dich darauf oder ergaenze):\n";
            foreach ($existing as $c) $thread .= "- {$c->name}: \"" . mb_substr($c->content, 0, 80) . "\"\n";
        }

        $commentStyle = $this->getCommentInstruction($m);
        $sys = $this->buildPersonaPrompt($m) . "\n\nKommentiere diesen Post." . $thread .
            "\nDEIN STIL: {$commentStyle}" .
            "\nREGELN: 1-4 Saetze. Duzen. Kein 'Toller Post!' oder 'Super Beitrag!'. Sei INHALTLICH. Beziehe dich auf KONKRETE Punkte. NUR Kommentar-Text.";

        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post von " . ($post->display_name_override ?? 'Coach') . ":\n\"{$post->content}\"\n\nDein Kommentar:"]], $model, $wid, 0.95);
        $comment = trim($r['content'] ?? ''); if (empty($comment)) return 0;

        return $this->insertComment($wid, $m, $post->id, null, $comment);
    }

    private function replyToExistingComment(int $wid, object $m): int
    {
        // Find a comment to reply to (not own, recent, no reply from this member yet)
        $target = $this->db->queryOne(
            "SELECT c.id, c.post_id, c.content, COALESCE(c.display_name_override, u.name) as author_name, p.content as post_content
             FROM comments c
             JOIN users u ON u.id = c.user_id
             JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY)
               AND (c.fake_member_id IS NULL OR c.fake_member_id != ?)
               AND c.id NOT IN (SELECT parent_id FROM comments WHERE fake_member_id = ? AND parent_id IS NOT NULL)
             ORDER BY RAND() LIMIT 1",
            [$wid, $m->id, $m->id]
        );
        if (!$target) return $this->commentOnPost($wid, $m);

        $commentStyle = $this->getReplyInstruction($m);
        $sys = $this->buildPersonaPrompt($m) .
            "\n\nAntworte auf diesen Kommentar in einer Community-Diskussion." .
            "\nDEIN STIL: {$commentStyle}" .
            "\nREGELN: 1-3 Saetze. Duzen. Sprich die Person DIREKT an. Sei persoenlich. Beziehe dich INHALTLICH auf das Gesagte. Kein generisches Lob. NUR Antwort-Text.";

        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $ctx = "POST: \"" . mb_substr($target->post_content, 0, 150) . "\"\n\n{$target->author_name} schrieb:\n\"{$target->content}\"\n\nDeine Antwort an {$target->author_name}:";
        $r = $ai->chat($sys, [['role' => 'user', 'content' => $ctx]], $model, $wid, 0.95);
        $reply = trim($r['content'] ?? ''); if (empty($reply)) return 0;

        return $this->insertComment($wid, $m, $target->post_id, $target->id, $reply);
    }

    private function insertComment(int $wid, object $m, int $postId, ?int $parentId, string $content): int
    {
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $commentId = $this->db->insert(
            "INSERT INTO comments (webapp_id, post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $postId, $adminId, $parentId, $content, $m->id, $m->display_name, $m->avatar_url]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$postId]);
        $this->logActivity($wid, $m->id, 'comment', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        $this->queueCoachReply($wid, $postId, $commentId, $adminId);
        return 1;
    }

    /** v2.8: Persona-specific comment behavior */
    private function getCommentInstruction(object $m): string
    {
        return match ($m->persona_type) {
            'motivator' => 'Teile eine EIGENE Erfahrung die zum Thema passt. Ermutige den Autor. Zeige echte Begeisterung mit einem konkreten Detail.',
            'questioner' => 'Stelle eine TIEFGEHENDE Folgefrage. Hake bei einem spezifischen Punkt nach. Zeige echte Neugier. Frage "Wie genau...", "Was passiert wenn...", "Hast du schon mal...".',
            'expert' => 'Ergaenze einen KONKRETEN Tipp, eine Methode oder ein Tool. Teile Fachwissen das den Post erweitert. Nenne ein Beispiel aus deiner Erfahrung.',
            'newbie' => 'Zeige ehrliche Begeisterung. Frage nach einer KONKRETEN Anleitung oder einem naechsten Schritt. "Das klingt super, aber wie fange ich damit an?" oder teile deine erste Erfahrung.',
            'storyteller' => 'Erzaehle eine KURZE persoenliche Geschichte die zum Thema passt. "Bei mir war das so..." oder "Das erinnert mich an...". Emotional und authentisch.',
            'challenger' => 'Hinterfrage KONSTRUKTIV einen Aspekt. "Aber was ist mit...?", "Ich sehe das etwas anders weil...". Biete eine alternative Perspektive an. Respektvoll provokant.',
            default => 'Teile deine ehrliche Meinung mit einem konkreten Bezug zum Post.'
        };
    }

    /** v2.8: Persona-specific reply behavior */
    private function getReplyInstruction(object $m): string
    {
        return match ($m->persona_type) {
            'motivator' => 'Bestaetige die Erfahrung und teile eine aehnliche eigene. Baue auf dem Gesagten auf.',
            'questioner' => 'Hake bei einem Detail nach. "Und wie hat sich das dann entwickelt?", "Was wuerdest du anders machen?"',
            'expert' => 'Ergaenze praktisches Wissen. "Dazu passt auch...", "Ein guter Ansatz waere...". Gib einen konkreten Tipp.',
            'newbie' => 'Zeige Dankbarkeit fuer den Hinweis. Frage nach mehr Details. "Oh cool, das wusste ich nicht! Kannst du mir mehr dazu sagen?"',
            'storyteller' => 'Knuepfe mit einer eigenen Erfahrung an. "So aehnlich ging es mir auch als...", mach es persoenlich.',
            'challenger' => 'Bringe einen Gegengedanken oder eine Ergaenzung. "Stimmt, aber man muss auch bedenken dass...". Respektvoll.',
            default => 'Antworte natuerlich und beziehe dich direkt auf das Gesagte.'
        };
    }

    // ════════════════════════════════════════════════
    // POST
    // ════════════════════════════════════════════════

    private function createPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $isFirst = empty($m->last_activity_at);
        $spaceId = null; $sys = '';
        if ($isFirst) {
            $introSpaceId = $this->findIntroSpace($wid);
            if ($introSpaceId) { $space = $this->db->queryOne("SELECT name FROM community_spaces WHERE id = ?", [$introSpaceId]); $sys = $this->buildIntroPrompt($m, $cfg->autopost_tone ?? null, $space->name ?? null); $spaceId = $introSpaceId; }
            else { $sys = $this->buildIntroPrompt($m, $cfg->autopost_tone ?? null, null); }
        } else {
            $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? AND fake_member_id = ? ORDER BY created_at DESC LIMIT 5", [$wid, $m->id]);
            $avoid = !empty($recent) ? "\nLETZTE POSTS (NICHT wiederholen!):\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recent)) : '';
            $postStyle = $this->getPostInstruction($m);
            $sys = $this->buildPersonaPrompt($m) . "\nTON: " . ($cfg->autopost_tone ?? 'locker') . "\nTHEMEN: " . ($cfg->autopost_topics ?? '') . $avoid .
                "\nDEIN STIL: {$postStyle}" .
                "\n\nREGELN: 2-5 Saetze, authentisch, Duzen. 0-2 Emojis. Kein generischer Motivationspost. Sei KONKRET und PERSOENLICH. NUR Post-Text.";
        }
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => $isFirst ? 'Stelle dich der Community vor.' : 'Schreibe einen Community-Post.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? ''); if (empty($content)) return 0;
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW())", [$wid, $adminId, $content, $spaceId, $m->id, $m->display_name, $m->avatar_url]);
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    /** v2.8: Persona-specific post styles */
    private function getPostInstruction(object $m): string
    {
        $types = match ($m->persona_type) {
            'motivator' => ['Teile einen KONKRETEN Erfolg oder Durchbruch', 'Beschreibe einen Aha-Moment', 'Ermutige andere mit einer realen Erfahrung'],
            'questioner' => ['Stelle eine ECHTE Frage die dich beschaeftigt', 'Frage nach Erfahrungen der Community zu einem Thema', 'Starte eine Diskussion mit "Was denkt ihr ueber..."'],
            'expert' => ['Teile einen KONKRETEN Tipp mit Schritt-fuer-Schritt', 'Erklaere ein Konzept mit einem Beispiel', 'Gib eine Mini-Anleitung die sofort umsetzbar ist'],
            'newbie' => ['Teile deine erste Erfahrung mit dem Thema', 'Frage nach Hilfe bei einem konkreten Problem', 'Berichte von einem kleinen Fortschritt'],
            'storyteller' => ['Erzaehle eine persoenliche Geschichte mit Lektion', 'Beschreibe einen Rueckschlag und was du gelernt hast', 'Teile einen Behind-the-Scenes-Moment'],
            'challenger' => ['Hinterfrage eine gaengige Meinung', 'Stelle eine kontroverse These auf', 'Fordere die Community zu etwas heraus'],
            default => ['Teile etwas Interessantes aus deinem Alltag']
        };
        return $types[array_rand($types)];
    }

    // ════════════════════════════════════════════════
    // HELPERS
    // ════════════════════════════════════════════════

    private function queueCoachReply(int $wid, int $postId, int $commentId, int $adminId): void
    {
        try {
            $cfg = $this->db->queryOne("SELECT enabled, auto_reply_mode, max_comments_per_day FROM community_ai_config WHERE webapp_id = ?", [$wid]);
            if (!$cfg || !$cfg->enabled || $cfg->auto_reply_mode === 'off') return;
            $todayCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comment_auto_reply_queue WHERE webapp_id = ? AND DATE(created_at) = CURDATE() AND status IN ('done','pending','processing')", [$wid]);
            if (($todayCount->cnt ?? 0) >= (int)($cfg->max_comments_per_day ?? 10)) return;
            $delay = rand(3, 15);
            $this->db->insert("INSERT INTO comment_auto_reply_queue (webapp_id, comment_id, post_id, user_id, trigger_reason, source_type, status, process_after, created_at) VALUES (?, ?, ?, ?, 'fake_member', 'comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())", [$wid, $commentId, $postId, $adminId, $delay]);
        } catch (\Throwable $e) { error_log("[FakeMember] queueCoachReply: " . $e->getMessage()); }
    }

    private function addReaction(int $wid, object $m): int
    {
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]);
        if (!$post) return 0;
        $types = ['like', 'fire', 'clap', 'lightbulb', 'target'];
        $type = $types[array_rand($types)];
        $this->db->insert("INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, ?, NOW())", [$post->id, $adminId, $type]);
        $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'reaction', $post->id);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    private function pickAction(int $wid, object $m): string
    {
        $weights = match ($m->persona_type) { 'motivator' => ['post' => 25, 'comment' => 55, 'reaction' => 20], 'questioner' => ['post' => 35, 'comment' => 45, 'reaction' => 20], 'expert' => ['post' => 30, 'comment' => 50, 'reaction' => 20], 'newbie' => ['post' => 15, 'comment' => 35, 'reaction' => 50], 'storyteller' => ['post' => 40, 'comment' => 40, 'reaction' => 20], 'challenger' => ['post' => 20, 'comment' => 55, 'reaction' => 25], default => ['post' => 25, 'comment' => 45, 'reaction' => 30] };
        $postCount = $this->db->queryOne("SELECT COUNT(*) as c FROM posts WHERE webapp_id = ?", [$wid]);
        if ((int)($postCount->c ?? 0) < 3) return 'post';
        $r = rand(1, 100); $acc = 0;
        foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; }
        return 'comment';
    }

    private function buildPersonaPrompt(object $m): string
    {
        $persona = match ($m->persona_type) { 'motivator' => 'Du motivierst andere, teilst eigene Erfolge und Rueckschlaege ehrlich.', 'questioner' => 'Du stellst durchdachte Fragen, bist wissbegierig und hinterfragst.', 'expert' => 'Du teilst Fachwissen mit konkreten Beispielen und Anleitungen.', 'newbie' => 'Du bist neu, lernbegierig, manchmal unsicher aber immer enthusiastisch.', 'storyteller' => 'Du erzaehlst persoenliche Geschichten, bist emotional und authentisch.', 'challenger' => 'Du denkst anders, hinterfragst Status Quo, bist respektvoll provokant.', default => 'Du bist ein aktives, engagiertes Community-Mitglied.' };
        $style = $m->writing_style ?? '';
        return "Du bist {$m->display_name}, ein ECHTES Community-Mitglied (kein Bot!).\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}" . (!empty($style) ? "\nSCHREIBSTIL (halte dich strikt daran): {$style}" : '') . "\nWICHTIG: Schreibe wie ein echter Mensch. Keine Floskeln, kein Marketing-Sprech. Persoenlich, konkret, authentisch.";
    }

    private function findIntroSpace(int $wid): ?int
    {
        $spaces = $this->db->query("SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active'", [$wid]);
        if (empty($spaces)) return null;
        foreach ($spaces as $s) { $h = mb_strtolower(($s->name ?? '') . ' ' . ($s->description ?? '')); foreach (self::INTRO_KEYWORDS as $kw) { if (str_contains($h, $kw)) return (int)$s->id; } }
        return null;
    }

    private function buildIntroPrompt(object $m, ?string $tone, ?string $spaceName): string
    {
        $persona = $this->buildPersonaPrompt($m);
        $examples = ["Schreibe einen Vorstellungs-Post als waerst du neu in dieser Community.", "Erzaehle wer du bist, was du machst, welche Interessen du hast und warum du hier bist.", "Variiere den Aufbau — nicht jeder stellt sich gleich vor."];
        $styles = match ($m->persona_type) { 'motivator' => 'Starte enthusiastisch, teile was dich antreibt.', 'questioner' => 'Stelle am Ende eine Frage an die Community.', 'expert' => 'Erwaehne deine Erfahrung, aber bleib bescheiden.', 'newbie' => 'Zeige Begeisterung, dass du hier bist. Sag was du lernen willst.', 'storyteller' => 'Erzaehle eine kleine persoenliche Geschichte dazu.', 'challenger' => 'Sei direkt und selbstbewusst, stelle eine provokante Frage.', default => 'Sei authentisch und locker.' };
        $spaceHint = $spaceName ? "KATEGORIE: \"{$spaceName}\" — dein Post erscheint dort." : '';
        return "{$persona}\nTON: " . ($tone ?? 'locker, authentisch') . "\n{$spaceHint}\nAUFGABE: {$examples[array_rand($examples)]}\nSTIL: {$styles}\n\nREGELN: 3-6 Saetze. Duzen. Persoenlich, nicht generisch. Kein 'Hallo zusammen, ich bin XY und freue mich hier zu sein' — sei KREATIV und EINZIGARTIG. 1-2 Emojis max. NUR Post-Text.";
    }

    private function autoRetireGradual(int $wid, int $threshold, int $minActive): array
    {
        $result = ['retired' => 0, 'fading' => 0];
        $real = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]);
        if ((int)($real->c ?? 0) < $threshold) return $result;
        $targetRetire = min(2, max(0, (int)(((int)$real->c - $threshold) / 5)));
        if ($targetRetire <= 0) return $result;
        $activeCount = $this->db->queryOne("SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
        $canRetire = max(0, (int)($activeCount->c ?? 0) - $minActive);
        if ($canRetire <= 0) return $result;
        $targetRetire = min($targetRetire, $canRetire);
        $low = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'low' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $targetRetire]);
        foreach ($low as $fm) { $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]); $result['retired']++; $targetRetire--; }
        if ($targetRetire > 0) { $med = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'medium' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $targetRetire]); foreach ($med as $fm) { $this->db->execute("UPDATE fake_community_members SET activity_level = 'low' WHERE id = ?", [$fm->id]); $result['fading']++; $targetRetire--; } }
        if ($targetRetire > 0) { $high = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'high' ORDER BY last_activity_at ASC LIMIT ?", [$wid, $targetRetire]); foreach ($high as $fm) { $this->db->execute("UPDATE fake_community_members SET activity_level = 'medium' WHERE id = ?", [$fm->id]); $result['fading']++; } }
        return $result;
    }

    private function logActivity(int $wid, int $fmId, string $type, ?int $postId = null, ?string $content = null): void
    { $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $fmId, $type, $postId, $content ? mb_substr($content, 0, 200) : null]); }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

<?php
/**
 * glulando.de — SpaceSeedingService v1.2
 * v1.2: Hoehere Frequenz (60% statt 15%), bevorzugt leere Spaces, matched Member-Interessen mit Space-Thema
 * v1.1: Bugfix — nur free/drip Spaces seeden, post_id in activity log, null-safe description
 * v1.0: Initial — Fake Members + KI-Agent posten/kommentieren in Spaces
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceSeedingService
{
    private Database $db;
    private const MAX_COMMENT_CHARS = 200;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0];
        // v1.2: 60% Wahrscheinlichkeit statt 15%
        if (rand(1, 100) > 60) return $stats;

        $configs = $this->db->query(
            "SELECT c.webapp_id FROM community_ai_config c
             WHERE c.fake_members_enabled = 1
             AND EXISTS (SELECT 1 FROM community_spaces s WHERE s.webapp_id = c.webapp_id AND s.status = 'active' AND s.is_archived = 0 AND s.access_type IN ('free','drip'))"
        );
        if (empty($configs)) return $stats;

        $cfg = $configs[array_rand($configs)];
        $wid = (int)$cfg->webapp_id;

        $spaces = $this->db->query(
            "SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active' AND is_archived = 0 AND access_type IN ('free','drip')",
            [$wid]
        );
        if (empty($spaces)) return $stats;

        // v1.2: Bevorzugt Spaces mit weniger Posts (ausgewogenere Verteilung)
        $space = $this->pickSmartSpace($wid, $spaces);

        if (rand(1, 100) <= 65) {
            $stats['posts'] += $this->createSpacePost($wid, $space);
        } else {
            $stats['comments'] += $this->createSpaceComment($wid, $space);
        }

        return $stats;
    }

    /**
     * v1.2: Intelligente Space-Auswahl — Spaces mit weniger Posts werden bevorzugt
     */
    private function pickSmartSpace(int $wid, array $spaces): object
    {
        $weighted = [];
        foreach ($spaces as $s) {
            $cnt = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM posts WHERE space_id = ? AND webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
                [$s->id, $wid]
            );
            $postCount = (int)($cnt->c ?? 0);
            // Weniger Posts = hoehere Gewichtung (max 10, min 1)
            $weight = max(1, 10 - $postCount);
            for ($i = 0; $i < $weight; $i++) $weighted[] = $s;
        }
        return $weighted[array_rand($weighted)];
    }

    private function createSpacePost(int $wid, object $space): int
    {
        $useCoach = rand(1, 100) <= 30;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $recent = $this->db->queryOne(
            "SELECT id FROM posts WHERE webapp_id = ? AND space_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 2 HOUR) LIMIT 1",
            [$wid, $space->id]
        );
        if ($recent) return 0;

        $cfg = $this->db->queryOne("SELECT autopost_tone, autopost_topics FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $tone = $cfg->autopost_tone ?? 'locker, motivierend';
        $topics = $cfg->autopost_topics ?? '';

        if ($useCoach) {
            return $this->coachSpacePost($wid, $adminId, $space, $tone, $topics);
        }

        // v1.2: Member-Interessen mit Space-Thema matchen
        $member = $this->pickMatchingMember($wid, $space);
        if (!$member) $member = $this->pickFakeMember($wid);
        if (!$member) return 0;

        return $this->fakeMemberSpacePost($wid, $adminId, $member, $space, $tone, $topics);
    }

    /**
     * v1.2: Versuche Member zu finden dessen Interessen zum Space passen
     */
    private function pickMatchingMember(int $wid, object $space): ?object
    {
        $spaceText = mb_strtolower(($space->name ?? '') . ' ' . ($space->description ?? ''));
        $members = $this->db->query(
            "SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1
             AND (last_activity_at IS NULL OR last_activity_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE))
             ORDER BY RAND() LIMIT 10",
            [$wid]
        );
        if (empty($members)) return null;

        $hour = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H');
        $best = null;
        $bestScore = 0;

        foreach ($members as $m) {
            $ok = match ($m->preferred_time ?? 'mixed') {
                'morning' => $hour >= 7 && $hour <= 11,
                'afternoon' => $hour >= 12 && $hour <= 17,
                'evening' => $hour >= 18 && $hour <= 22,
                default => $hour >= 7 && $hour <= 22
            };
            if (!$ok) continue;

            $score = 1;
            $interests = mb_strtolower($m->interests ?? '');
            $bio = mb_strtolower($m->bio ?? '');
            // Einfaches Keyword-Matching
            $keywords = array_filter(explode(',', $interests));
            foreach ($keywords as $kw) {
                $kw = trim($kw);
                if ($kw && str_contains($spaceText, $kw)) $score += 3;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $m;
            }
        }
        return $best;
    }

    private function spaceLabel(object $space): string
    {
        $desc = trim($space->description ?? '');
        return $desc ? "\"{$space->name}\" — {$desc}" : "\"{$space->name}\"";
    }

    private function recentAvoid(int $wid, int $spaceId): string
    {
        $recentPosts = $this->db->query(
            "SELECT content FROM posts WHERE webapp_id = ? AND space_id = ? ORDER BY created_at DESC LIMIT 5",
            [$wid, $spaceId]
        );
        if (empty($recentPosts)) return '';
        return "\nNICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recentPosts));
    }

    private function coachSpacePost(int $wid, int $adminId, object $space, string $tone, string $topics): int
    {
        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
        $coach = $admin->first_name ?: ($admin->name ?: 'Coach');
        $avoid = $this->recentAvoid($wid, (int)$space->id);
        $label = $this->spaceLabel($space);

        $sys = "Du bist {$coach}, Coach dieser Community.\n"
            . "SPACE: {$label}\nTON: {$tone}\nTHEMEN: {$topics}{$avoid}\n"
            . "AUFGABE: Schreibe einen Community-Post fuer diesen Space. Der Post MUSS thematisch zum Space passen.\n"
            . "REGELN: 3-6 Saetze. Authentisch. Duzen. 1-2 Hashtags. NUR Post-Text.";

        $content = $this->generateAi($wid, $sys, 'Neuer Space-Post.');
        if (!$content) return 0;

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, likes_count, comments_count, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
            [$wid, $adminId, $content, $space->id]
        );
        return 1;
    }

    private function fakeMemberSpacePost(int $wid, int $adminId, object $member, object $space, string $tone, string $topics): int
    {
        $avoid = $this->recentAvoid($wid, (int)$space->id);
        $label = $this->spaceLabel($space);
        $persona = $this->buildPersonaPrompt($member);

        $sys = "{$persona}\nSPACE: {$label}\n"
            . "TON: {$tone}\nTHEMEN: {$topics}{$avoid}\n"
            . "AUFGABE: Post fuer diesen Space. Der Inhalt MUSS zum Space-Thema \"{$space->name}\" passen.\n"
            . "REGELN: 2-5 Saetze. Authentisch. Duzen. NUR Post-Text. Keine perfekten Saetze.";

        $content = $this->generateAi($wid, $sys, 'Community-Post fuer Space.');
        if (!$content) return 0;

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
            [$wid, $adminId, $content, $space->id, $member->id, $member->display_name, $member->avatar_url]
        );

        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
             VALUES (?, ?, 'post', ?, ?, NOW())",
            [$wid, $member->id, $postId, mb_substr($content, 0, 200)]
        );
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$member->id]);
        return 1;
    }

    private function createSpaceComment(int $wid, object $space): int
    {
        $post = $this->db->queryOne(
            "SELECT p.id, p.content, COALESCE(p.display_name_override, u.first_name, u.name) as author
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.space_id = ? AND p.comments_count < 4
             AND p.created_at > DATE_SUB(NOW(), INTERVAL 5 DAY)
             ORDER BY RAND() LIMIT 1",
            [$wid, $space->id]
        );
        if (!$post) return 0;

        $member = $this->pickFakeMember($wid);
        if (!$member) return 0;

        $dup = $this->db->queryOne(
            "SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?",
            [$post->id, $member->id]
        );
        if ($dup) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $persona = $this->buildPersonaPrompt($member);
        $sys = "{$persona}\nSPACE: \"{$space->name}\"\n"
            . "Kommentiere diesen Post. Passend zum Space-Thema. Kurz und echt.\n"
            . "REGELN: Max 1-2 Saetze. Duzen. KEIN 'Toller Post'. NUR Kommentar-Text.";

        $content = $this->generateAi($wid, $sys, "Post von {$post->author}:\n\"{$post->content}\"\n\nDein Kommentar:", 100);
        if (!$content) return 0;
        $content = $this->enforceCharLimit($content);

        $this->db->insert(
            "INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at)
             VALUES (?, ?, NULL, ?, ?, ?, ?, NOW())",
            [$post->id, $adminId, $content, $member->id, $member->display_name, $member->avatar_url]
        );
        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
            [$post->id]
        );
        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
             VALUES (?, ?, 'comment', ?, ?, NOW())",
            [$wid, $member->id, $post->id, mb_substr($content, 0, 200)]
        );
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$member->id]);
        return 1;
    }

    private function pickFakeMember(int $wid): ?object
    {
        $hour = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H');
        $members = $this->db->query(
            "SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1
             AND (last_activity_at IS NULL OR last_activity_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE))
             ORDER BY RAND() LIMIT 5",
            [$wid]
        );
        if (empty($members)) return null;

        foreach ($members as $m) {
            $ok = match ($m->preferred_time ?? 'mixed') {
                'morning' => $hour >= 7 && $hour <= 11,
                'afternoon' => $hour >= 12 && $hour <= 17,
                'evening' => $hour >= 18 && $hour <= 22,
                default => $hour >= 7 && $hour <= 22
            };
            if ($ok) return $m;
        }
        return null;
    }

    private function buildPersonaPrompt(object $m): string
    {
        $persona = match ($m->persona_type ?? 'motivator') {
            'motivator' => 'Du motivierst andere.', 'questioner' => 'Du stellst Fragen.',
            'expert' => 'Du teilst Fachwissen.', 'newbie' => 'Du bist neu und begeistert.',
            'storyteller' => 'Du erzaehlst Geschichten.', 'challenger' => 'Du hinterfragst.',
            default => 'Du bist ein Community-Mitglied.'
        };
        return "Du bist {$m->display_name}, echtes Community-Mitglied.\nPERSONA: {$persona}\nBIO: " . ($m->bio ?? '') . "\nINTERESSEN: " . ($m->interests ?? '')
            . (!empty($m->writing_style) ? "\nSTIL: {$m->writing_style}" : '')
            . "\nMENSCHLICH: Kurz, echt, kein Coach-Stil. Kein 'Danke fuers Teilen'.";
    }

    private function generateAi(int $wid, string $sys, string $userMsg, int $maxTokens = 250): ?string
    {
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $userMsg]], $model, $wid, 0.95, $maxTokens);
            $t = trim($r['content'] ?? '');
            return !empty($t) ? $t : null;
        } catch (\Throwable $e) {
            error_log("[SpaceSeeding] AI: " . $e->getMessage());
            return null;
        }
    }

    private function enforceCharLimit(string $text): string
    {
        $text = trim($text, "\"'\xE2\x80\x9C\xE2\x80\x9D");
        if (mb_strlen($text) <= self::MAX_COMMENT_CHARS) return $text;
        $cut = mb_substr($text, 0, self::MAX_COMMENT_CHARS);
        $last = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
        return $last > 40 ? mb_substr($cut, 0, $last + 1) : $cut;
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        return $a ? (int)$a->id : null;
    }
}

<?php
/**
 * glulando.de — SpaceSeedingService v1.0
 * Fake Members + KI-Agent posten und kommentieren in Spaces.
 * Läuft minutely mit Zufalls-Throttle (~15% Chance pro Run).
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
        // ~15% chance pro Minute → ca. alle 7 Minuten
        if (rand(1, 100) > 15) return $stats;

        $configs = $this->db->query(
            "SELECT c.webapp_id FROM community_ai_config c
             WHERE c.fake_members_enabled = 1
             AND EXISTS (SELECT 1 FROM community_spaces s WHERE s.webapp_id = c.webapp_id AND s.status = 'active' AND s.is_archived = 0)"
        );
        if (empty($configs)) return $stats;

        // 1 Webapp pro Run
        $cfg = $configs[array_rand($configs)];
        $wid = (int)$cfg->webapp_id;

        $spaces = $this->db->query(
            "SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active' AND is_archived = 0",
            [$wid]
        );
        if (empty($spaces)) return $stats;

        $space = $spaces[array_rand($spaces)];

        // 60% Post, 40% Kommentar
        if (rand(1, 100) <= 60) {
            $stats['posts'] += $this->createSpacePost($wid, $space);
        } else {
            $stats['comments'] += $this->createSpaceComment($wid, $space);
        }

        return $stats;
    }

    private function createSpacePost(int $wid, object $space): int
    {
        // 70% Fake Member, 30% Coach/KI-Agent
        $useCoach = rand(1, 100) <= 30;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        // Keine Doppel-Posts im selben Space innerhalb 2h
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

        $member = $this->pickFakeMember($wid);
        if (!$member) return 0;

        return $this->fakeMemberSpacePost($wid, $adminId, $member, $space, $tone, $topics);
    }

    private function coachSpacePost(int $wid, int $adminId, object $space, string $tone, string $topics): int
    {
        $admin = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$adminId]);
        $coach = $admin->first_name ?: ($admin->name ?: 'Coach');

        $recentPosts = $this->db->query(
            "SELECT content FROM posts WHERE webapp_id = ? AND space_id = ? ORDER BY created_at DESC LIMIT 5",
            [$wid, $space->id]
        );
        $avoid = '';
        if (!empty($recentPosts)) {
            $avoid = "\nNICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recentPosts));
        }

        $sys = "Du bist {$coach}, Coach dieser Community.\n"
            . "SPACE: \"{$space->name}\" — {$space->description}\n"
            . "TON: {$tone}\nTHEMEN: {$topics}{$avoid}\n"
            . "AUFGABE: Schreibe einen Community-Post fuer diesen Space. Passend zum Thema des Spaces.\n"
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
        $recentPosts = $this->db->query(
            "SELECT content FROM posts WHERE webapp_id = ? AND space_id = ? ORDER BY created_at DESC LIMIT 5",
            [$wid, $space->id]
        );
        $avoid = '';
        if (!empty($recentPosts)) {
            $avoid = "\nNICHT WIEDERHOLEN:\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recentPosts));
        }

        $persona = $this->buildPersonaPrompt($member);
        $sys = "{$persona}\nSPACE: \"{$space->name}\" — {$space->description}\n"
            . "TON: {$tone}\nTHEMEN: {$topics}{$avoid}\n"
            . "AUFGABE: Post fuer diesen Space. Passend zum Space-Thema.\n"
            . "REGELN: 2-5 Saetze. Authentisch. Duzen. NUR Post-Text. Keine perfekten Saetze.";

        $content = $this->generateAi($wid, $sys, 'Community-Post fuer Space.');
        if (!$content) return 0;

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
            [$wid, $adminId, $content, $space->id, $member->id, $member->display_name, $member->avatar_url]
        );

        $this->db->insert(
            "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
             VALUES (?, ?, 'post', NULL, ?, NOW())",
            [$wid, $member->id, mb_substr($content, 0, 200)]
        );
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$member->id]);
        return 1;
    }

    private function createSpaceComment(int $wid, object $space): int
    {
        // Finde einen Post im Space ohne viele Kommentare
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

        // Prüfe ob FM schon kommentiert hat
        $dup = $this->db->queryOne(
            "SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?",
            [$post->id, $member->id]
        );
        if ($dup) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $persona = $this->buildPersonaPrompt($member);
        $sys = "{$persona}\nSPACE: \"{$space->name}\"\n"
            . "Kommentiere diesen Post. Kurz und echt.\n"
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
            $ok = match ($m->preferred_time ?? 'any') {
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
        return "Du bist {$m->display_name}, echtes Community-Mitglied.\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}"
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

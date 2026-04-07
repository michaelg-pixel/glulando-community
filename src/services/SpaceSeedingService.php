<?php
/**
 * glulando.de — SpaceSeedingService v2.1
 * v2.1: coaching_army_mode — Specialty-Experts vom zufälligen Space-Kommentieren ausgeschlossen.
 *        Sie reagieren nur noch wenn ein echter Member etwas postet (via ExpertReplyService/CoachingArmy).
 * v2.0: KI-Agent postet NICHT in Spaces — nur noch Kommentare auf bestehende Posts
 * v1.0: Initial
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
        if (rand(1, 100) > 60) return $stats;

        $configs = $this->db->query(
            "SELECT c.webapp_id, c.coaching_army_mode FROM community_ai_config c
             WHERE c.fake_members_enabled = 1
             AND EXISTS (SELECT 1 FROM community_spaces s WHERE s.webapp_id = c.webapp_id AND s.status = 'active' AND s.is_archived = 0 AND s.access_type IN ('free','drip'))"
        );
        if (empty($configs)) return $stats;

        $cfg = $configs[array_rand($configs)];
        $wid       = (int)$cfg->webapp_id;
        $armyMode  = (bool)($cfg->coaching_army_mode ?? false);

        $spaces = $this->db->query(
            "SELECT id, name, description FROM community_spaces WHERE webapp_id = ? AND status = 'active' AND is_archived = 0 AND access_type IN ('free','drip')",
            [$wid]
        );
        if (empty($spaces)) return $stats;

        $space = $spaces[array_rand($spaces)];
        $stats['comments'] += $this->createSpaceComment($wid, $space, $armyMode);

        return $stats;
    }

    private function createSpaceComment(int $wid, object $space, bool $armyMode): int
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

        // v2.1: armyMode → nur Non-Specialty-Members für zufällige Kommentare
        $member = $this->pickFakeMember($wid, $armyMode);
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

    /**
     * v2.1: $armyMode = true → Specialty-Experts ausschließen (nur Social-Proof-Members)
     */
    private function pickFakeMember(int $wid, bool $armyMode = false): ?object
    {
        $hour = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('H');

        // Army-Mode: Experts reagieren nur auf echte Member-Posts — nicht zufällig in Spaces
        $specialtyFilter = $armyMode ? "AND specialty IS NULL" : "";

        $members = $this->db->query(
            "SELECT * FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 {$specialtyFilter}
             AND (last_activity_at IS NULL OR last_activity_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE))
             ORDER BY RAND() LIMIT 5",
            [$wid]
        );
        if (empty($members)) return null;

        foreach ($members as $m) {
            $ok = match ($m->preferred_time ?? 'mixed') {
                'morning'   => $hour >= 7  && $hour <= 11,
                'afternoon' => $hour >= 12 && $hour <= 17,
                'evening'   => $hour >= 18 && $hour <= 22,
                default     => $hour >= 7  && $hour <= 22
            };
            if ($ok) return $m;
        }
        return null;
    }

    private function buildPersonaPrompt(object $m): string
    {
        $persona = match ($m->persona_type ?? 'motivator') {
            'motivator'   => 'Du motivierst andere.',
            'questioner'  => 'Du stellst Fragen.',
            'expert'      => 'Du teilst Fachwissen.',
            'newbie'      => 'Du bist neu und begeistert.',
            'storyteller' => 'Du erzaehlst Geschichten.',
            'challenger'  => 'Du hinterfragst.',
            default       => 'Du bist ein Community-Mitglied.'
        };
        return "Du bist {$m->display_name}, echtes Community-Mitglied.\nPERSONA: {$persona}\nBIO: " . ($m->bio ?? '')
            . "\nINTERESSEN: " . ($m->interests ?? '')
            . (!empty($m->writing_style) ? "\nSTIL: {$m->writing_style}" : '')
            . "\nMENSCHLICH: Kurz, echt, kein Coach-Stil. Kein 'Danke fuers Teilen'.";
    }

    private function generateAi(int $wid, string $sys, string $userMsg, int $maxTokens = 250): ?string
    {
        try {
            $ai    = new AiService();
            $model = $ai->resolveModel($wid, 'coaching');
            $r     = $ai->chat($sys, [['role' => 'user', 'content' => $userMsg]], $model, $wid, 0.95, $maxTokens);
            $t     = trim($r['content'] ?? '');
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
        $cut  = mb_substr($text, 0, self::MAX_COMMENT_CHARS);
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

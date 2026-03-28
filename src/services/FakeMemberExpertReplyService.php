<?php
/**
 * glulando.de — FakeMemberExpertReplyService v1.1
 * v1.1: STRICT duplicate guard — expert can't comment if already on same post
 * v1.0: Matches questions to experts by bio/interests
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberExpertReplyService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleExpertReplies(int $wid): int
    {
        $members = $this->db->query(
            "SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style, last_activity_at
             FROM fake_community_members WHERE webapp_id = ? AND is_active = 1
             AND persona_type IN ('expert','motivator','storyteller')", [$wid]
        );
        if (empty($members)) return 0;

        $questions = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.fake_member_id as asker_fm_id,
                    COALESCE(c.display_name_override, u.name) as asker_name
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 6 HOUR)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL 5 MINUTE)
               AND (c.content LIKE '%?%' OR c.content REGEXP '(tool|strategie|tipp|empfehl|wie |welche |was nutzt)')
             ORDER BY c.created_at DESC LIMIT 8", [$wid]
        );
        if (empty($questions)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;
        $replied = 0;

        foreach ($questions as $q) {
            // Skip if this comment already has a fake-member reply
            $hasReply = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id IS NOT NULL", [$q->post_id, $q->id]);
            if ($hasReply) continue;

            // Check post comment limit
            $post = $this->db->queryOne("SELECT comments_count FROM posts WHERE id = ?", [$q->post_id]);
            $maxC = ($q->post_id % 5) + 2;
            if (($post->comments_count ?? 0) >= $maxC + 1) continue;

            $expert = $this->findMatchingExpert($q->content, $q->post_id, $members, (int)($q->asker_fm_id ?? 0));
            if (!$expert) continue;

            if ($expert->last_activity_at && (time() - strtotime($expert->last_activity_at)) < 600) continue;

            $reply = $this->generateExpertReply($wid, $expert, $q);
            if (!$reply) continue;

            // v1.1: Final duplicate guard before INSERT
            $dup = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$q->post_id, $expert->id]);
            if ($dup) continue;

            $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$q->post_id, $adminId, $q->id, $reply, $expert->id, $expert->display_name, $expert->avatar_url]);
            $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$q->post_id]);
            $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$expert->id]);
            $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, 'comment', ?, ?, NOW())", [$wid, $expert->id, $q->post_id, mb_substr($reply, 0, 200)]);
            $replied++;
            if ($replied >= 2) break;
        }
        return $replied;
    }

    /**
     * v1.1: Also exclude experts who already commented on this post
     */
    private function findMatchingExpert(string $question, int $postId, array $members, int $excludeFmId): ?object
    {
        $qLower = mb_strtolower($question);
        $qWords = preg_split('/[\s,;.!?]+/', $qLower);

        $scored = [];
        foreach ($members as $m) {
            if ((int)$m->id === $excludeFmId) continue;
            // v1.1: Skip if already commented on this post
            $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$postId, $m->id]);
            if ($already) continue;

            $pool = mb_strtolower($m->bio . ' ' . $m->interests);
            $score = 0;
            foreach ($qWords as $w) { if (mb_strlen($w) < 3) continue; if (str_contains($pool, $w)) $score += 2; }
            if ($m->persona_type === 'expert') $score += 3;
            if ($score >= 4) $scored[] = ['member' => $m, 'score' => $score];
        }
        if (empty($scored)) return null;
        usort($scored, fn($a, $b) => $b['score'] - $a['score']);
        $top = array_slice($scored, 0, min(3, count($scored)));
        return $top[array_rand($top)]['member'];
    }

    private function generateExpertReply(int $wid, object $expert, object $question): ?string
    {
        $persona = match ($expert->persona_type) { 'expert' => 'Du bist Experte und gibst KONKRETE Tipps mit Tool-Namen.', 'motivator' => 'Du teilst Erfahrungen und ermutigst konkret.', 'storyteller' => 'Du erzaehlst kurz von deiner Erfahrung.', default => 'Du gibst hilfreiche Tipps.' };
        $sys = "Du bist {$expert->display_name}, Community-Mitglied (kein Bot).\n{$persona}\nBIO: {$expert->bio}\nINTERESSEN: {$expert->interests}" . (!empty($expert->writing_style) ? "\nSCHREIBSTIL: {$expert->writing_style}" : '') . "\n\nJemand hat eine Frage die zu deinem Fachwissen passt.\nREGELN: 1-3 Saetze. KONKRETE Tools/Namen. Wie ein Mensch. KEIN 'Hey Name!' am Anfang. Du-Form. NUR Antwort-Text.";
        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$question->asker_name} fragt: \"{$question->content}\"\n\nDeine Antwort:"]], $model, $wid, 0.9, 200);
            $reply = trim($r['content'] ?? '');
            return !empty($reply) ? $reply : null;
        } catch (\Throwable $e) { return null; }
    }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

<?php
/**
 * glulando.de — FakeMemberMentionService v1.1
 * v1.1: Duplicate guard per post + better @name matching (MarkusKlein, Markus Klein, markus)
 * v1.0: @mention scanning and persona-driven replies
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberMentionService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function handleMentions(int $wid): int
    {
        $members = $this->db->query("SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
        if (empty($members)) return 0;

        // Build lookup: "sara hoffmann" => m, "sara" => m, "sarahoffmann" => m
        $byFull = []; $byFirst = []; $byJoined = [];
        foreach ($members as $m) {
            $full = mb_strtolower($m->display_name);
            $first = mb_strtolower(explode(' ', $m->display_name)[0]);
            $joined = str_replace(' ', '', $full); // "markusklein"
            $byFull[$full] = $m;
            $byJoined[$joined] = $m;
            if (!isset($byFirst[$first])) $byFirst[$first] = $m;
        }

        $comments = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.user_id, u.name as author_name
             FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ? AND c.fake_member_id IS NULL AND c.is_ai_reply = 0
               AND c.content LIKE '%@%' AND c.created_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)
             ORDER BY c.created_at ASC LIMIT 10", [$wid]
        );
        if (empty($comments)) return 0;

        $replied = 0;
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        foreach ($comments as $c) {
            // Match @MarkusKlein, @Markus Klein, @markus etc.
            preg_match_all('/@(\w+(?:\s*\w+)?)/ui', $c->content, $matches);
            if (empty($matches[1])) continue;

            foreach ($matches[1] as $mentioned) {
                $key = mb_strtolower(trim($mentioned));
                $keyJoined = str_replace(' ', '', $key);
                $m = $byFull[$key] ?? $byJoined[$keyJoined] ?? $byFirst[$key] ?? null;
                if (!$m) continue;

                // v1.1: Skip if member already commented on this post (any comment)
                $dupPost = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ? LIMIT 1", [$c->post_id, $m->id]);
                if ($dupPost) continue;

                $reply = $this->generateMentionReply($wid, $m, $c);
                if (!$reply) continue;

                $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$c->post_id, $adminId, $c->id, $reply, $m->id, $m->display_name, $m->avatar_url]);
                $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$c->post_id]);
                $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
                $replied++;
                break;
            }
        }
        return $replied;
    }

    private function generateMentionReply(int $wid, object $m, object $comment): ?string
    {
        $persona = match ($m->persona_type) { 'motivator' => 'motivierend', 'questioner' => 'neugierig', 'expert' => 'kompetent, gibst Tipps', 'newbie' => 'begeistert', 'storyteller' => 'erzaehlst aus Erfahrung', 'challenger' => 'neue Perspektive', default => 'freundlich' };
        $sys = "Du bist {$m->display_name}. Jemand hat dich erwaehnt (@{$m->display_name}).\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}" . (!empty($m->writing_style) ? "\nSCHREIBSTIL: {$m->writing_style}" : '') . "\n\nAntworte KURZ. 1-2 Saetze max. Wie ein echter Mensch. Du-Form.\nBeispiele: 'Danke fuers Taggen! Seh ich genauso.', 'Oh cool — ich wuerde...', 'Haha ja kenn ich!'";
        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$comment->author_name}: \"{$comment->content}\"\n\nDeine Antwort:"]], $model, $wid, 0.95, 150);
            $reply = trim($r['content'] ?? '');
            return !empty($reply) ? $reply : null;
        } catch (\Throwable $e) { return null; }
    }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

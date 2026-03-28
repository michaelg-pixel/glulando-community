<?php
/**
 * glulando.de — FakeMemberMentionService v1.0
 * Handles @mentions of fake members in comments by real users.
 * Called from minutely cron. Scans recent comments for @Name patterns,
 * matches against active fake members, and generates persona-driven replies.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberMentionService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Scan recent comments for @FakeMemberName, reply in character */
    public function handleMentions(int $wid): int
    {
        $members = $this->db->query("SELECT id, display_name, avatar_url, bio, interests, persona_type, writing_style FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
        if (empty($members)) return 0;

        // Build name lookup: "Sara" => member, "Sara Hoffmann" => member
        $byFirst = []; $byFull = [];
        foreach ($members as $m) {
            $full = mb_strtolower($m->display_name);
            $first = mb_strtolower(explode(' ', $m->display_name)[0]);
            $byFull[$full] = $m;
            if (!isset($byFirst[$first])) $byFirst[$first] = $m;
        }

        // Find recent comments from real users that contain @
        $comments = $this->db->query(
            "SELECT c.id, c.post_id, c.content, c.user_id, u.name as author_name, p.content as post_content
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
            // Extract @mentions
            preg_match_all('/@(\w+(?:\s+\w+)?)/u', $c->content, $matches);
            if (empty($matches[1])) continue;

            foreach ($matches[1] as $mentioned) {
                $key = mb_strtolower(trim($mentioned));
                $m = $byFull[$key] ?? $byFirst[$key] ?? null;
                if (!$m) continue;

                // Already replied to this comment?
                $exists = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND parent_id = ? AND fake_member_id = ?", [$c->post_id, $c->id, $m->id]);
                if ($exists) continue;

                // Generate reply
                $reply = $this->generateMentionReply($wid, $m, $c);
                if (!$reply) continue;

                $this->db->insert("INSERT INTO comments (post_id, user_id, parent_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())", [$c->post_id, $adminId, $c->id, $reply, $m->id, $m->display_name, $m->avatar_url]);
                $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$c->post_id]);
                $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
                $replied++;
                break; // max 1 mention-reply per comment
            }
        }
        return $replied;
    }

    private function generateMentionReply(int $wid, object $m, object $comment): ?string
    {
        $persona = match ($m->persona_type) { 'motivator' => 'motivierend, teilst Erfahrungen', 'questioner' => 'neugierig, fragst nach', 'expert' => 'kompetent, gibst Tipps', 'newbie' => 'begeistert, dankbar', 'storyteller' => 'erzaehlst aus deiner Erfahrung', 'challenger' => 'hinterfragst, bringst neue Perspektive', default => 'freundlich' };
        $sys = "Du bist {$m->display_name}. Jemand hat dich in einem Kommentar erwaehnt (@{$m->display_name}).\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}"
            . (!empty($m->writing_style) ? "\nSCHREIBSTIL: {$m->writing_style}" : '')
            . "\n\nAntworte KURZ und persoenlich. Du-Form. 1-2 Saetze max. Wie ein echter Mensch."
            . "\nBeispiele: 'Hey, danke fuers Taggen! Ich seh das genauso.' oder 'Oh cool dass du fragst — ich wuerde...' oder 'Haha ja kenn ich!'";

        try {
            $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
            $r = $ai->chat($sys, [['role' => 'user', 'content' => "{$comment->author_name} schrieb: \"{$comment->content}\"\n\nDeine Antwort:"]], $model, $wid, 0.95, 150);
            $reply = trim($r['content'] ?? '');
            return !empty($reply) ? $reply : null;
        } catch (\Throwable $e) { return null; }
    }

    private function getAdminId(int $wid): ?int
    { $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]); return $a ? (int)$a->id : null; }
}

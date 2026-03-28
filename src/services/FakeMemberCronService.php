<?php
/**
 * glulando.de — FakeMemberCronService v1.0
 * Hourly cron: Fake members post, comment, react, join challenges
 * Auto-retire when enough real members are active
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberCronService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Main cron entry — called hourly */
    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'retired' => 0];
        $configs = $this->db->query("SELECT webapp_id, fake_members_count, fake_members_auto_retire FROM community_ai_config WHERE fake_members_enabled = 1");
        if (empty($configs)) return $stats;

        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            // Auto-retire check
            if ($cfg->fake_members_auto_retire) {
                $stats['retired'] += $this->autoRetire($wid, (int)$cfg->fake_members_count);
            }
            $members = $this->db->query("SELECT * FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]);
            if (empty($members)) continue;

            $hour = (int)date('H');
            foreach ($members as $m) {
                if (!$this->shouldActNow($m, $hour)) continue;
                $action = $this->pickAction($wid, $m);
                try {
                    switch ($action) {
                        case 'post': $stats['posts'] += $this->createPost($wid, $m); break;
                        case 'comment': $stats['comments'] += $this->createComment($wid, $m); break;
                        case 'reaction': $stats['reactions'] += $this->addReaction($wid, $m); break;
                    }
                } catch (\Throwable $e) {
                    error_log("[FakeMember] cron {$action} error wid={$wid} mid={$m->id}: " . $e->getMessage());
                }
            }
        }
        return $stats;
    }

    /** Decide if this member should act this hour based on time preference + activity level */
    private function shouldActNow(object $m, int $hour): bool
    {
        // Time window check
        $ok = match ($m->preferred_time) {
            'morning' => $hour >= 7 && $hour <= 11,
            'afternoon' => $hour >= 12 && $hour <= 17,
            'evening' => $hour >= 18 && $hour <= 22,
            default => $hour >= 7 && $hour <= 22
        };
        if (!$ok) return false;

        // Activity level → probability per hour
        $chance = match ($m->activity_level) {
            'high' => 40,   // 40% chance per eligible hour
            'medium' => 20,
            'low' => 8,
            default => 15
        };
        return rand(1, 100) <= $chance;
    }

    /** Pick action weighted by persona */
    private function pickAction(int $wid, object $m): string
    {
        $weights = match ($m->persona_type) {
            'motivator' => ['post' => 30, 'comment' => 50, 'reaction' => 20],
            'questioner' => ['post' => 40, 'comment' => 40, 'reaction' => 20],
            'expert' => ['post' => 35, 'comment' => 45, 'reaction' => 20],
            'newbie' => ['post' => 15, 'comment' => 35, 'reaction' => 50],
            'storyteller' => ['post' => 50, 'comment' => 30, 'reaction' => 20],
            'challenger' => ['post' => 25, 'comment' => 45, 'reaction' => 30],
            default => ['post' => 25, 'comment' => 45, 'reaction' => 30]
        };
        // If no posts exist yet, force a post
        $postCount = $this->db->queryOne("SELECT COUNT(*) as c FROM posts WHERE webapp_id = ?", [$wid]);
        if ((int)($postCount->c ?? 0) < 3) return 'post';

        $r = rand(1, 100);
        $acc = 0;
        foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; }
        return 'comment';
    }

    /** AI generates a post as this fake member */
    private function createPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $topics = $cfg->autopost_topics ?? '';
        $tone = $cfg->autopost_tone ?? 'locker, authentisch';

        $persona = match ($m->persona_type) {
            'motivator' => 'Du motivierst andere, teilst Erfolge und ermutigst.',
            'questioner' => 'Du stellst neugierige Fragen, bittest um Rat und Erfahrungen.',
            'expert' => 'Du teilst Fachwissen, gibst konkrete Tipps und Anleitungen.',
            'newbie' => 'Du bist neu, teilst erste Erfahrungen und stellst Anfaengerfragen.',
            'storyteller' => 'Du erzaehlst persoenliche Geschichten und Erlebnisse.',
            'challenger' => 'Du forderst andere heraus, startest Mini-Challenges und Diskussionen.',
            default => 'Du bist ein aktives Community-Mitglied.'
        };

        $sys = "Du bist {$m->display_name}, ein Community-Mitglied. {$persona}\n"
            . "Bio: {$m->bio}\nInteressen: {$m->interests}\n"
            . "Ton: {$tone}\nThemen: {$topics}\n"
            . "REGELN: 2-5 Saetze, authentisch, Duzen, wie ein echtes Community-Mitglied. "
            . "KEIN Werbesprech, KEIN Coach-Ton. Persoenlich, natuerlich. 0-2 Emojis. NUR Post-Text.";

        $ai = new AiService();
        $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe einen Community-Post.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? '');
        if (empty($content)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        // Insert post with fake member metadata
        $postId = $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, 0, 0, 0, NOW())", [
            $wid, $adminId, $content
        ]);
        // Log activity
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    /** AI generates a comment on a recent post */
    private function createComment(int $wid, object $m): int
    {
        $post = $this->db->queryOne("SELECT id, content, user_id FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) ORDER BY RAND() LIMIT 1", [$wid]);
        if (!$post) return 0;

        $sys = "Du bist {$m->display_name}. Kommentiere diesen Community-Post als echtes Mitglied.\n"
            . "Persona: {$m->persona_type}. Bio: {$m->bio}\n"
            . "REGELN: 1-3 Saetze, natuerlich, Duzen. NUR Kommentar-Text.";

        $ai = new AiService();
        $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post: \"{$post->content}\"\n\nDein Kommentar:"]], $model, $wid, 0.95);
        $comment = trim($r['content'] ?? '');
        if (empty($comment)) return 0;

        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $this->db->insert("INSERT INTO comments (webapp_id, post_id, user_id, content, created_at) VALUES (?, ?, ?, ?, NOW())", [
            $wid, $post->id, $adminId, $comment
        ]);
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'comment', $post->id, $comment);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    /** Add a reaction/like to a recent post */
    private function addReaction(int $wid, object $m): int
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return 0;

        $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]);
        if (!$post) return 0;

        $this->db->insert("INSERT INTO likes (post_id, user_id, created_at) VALUES (?, ?, NOW())", [$post->id, $adminId]);
        $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'reaction', $post->id);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    /** Auto-retire fake members when real member count is high enough */
    private function autoRetire(int $wid, int $targetCount): int
    {
        $real = $this->db->queryOne("SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.last_login >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]);
        $realActive = (int)($real->c ?? 0);
        if ($realActive < 10) return 0; // Not enough real members yet

        // Retire 1 fake member per 5 real active members above threshold
        $excess = max(0, (int)(($realActive - 10) / 5));
        if ($excess <= 0) return 0;

        $toRetire = $this->db->query("SELECT id FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 ORDER BY last_activity_at ASC LIMIT ?", [$wid, $excess]);
        $count = 0;
        foreach ($toRetire as $fm) {
            $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]);
            $count++;
        }
        return $count;
    }

    private function logActivity(int $wid, int $fmId, string $type, ?int $postId = null, ?string $content = null): void
    {
        $this->db->insert("INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at) VALUES (?, ?, ?, ?, ?, NOW())", [
            $wid, $fmId, $type, $postId, $content ? mb_substr($content, 0, 200) : null
        ]);
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        return $a ? (int)$a->id : null;
    }
}

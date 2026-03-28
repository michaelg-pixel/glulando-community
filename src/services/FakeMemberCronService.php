<?php
/**
 * glulando.de — FakeMemberCronService v2.1
 * v2.1: Gradual fadeout (activity_level step-down), minimum active count (5)
 * v2.0: Individual writing_style per member
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class FakeMemberCronService
{
    private Database $db;
    private const MIN_ACTIVE = 5;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['posts' => 0, 'comments' => 0, 'reactions' => 0, 'retired' => 0, 'fading' => 0];
        $configs = $this->db->query("SELECT webapp_id, fake_members_count, fake_members_auto_retire FROM community_ai_config WHERE fake_members_enabled = 1");
        if (empty($configs)) return $stats;

        foreach ($configs as $cfg) {
            $wid = (int)$cfg->webapp_id;
            if ($cfg->fake_members_auto_retire) {
                $r = $this->autoRetireGradual($wid);
                $stats['retired'] += $r['retired'];
                $stats['fading'] += $r['fading'];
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

    /**
     * Gradual retirement: step down activity_level before deactivating.
     * high → medium → low → inactive (each step = 1 cron cycle = 1 hour)
     * Never drops below MIN_ACTIVE fake members.
     */
    private function autoRetireGradual(int $wid): array
    {
        $result = ['retired' => 0, 'fading' => 0];

        $real = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'member' AND u.last_login >= DATE_SUB(NOW(), INTERVAL 14 DAY)", [$wid]
        );
        $realActive = (int)($real->c ?? 0);

        // Only start retiring when enough real members exist
        if ($realActive < 10) return $result;

        // How many fakes should we retire this cycle? (max 2 per hour for gentle pace)
        $targetRetire = min(2, max(0, (int)(($realActive - 10) / 5)));
        if ($targetRetire <= 0) return $result;

        // Count currently active fakes
        $activeCount = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM fake_community_members WHERE webapp_id = ? AND is_active = 1", [$wid]
        );
        $currentActive = (int)($activeCount->c ?? 0);

        // Never go below minimum
        $canRetire = max(0, $currentActive - self::MIN_ACTIVE);
        if ($canRetire <= 0) return $result;
        $targetRetire = min($targetRetire, $canRetire);

        // Step 1: Find members already at 'low' → fully deactivate them
        $lowMembers = $this->db->query(
            "SELECT id FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'low'
             ORDER BY last_activity_at ASC LIMIT ?",
            [$wid, $targetRetire]
        );
        foreach ($lowMembers as $fm) {
            $this->db->execute("UPDATE fake_community_members SET is_active = 0 WHERE id = ?", [$fm->id]);
            $result['retired']++;
            $targetRetire--;
        }

        // Step 2: Downgrade remaining targets (medium → low, high → medium)
        if ($targetRetire > 0) {
            $medMembers = $this->db->query(
                "SELECT id FROM fake_community_members
                 WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'medium'
                 ORDER BY last_activity_at ASC LIMIT ?",
                [$wid, $targetRetire]
            );
            foreach ($medMembers as $fm) {
                $this->db->execute("UPDATE fake_community_members SET activity_level = 'low' WHERE id = ?", [$fm->id]);
                $result['fading']++;
                $targetRetire--;
            }
        }
        if ($targetRetire > 0) {
            $highMembers = $this->db->query(
                "SELECT id FROM fake_community_members
                 WHERE webapp_id = ? AND is_active = 1 AND activity_level = 'high'
                 ORDER BY last_activity_at ASC LIMIT ?",
                [$wid, $targetRetire]
            );
            foreach ($highMembers as $fm) {
                $this->db->execute("UPDATE fake_community_members SET activity_level = 'medium' WHERE id = ?", [$fm->id]);
                $result['fading']++;
            }
        }

        return $result;
    }

    private function shouldActNow(object $m, int $hour): bool
    {
        $ok = match ($m->preferred_time) {
            'morning' => $hour >= 7 && $hour <= 11,
            'afternoon' => $hour >= 12 && $hour <= 17,
            'evening' => $hour >= 18 && $hour <= 22,
            default => $hour >= 7 && $hour <= 22
        };
        if (!$ok) return false;
        $chance = match ($m->activity_level) {
            'high' => 40, 'medium' => 20, 'low' => 8, default => 15
        };
        return rand(1, 100) <= $chance;
    }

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
        $postCount = $this->db->queryOne("SELECT COUNT(*) as c FROM posts WHERE webapp_id = ?", [$wid]);
        if ((int)($postCount->c ?? 0) < 3) return 'post';
        $r = rand(1, 100); $acc = 0;
        foreach ($weights as $action => $w) { $acc += $w; if ($r <= $acc) return $action; }
        return 'comment';
    }

    private function buildPersonaPrompt(object $m): string
    {
        $persona = match ($m->persona_type) {
            'motivator' => 'Du motivierst andere, teilst Erfolge und ermutigst. Du feierst kleine Siege und pushst andere.',
            'questioner' => 'Du stellst neugierige Fragen, bittest um Rat. Du willst immer dazulernen und hinterfragst Dinge.',
            'expert' => 'Du teilst Fachwissen, gibst konkrete Tipps mit Beispielen. Du erklaerst geduldig und fundiert.',
            'newbie' => 'Du bist neu, unsicher aber begeistert. Du teilst erste zaghafter Erfahrungen und fragst nach Basics.',
            'storyteller' => 'Du erzaehlst persoenliche Geschichten und Erlebnisse. Du malst Bilder mit Worten, emotional.',
            'challenger' => 'Du forderst andere heraus, provozierst (freundlich) Diskussionen, stellst den Status Quo in Frage.',
            default => 'Du bist ein aktives Community-Mitglied.'
        };
        $style = $m->writing_style ?? '';
        $styleBlock = !empty($style) ? "\nDEIN SCHREIBSTIL (halte dich strikt daran): {$style}" : '';
        return "Du bist {$m->display_name}, ein echtes Community-Mitglied.\n"
            . "PERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}" . $styleBlock;
    }

    private function createPost(int $wid, object $m): int
    {
        $cfg = $this->db->queryOne("SELECT autopost_topics, autopost_tone FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $tone = $cfg->autopost_tone ?? 'locker, authentisch';
        $topics = $cfg->autopost_topics ?? '';
        $recent = $this->db->query("SELECT content FROM posts WHERE webapp_id = ? AND fake_member_id = ? ORDER BY created_at DESC LIMIT 5", [$wid, $m->id]);
        $avoid = '';
        if (!empty($recent)) {
            $avoid = "\nDEINE LETZTEN POSTS (schreib was ANDERES!):\n- " . implode("\n- ", array_map(fn($p) => mb_substr($p->content, 0, 60), $recent));
        }
        $sys = $this->buildPersonaPrompt($m) . "\n"
            . "COMMUNITY-TON: {$tone}\nTHEMEN: {$topics}{$avoid}\n\n"
            . "REGELN:\n- 2-5 Saetze, authentisch, Duzen\n- KEIN Werbesprech, KEIN Coach-Ton\n"
            . "- Schreibe wie ein ECHTES Mitglied, nicht wie eine KI\n- 0-2 Emojis\n- NUR Post-Text, kein Meta";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe einen Community-Post.']], $model, $wid, 0.95);
        $content = trim($r['content'] ?? '');
        if (empty($content)) return 0;
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, fake_member_id, display_name_override, avatar_url_override, likes_count, comments_count, is_pinned, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, NOW())",
            [$wid, $adminId, $content, $m->id, $m->display_name, $m->avatar_url]
        );
        $this->logActivity($wid, $m->id, 'post', $postId, $content);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    private function createComment(int $wid, object $m): int
    {
        $post = $this->db->queryOne("SELECT id, content FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 3 DAY) AND (fake_member_id IS NULL OR fake_member_id != ?) ORDER BY RAND() LIMIT 1", [$wid, $m->id]);
        if (!$post) return 0;
        $already = $this->db->queryOne("SELECT id FROM comments WHERE post_id = ? AND fake_member_id = ?", [$post->id, $m->id]);
        if ($already) return 0;
        $sys = $this->buildPersonaPrompt($m) . "\n\nKommentiere diesen Community-Post als echtes Mitglied.\n"
            . "REGELN:\n- 1-3 Saetze, natuerlich, Duzen\n- Reagiere auf den INHALT des Posts\n"
            . "- Schreibe wie ein ECHTES Mitglied, nicht wie eine KI\n- NUR Kommentar-Text";
        $ai = new AiService(); $model = $ai->resolveModel($wid, 'coaching');
        $r = $ai->chat($sys, [['role' => 'user', 'content' => "Post:\n\"{$post->content}\"\n\nDein Kommentar:"]], $model, $wid, 0.95);
        $comment = trim($r['content'] ?? '');
        if (empty($comment)) return 0;
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $this->db->insert(
            "INSERT INTO comments (webapp_id, post_id, user_id, content, fake_member_id, display_name_override, avatar_url_override, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $post->id, $adminId, $comment, $m->id, $m->display_name, $m->avatar_url]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'comment', $post->id, $comment);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
    }

    private function addReaction(int $wid, object $m): int
    {
        $adminId = $this->getAdminId($wid); if (!$adminId) return 0;
        $post = $this->db->queryOne("SELECT p.id FROM posts p LEFT JOIN likes l ON l.post_id = p.id AND l.user_id = ? WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 5 DAY) AND l.id IS NULL ORDER BY RAND() LIMIT 1", [$adminId, $wid]);
        if (!$post) return 0;
        $this->db->insert("INSERT INTO likes (post_id, user_id, created_at) VALUES (?, ?, NOW())", [$post->id, $adminId]);
        $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$post->id]);
        $this->logActivity($wid, $m->id, 'reaction', $post->id);
        $this->db->execute("UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?", [$m->id]);
        return 1;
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

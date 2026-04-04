<?php
/**
 * glulando.de — CommunityPushService v1.0
 * Zentraler Push-Service fuer Community-Events.
 *
 * Trigger 1: Coach postet im Haupt-Feed  → Push an alle Members
 * Trigger 2: Gamification-Punkte verdient → Push an den Member
 * Trigger 3: Reaction auf deinen Post     → Push an Post-Autor
 * Trigger 4: Neuer Post im Space          → delegiert an SpaceNotificationService
 *
 * Wird minutely vom Cron aufgerufen. Erkennt Events der letzten 10 Min.
 * Duplikat-Schutz: community_push_log Tabelle (auto-created).
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityPushService
{
    private Database $db;
    private PushService $push;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->push = new PushService();
        $this->ensureLogTable();
    }

    public function run(): array
    {
        $stats = ['coach_posts' => 0, 'points' => 0, 'reactions' => 0, 'space_posts' => 0];
        $stats['coach_posts'] = $this->processCoachPosts();
        $stats['points'] = $this->processGamificationPoints();
        $stats['reactions'] = $this->processReactions();
        $stats['space_posts'] = $this->processSpacePosts();
        return $stats;
    }

    // ═══ Trigger 1: Coach postet im Haupt-Feed ═══
    private function processCoachPosts(): int
    {
        $posts = $this->db->query(
            "SELECT p.id, p.webapp_id, p.user_id, LEFT(p.content, 80) as snippet,
                    COALESCE(p.display_name_override, u.first_name, u.name) as coach_name,
                    p.media_type
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.space_id IS NULL AND p.chat_room_id IS NULL
               AND p.fake_member_id IS NULL
               AND u.role IN ('admin','superadmin')
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.moderation_status = 'approved'
               AND p.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'coach_post' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
        foreach ($posts as $p) {
            $wid = (int)$p->webapp_id;
            $hasVideo = ($p->media_type ?? '') === 'video';

            $variants = [
                ['t' => "{$p->coach_name} hat gepostet", 'b' => mb_substr($p->snippet, 0, 60) . '...'],
                ['t' => "Neuer Beitrag von {$p->coach_name}" . ($hasVideo ? ' \u{1F3AC}' : ''), 'b' => mb_substr($p->snippet, 0, 60) . '...'],
            ];
            $v = $variants[array_rand($variants)];
            $icon = $this->getIcon($wid);

            $members = $this->db->query(
                "SELECT ucm.user_id FROM user_community_memberships ucm
                 WHERE ucm.webapp_id = ? AND ucm.user_id != ?
                 AND ucm.user_id NOT IN (SELECT u2.id FROM users u2 WHERE u2.role IN ('admin','superadmin') AND u2.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?))
                 LIMIT 200",
                [$wid, (int)$p->user_id, $wid]
            );

            foreach ($members as $m) {
                if ($this->alreadyPushedToday($wid, $m->user_id, 'coach_post')) continue;
                try {
                    $r = $this->push->sendToUser($m->user_id, $wid, [
                        'title' => $v['t'], 'body' => $v['b'], 'icon' => $icon,
                        'tag' => 'coach-post-' . $p->id,
                        'data' => ['url' => '/dashboard'],
                        'actions' => [['action' => 'open', 'title' => 'Ansehen'], ['action' => 'later', 'title' => 'Sp\u00E4ter']],
                    ]);
                    if (($r['sent'] ?? 0) > 0) $total++;
                } catch (\Throwable $e) {}
            }

            $this->logEvent($wid, 'coach_post', (int)$p->id);
        }
        return $total;
    }

    // ═══ Trigger 2: Gamification Punkte verdient ═══
    private function processGamificationPoints(): int
    {
        $points = $this->db->query(
            "SELECT gp.id, gp.webapp_id, gp.user_id, gp.points, gp.reason,
                    (SELECT SUM(points) FROM gamification_points WHERE user_id = gp.user_id AND webapp_id = gp.webapp_id AND type = 'earn') as total_points
             FROM gamification_points gp
             WHERE gp.type = 'earn' AND gp.points > 0
               AND gp.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND gp.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'points_earned' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
        foreach ($points as $p) {
            $wid = (int)$p->webapp_id;
            $uid = (int)$p->user_id;
            if ($this->alreadyPushedToday($wid, $uid, 'points_earned')) continue;

            $reason = $p->reason ?: 'Community-Aktivit\u00E4t';
            $totalPts = (int)($p->total_points ?? $p->points);

            try {
                $r = $this->push->sendToUser($uid, $wid, [
                    'title' => "+{$p->points} Pinke verdient! \u{1F389}",
                    'body' => "{$reason} — Du hast jetzt {$totalPts} Pinke insgesamt!",
                    'icon' => $this->getIcon($wid),
                    'tag' => 'points-' . date('Ymd'),
                    'data' => ['url' => '/rewards'],
                    'actions' => [['action' => 'open', 'title' => 'Belohnungen'], ['action' => 'later', 'title' => 'Sp\u00E4ter']],
                ]);
                if (($r['sent'] ?? 0) > 0) $total++;
            } catch (\Throwable $e) {}

            $this->logEvent($wid, 'points_earned', (int)$p->id, $uid);
        }
        return $total;
    }

    // ═══ Trigger 3: Reaction auf deinen Post ═══
    private function processReactions(): int
    {
        $reactions = $this->db->query(
            "SELECT l.id, l.post_id, l.user_id as reactor_id, l.reaction_type,
                    p.user_id as post_author_id, p.webapp_id, p.fake_member_id,
                    COALESCE(u.first_name, u.name) as reactor_name
             FROM likes l
             JOIN posts p ON p.id = l.post_id
             JOIN users u ON u.id = l.user_id
             WHERE l.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.fake_member_id IS NULL
               AND l.user_id != p.user_id
               AND l.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'reaction' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
        // Gruppiere Reactions pro Post-Autor (max 1 Push pro Autor)
        $grouped = [];
        foreach ($reactions as $r) {
            $key = $r->post_author_id . '-' . $r->webapp_id;
            if (!isset($grouped[$key])) $grouped[$key] = ['author_id' => (int)$r->post_author_id, 'wid' => (int)$r->webapp_id, 'reactions' => [], 'post_id' => (int)$r->post_id];
            $grouped[$key]['reactions'][] = $r;
        }

        foreach ($grouped as $g) {
            $wid = $g['wid'];
            $uid = $g['author_id'];
            if ($this->alreadyPushedToday($wid, $uid, 'reaction')) continue;

            $cnt = count($g['reactions']);
            $first = $g['reactions'][0];
            $emoji = match ($first->reaction_type ?? 'like') {
                'love' => "\u{2764}\u{FE0F}", 'laugh' => "\u{1F602}", 'fire' => "\u{1F525}",
                'clap' => "\u{1F44F}", 'think' => "\u{1F914}", default => "\u{1F44D}"
            };

            $body = $cnt === 1
                ? "{$first->reactor_name} hat auf deinen Post reagiert"
                : "{$first->reactor_name} und " . ($cnt - 1) . " weitere haben reagiert";

            try {
                $r = $this->push->sendToUser($uid, $wid, [
                    'title' => "{$emoji} Neue Reaktion",
                    'body' => $body,
                    'icon' => $this->getIcon($wid),
                    'tag' => 'reaction-' . $g['post_id'],
                    'data' => ['url' => "/dashboard#post-{$g['post_id']}"],
                ]);
                if (($r['sent'] ?? 0) > 0) $total++;
            } catch (\Throwable $e) {}

            foreach ($g['reactions'] as $rx) $this->logEvent($wid, 'reaction', (int)$rx->id, $uid);
        }
        return $total;
    }

    // ═══ Trigger 4: Neue Space-Posts (delegiert) ═══
    private function processSpacePosts(): int
    {
        $posts = $this->db->query(
            "SELECT p.id, p.webapp_id, p.space_id FROM posts p
             WHERE p.space_id IS NOT NULL AND p.moderation_status = 'approved'
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'space_post' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
        foreach ($posts as $p) {
            try {
                $svc = new SpaceNotificationService();
                $stats = $svc->onNewSpacePost((int)$p->id, (int)$p->webapp_id, (int)$p->space_id);
                $total += $stats['member_pushes'] + $stats['teaser_pushes'];
            } catch (\Throwable $e) {}
            $this->logEvent((int)$p->webapp_id, 'space_post', (int)$p->id);
        }
        return $total;
    }

    // ═══ Helpers ═══
    private function alreadyPushedToday(int $wid, int $userId, string $type): bool
    {
        $r = $this->db->queryOne(
            "SELECT id FROM community_push_log WHERE webapp_id = ? AND user_id = ? AND event_type = ?
             AND DATE(created_at) = CURDATE()",
            [$wid, $userId, $type]
        );
        return (bool)$r;
    }

    private function logEvent(int $wid, string $type, int $refId, int $userId = 0): void
    {
        $this->db->insert(
            "INSERT INTO community_push_log (webapp_id, user_id, event_type, ref_id, created_at) VALUES (?, ?, ?, ?, NOW())",
            [$wid, $userId, $type, $refId]
        );
    }

    private function getIcon(int $wid): string
    {
        $row = $this->db->queryOne("SELECT push_icon_url FROM webapps WHERE id = ?", [$wid]);
        return ($row && !empty($row->push_icon_url)) ? $row->push_icon_url : '/assets/img/icon-192.png';
    }

    private function ensureLogTable(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        $exists = $this->db->queryOne("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'community_push_log'");
        if (!$exists) {
            $this->db->execute(
                "CREATE TABLE community_push_log (
                    id BIGINT AUTO_INCREMENT PRIMARY KEY,
                    webapp_id BIGINT NOT NULL,
                    user_id BIGINT NOT NULL DEFAULT 0,
                    event_type VARCHAR(30) NOT NULL,
                    ref_id BIGINT NOT NULL DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_event (event_type, ref_id),
                    INDEX idx_user_day (webapp_id, user_id, event_type, created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }
    }
}

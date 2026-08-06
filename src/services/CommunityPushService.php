<?php
/**
 * glulando.de — CommunityPushService v1.7 (Lite)
 * v1.7 (06.08.2026): + Ausschluss userbezogener Posts (posts.visible_user_id)
 *       in processCoachPosts(), processReactions() und processSpacePosts().
 *       KRITISCH: processCoachPosts() pusht JEDEN admin-authored Feed-Post an
 *       bis zu 200 Member. Workshop-Funnel-Posts werden vom Admin-Account
 *       angelegt und haetten damit eine Push-Welle an die gesamte Community
 *       ausgeloest — inklusive Titel und Textauszug des personalisierten
 *       Pitch-Posts. Der Workshop-Funnel verschickt seine Pushes selbst und
 *       gezielt (WsfRunner), dieser generische Broadcast darf ihn nie sehen.
 * v1.6: FIX — Reaction-Push linkte auf /dashboard#post-{id}. Der Hash hat
 *       KEINEN Handler in der WA-Shell -> Post oeffnete nie. Korrekt ist
 *       /dashboard?openPost={id} (community-wa-open-post-from-url.js).
 * v1.5: KONSISTENZ-FIX. hasUnlimitedPush() nutzt jetzt FeatureService::hasPurchased()
 *       statt eines direkten feature_flags-Querys. Damit heben — wie bei den
 *       manuellen Broadcasts (PushController) — auch Lifetime-Tenants, der
 *       SuperAdmin-Tenant und feature_purchases-Eintraege das Auto-Post-Limit auf.
 *       Vorher waren diese Kaeufer bei Auto-Posts faelschlich weiter gedrosselt.
 *       tenant_id wird aus webapp_id aufgeloest, Ergebnis pro wid gecacht.
 * v1.4: Typo-Fix "Pinke" -> "Punkte" in Push-Title und -Body (Gamification).
 * v1.3: Feature-Gate fuer Upsell 'unlimited_push_notifications' (DS24 Produkt
 *       690169). Wenn aktiv -> alreadyPushedToday() liefert false, d.h. das
 *       1-Push-pro-Tag-pro-Eventtyp-Limit ist aufgehoben. Cache pro Service-
 *       Instance, ein Query pro webapp_id.
 * v1.2: Trigger-Mapping fuer User-Push-Preferences:
 *        - Coach-Post   -> 'auto_posts'
 *        - Reaction     -> 'replies'
 *        - Space-Post   -> 'auto_posts' (delegiert in SpaceNotificationService)
 *        - Gamification: kein Trigger (Gamification in Lite raus, Code laeuft leer)
 * v1.1: Bugfix — Coach-Post Log per User + Umlaut-Fix in Gamification
 * v1.0: Coach-Posts, Gamification, Reactions, Space-Posts Push
 *
 * Minutely Cron. Duplikat-Schutz: community_push_log (auto-created).
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityPushService
{
    private Database $db;
    private PushService $push;

    /** v1.3: Cache fuer unlimited_push_notifications-Flag pro webapp_id */
    private array $unlimitedCache = [];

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
        // v1.7: p.visible_user_id IS NULL — userbezogene Funnel-Posts duerfen
        // hier NIE einlaufen (sonst Broadcast an die ganze Community).
        $posts = $this->db->query(
            "SELECT p.id, p.webapp_id, p.user_id, LEFT(p.content, 80) as snippet,
                    COALESCE(p.display_name_override, u.first_name, u.name) as coach_name,
                    p.media_type
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.space_id IS NULL AND p.chat_room_id IS NULL
               AND p.fake_member_id IS NULL
               AND " . PostVisibility::sqlPublicOnly('p') . "
               AND u.role IN ('admin','superadmin')
               AND p.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.moderation_status = 'approved'
               AND p.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'coach_post' AND user_id = 0 AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
        foreach ($posts as $p) {
            $wid = (int)$p->webapp_id;
            $hasVideo = ($p->media_type ?? '') === 'video';

            $variants = [
                ['t' => "{$p->coach_name} hat gepostet", 'b' => mb_substr($p->snippet, 0, 60) . '...'],
                ['t' => "Neuer Beitrag von {$p->coach_name}" . ($hasVideo ? " \xF0\x9F\x8E\xAC" : ''), 'b' => mb_substr($p->snippet, 0, 60) . '...'],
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
                if ($this->alreadyPushedToday($wid, (int)$m->user_id, 'coach_post')) continue;
                try {
                    // v1.2: Trigger 'auto_posts' -> User-Preferences werden respektiert
                    // v1.6: Deep-Link auf den konkreten Post statt nur /dashboard
                    $r = $this->push->sendToUser($m->user_id, $wid, [
                        'title' => $v['t'], 'body' => $v['b'], 'icon' => $icon,
                        'tag' => 'coach-post-' . $p->id,
                        'data' => ['url' => '/dashboard?openPost=' . (int)$p->id],
                        'actions' => [['action' => 'open', 'title' => 'Ansehen'], ['action' => 'later', 'title' => "Sp\xC3\xA4ter"]],
                    ], 'auto_posts');
                    if (($r['sent'] ?? 0) > 0) $total++;
                } catch (\Throwable $e) {}
                $this->logEvent($wid, 'coach_post', (int)$p->id, (int)$m->user_id);
            }

            $this->logEvent($wid, 'coach_post', (int)$p->id);
        }
        return $total;
    }

    // ═══ Trigger 2: Gamification (in Lite raus -> kein Trigger noetig, Code laeuft leer) ═══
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

            $reason = $p->reason ?: 'Community-Aktivitaet';
            $totalPts = (int)($p->total_points ?? $p->points);

            try {
                $r = $this->push->sendToUser($uid, $wid, [
                    'title' => "+{$p->points} Punkte verdient! \xF0\x9F\x8E\x89",
                    'body' => "{$reason} — Du hast jetzt {$totalPts} Punkte insgesamt!",
                    'icon' => $this->getIcon($wid),
                    'tag' => 'points-' . date('Ymd'),
                    'data' => ['url' => '/rewards'],
                    'actions' => [['action' => 'open', 'title' => 'Belohnungen'], ['action' => 'later', 'title' => "Sp\xC3\xA4ter"]],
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
        // v1.7: userbezogene Posts ausgeschlossen (Konsistenz — Funnel-Posts
        // haben keinen echten Member als Autor, den man benachrichtigen muesste).
        $reactions = $this->db->query(
            "SELECT l.id, l.post_id, l.user_id as reactor_id, l.reaction_type,
                    p.user_id as post_author_id, p.webapp_id, p.fake_member_id,
                    COALESCE(u.first_name, u.name) as reactor_name
             FROM likes l
             JOIN posts p ON p.id = l.post_id
             JOIN users u ON u.id = l.user_id
             WHERE l.created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)
               AND p.fake_member_id IS NULL
               AND " . PostVisibility::sqlPublicOnly('p') . "
               AND l.user_id != p.user_id
               AND l.id NOT IN (SELECT ref_id FROM community_push_log WHERE event_type = 'reaction' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR))"
        );

        $total = 0;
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
                'love' => "\xE2\x9D\xA4\xEF\xB8\x8F", 'laugh' => "\xF0\x9F\x98\x82", 'fire' => "\xF0\x9F\x94\xA5",
                'clap' => "\xF0\x9F\x91\x8F", 'think' => "\xF0\x9F\xA4\x94", default => "\xF0\x9F\x91\x8D"
            };

            $body = $cnt === 1
                ? "{$first->reactor_name} hat auf deinen Post reagiert"
                : "{$first->reactor_name} und " . ($cnt - 1) . " weitere haben reagiert";

            try {
                // v1.2: Reactions sind Reply-naehe -> Trigger 'replies'
                // v1.6: FIX Deep-Link /dashboard?openPost={id} (Hash hatte keinen Handler)
                $r = $this->push->sendToUser($uid, $wid, [
                    'title' => "{$emoji} Neue Reaktion",
                    'body' => $body,
                    'icon' => $this->getIcon($wid),
                    'tag' => 'reaction-' . $g['post_id'],
                    'data' => ['url' => '/dashboard?openPost=' . $g['post_id']],
                ], 'replies');
                if (($r['sent'] ?? 0) > 0) $total++;
            } catch (\Throwable $e) {}

            foreach ($g['reactions'] as $rx) $this->logEvent($wid, 'reaction', (int)$rx->id, $uid);
        }
        return $total;
    }

    // ═══ Trigger 4: Neue Space-Posts (delegiert) ═══
    private function processSpacePosts(): int
    {
        // v1.7: Konsistenz — ein Funnel-Post koennte theoretisch in einem Space
        // liegen; dann darf der Space-Broadcast ihn ebenfalls nicht aufgreifen.
        $posts = $this->db->query(
            "SELECT p.id, p.webapp_id, p.space_id FROM posts p
             WHERE p.space_id IS NOT NULL AND p.moderation_status = 'approved'
               AND " . PostVisibility::sqlPublicOnly('p') . "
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

    /**
     * v1.5: Prueft ob das Webapp das Upsell-Feature 'unlimited_push_notifications'
     *       freigeschaltet hat. Nutzt FeatureService::hasPurchased() (identisch zu
     *       PushController) — deckt feature_flags + Lifetime + SuperAdmin +
     *       feature_purchases ab. tenant_id wird aus webapp_id aufgeloest,
     *       Ergebnis pro Service-Instance je wid gecacht.
     */
    private function hasUnlimitedPush(int $wid): bool
    {
        if ($wid <= 0) return false;
        if (array_key_exists($wid, $this->unlimitedCache)) return $this->unlimitedCache[$wid];

        $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ? LIMIT 1", [$wid]);
        $tenantId = $row ? (int)($row->tenant_id ?? 0) : 0;
        if ($tenantId <= 0) return $this->unlimitedCache[$wid] = false;

        try {
            $unlimited = (new FeatureService())->hasPurchased($tenantId, 'unlimited_push_notifications');
        } catch (\Throwable $e) {
            error_log('[CommunityPushService] hasUnlimitedPush failed: ' . $e->getMessage());
            $unlimited = false;
        }
        return $this->unlimitedCache[$wid] = $unlimited;
    }

    private function alreadyPushedToday(int $wid, int $userId, string $type): bool
    {
        // v1.3: Upsell 'unlimited_push_notifications' hebt das 1/Tag-Limit auf
        if ($this->hasUnlimitedPush($wid)) return false;

        $r = $this->db->queryOne(
            "SELECT id FROM community_push_log WHERE webapp_id = ? AND user_id = ? AND event_type = ? AND DATE(created_at) = CURDATE()",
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

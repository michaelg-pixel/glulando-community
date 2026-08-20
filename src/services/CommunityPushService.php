<?php
/**
 * glulando.de — CommunityPushService v1.9 (Lite)
 * v1.9 (20.08.2026): UMFRAGE-PUSH. Poll-Posts loesten zwar einen Push aus,
 *       der Body kam aber aus posts.content — bei einer Umfrage steht dort
 *       meist nur "Kurze Umfrage...". Die eigentliche Frage liegt in
 *       metadata.poll.question und blieb unsichtbar. Ergebnis: Push ohne
 *       Anreiz, 0 Stimmen. Neu: Bei erkanntem Poll wird die Frage als Body
 *       gesetzt, Titel "Umfrage von {Coach}", Action "Jetzt abstimmen".
 * v1.8 (06.08.2026): SKALIERUNG. processCoachPosts() verschickte pro Post an
 *       maximal 200 Member (hartes LIMIT) — in einer Community mit 1.000+
 *       Mitgliedern haetten also ueber 80% den Beitrag nie erfahren, ohne
 *       Fehler, ohne Log, einfach still. Bei Traffic aus Meta-Ads ist das
 *       binnen Wochen erreicht.
 *       Neu: Der Versand laeuft ueber MEHRERE Cron-Durchgaenge. Pro Durchlauf
 *       gehen self::BATCH_RECIPIENTS Pushes raus; wer schon dran war, steht in
 *       community_push_log und wird beim naechsten Lauf uebersprungen. Erst
 *       wenn niemand mehr offen ist, wird der Post per Abschluss-Marker
 *       (user_id = 0) geschlossen.
 *       Damit einher: Post-Fenster von 10 Minuten auf 6 Stunden erweitert —
 *       ein Broadcast an 5.000 Member braucht bei 300/Minute rund 17 Minuten
 *       und war im alten 10-Minuten-Fenster mittendrin aus der Auswahl
 *       gefallen. Der Abschluss-Marker (nicht die Zeit) beendet den Versand.
 *       Ebenfalls entfernt: das Zeitfenster in der Marker-Pruefung. Es war auf
 *       1 Stunde begrenzt — ein Post haette danach erneut verschickt werden
 *       koennen. Bei 10-Minuten-Fenster fiel das nie auf.
 * v1.7 (06.08.2026): + Ausschluss userbezogener Posts (posts.visible_user_id)
 *       in processCoachPosts(), processReactions() und processSpacePosts().
 *       Workshop-Funnel-Posts werden vom Admin-Account angelegt und haetten
 *       sonst eine Push-Welle an die gesamte Community ausgeloest —
 *       inklusive Titel und Textauszug des personalisierten Pitch-Posts.
 * v1.6: FIX — Reaction-Push linkte auf /dashboard#post-{id} (kein Handler).
 * v1.5: hasUnlimitedPush() nutzt FeatureService::hasPurchased().
 * v1.4: Typo-Fix "Pinke" -> "Punkte".
 * v1.3: Feature-Gate 'unlimited_push_notifications' (DS24 690169).
 * v1.2: Trigger-Mapping fuer User-Push-Preferences.
 * v1.1: Bugfix — Coach-Post Log per User + Umlaut-Fix.
 * v1.0: Coach-Posts, Gamification, Reactions, Space-Posts Push
 *
 * Minutely Cron. Duplikat-Schutz: community_push_log (auto-created).
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityPushService
{
    /** Empfaenger pro Cron-Durchlauf und Post. Rest folgt in der naechsten Minute. */
    private const BATCH_RECIPIENTS = 300;

    /** Wie lange ein Post nach Erstellung noch ausgeliefert wird. */
    private const POST_WINDOW_HOURS = 6;

    /** Wie viele Posts gleichzeitig in Zustellung sein duerfen. */
    private const MAX_POSTS_PER_RUN = 3;

    private Database $db;
    private PushService $push;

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
        // Offene Posts: im Fenster, noch ohne Abschluss-Marker (user_id = 0).
        // Der Marker ist bewusst OHNE Zeitgrenze — sonst koennte ein Post nach
        // Ablauf der Frist ein zweites Mal verschickt werden.
        $posts = $this->db->query(
            "SELECT p.id, p.webapp_id, p.user_id, LEFT(p.content, 80) as snippet,
                    COALESCE(p.display_name_override, u.first_name, u.name) as coach_name,
                    p.media_type, p.metadata
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.space_id IS NULL AND p.chat_room_id IS NULL
               AND p.fake_member_id IS NULL
               AND " . PostVisibility::sqlPublicOnly('p') . "
               AND u.role IN ('admin','superadmin')
               AND p.created_at > DATE_SUB(NOW(), INTERVAL " . self::POST_WINDOW_HOURS . " HOUR)
               AND p.moderation_status = 'approved'
               AND NOT EXISTS (
                     SELECT 1 FROM community_push_log l
                     WHERE l.event_type = 'coach_post' AND l.user_id = 0 AND l.ref_id = p.id
               )
             ORDER BY p.created_at ASC
             LIMIT " . self::MAX_POSTS_PER_RUN
        );

        $total = 0;
        foreach ($posts as $p) {
            $wid = (int)$p->webapp_id;
            $hasVideo = ($p->media_type ?? '') === 'video';
            $pollQuestion = $this->extractPollQuestion($p->metadata ?? null);

            if ($pollQuestion !== null) {
                // Umfrage: Die Frage steht in metadata.poll.question, nicht im
                // Post-Text. Ohne diesen Zweig lautete der Push nur
                // "Kurze Umfrage..." — kein Grund zum Antippen.
                $v = [
                    't' => "\xF0\x9F\x93\x8A Umfrage von {$p->coach_name}",
                    'b' => mb_substr($pollQuestion, 0, 90) . (mb_strlen($pollQuestion) > 90 ? '...' : ''),
                ];
                $actions = [
                    ['action' => 'open', 'title' => 'Jetzt abstimmen'],
                    ['action' => 'later', 'title' => "Sp\xC3\xA4ter"],
                ];
            } else {
                $variants = [
                    ['t' => "{$p->coach_name} hat gepostet", 'b' => mb_substr($p->snippet, 0, 60) . '...'],
                    ['t' => "Neuer Beitrag von {$p->coach_name}" . ($hasVideo ? " \xF0\x9F\x8E\xAC" : ''), 'b' => mb_substr($p->snippet, 0, 60) . '...'],
                ];
                $v = $variants[array_rand($variants)];
                $actions = [
                    ['action' => 'open', 'title' => 'Ansehen'],
                    ['action' => 'later', 'title' => "Sp\xC3\xA4ter"],
                ];
            }
            $icon = $this->getIcon($wid);

            // v1.8: Nur Member, die fuer DIESEN Post noch nicht dran waren.
            // community_push_log ist damit gleichzeitig Fortschrittsanzeige.
            $members = $this->db->query(
                "SELECT ucm.user_id FROM user_community_memberships ucm
                 WHERE ucm.webapp_id = ? AND ucm.user_id != ?
                 AND ucm.user_id NOT IN (
                       SELECT u2.id FROM users u2
                       WHERE u2.role IN ('admin','superadmin')
                         AND u2.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                 )
                 AND NOT EXISTS (
                       SELECT 1 FROM community_push_log l
                       WHERE l.event_type = 'coach_post' AND l.ref_id = ? AND l.user_id = ucm.user_id
                 )
                 LIMIT " . self::BATCH_RECIPIENTS,
                [$wid, (int)$p->user_id, $wid, (int)$p->id]
            );

            foreach ($members as $m) {
                // Log IMMER schreiben — auch wenn uebersprungen. Sonst wuerde
                // derselbe Member in jedem Durchlauf erneut geprueft und der
                // Broadcast kaeme nie ans Ende.
                if (!$this->alreadyPushedToday($wid, (int)$m->user_id, 'coach_post')) {
                    try {
                        $r = $this->push->sendToUser($m->user_id, $wid, [
                            'title' => $v['t'], 'body' => $v['b'], 'icon' => $icon,
                            'tag' => 'coach-post-' . $p->id,
                            'data' => ['url' => '/dashboard?openPost=' . (int)$p->id],
                            'actions' => $actions,
                        ], 'auto_posts');
                        if (($r['sent'] ?? 0) > 0) $total++;
                    } catch (\Throwable $e) {}
                }
                $this->logEvent($wid, 'coach_post', (int)$p->id, (int)$m->user_id);
            }

            // Abschluss nur, wenn dieser Durchlauf die Liste leer geraeumt hat.
            if (count($members) < self::BATCH_RECIPIENTS) {
                $this->logEvent($wid, 'coach_post', (int)$p->id);
            }
        }
        return $total;
    }

    // ═══ Trigger 2: Gamification ═══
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
     * Liest metadata.poll.question. Gibt null zurueck, wenn der Post keine
     * Umfrage ist. Akzeptiert JSON-String (PDO) und bereits dekodierte Werte.
     */
    private function extractPollQuestion($metadata): ?string
    {
        if (empty($metadata)) return null;

        if (is_string($metadata)) {
            $meta = json_decode($metadata, true);
        } elseif (is_object($metadata)) {
            $meta = json_decode(json_encode($metadata), true);
        } elseif (is_array($metadata)) {
            $meta = $metadata;
        } else {
            return null;
        }
        if (!is_array($meta) || !isset($meta['poll']) || !is_array($meta['poll'])) return null;

        $q = trim((string)($meta['poll']['question'] ?? ''));
        return $q !== '' ? $q : null;
    }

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

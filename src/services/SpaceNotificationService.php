<?php
/**
 * glulando.de — SpaceNotificationService v1.0
 * Push-Benachrichtigungen fuer Space-Posts:
 *
 * PAID SPACES:  Alle zahlenden Members bekommen Push bei neuem Coach-Post
 * FREE SPACES:  Space-Mitglieder bekommen Push bei High-Engagement Posts
 * NON-MEMBERS:  Optional Teaser-Push an Nicht-Mitglieder (Paid Spaces) fuer Upsell
 *
 * Duplikat-Schutz: Max 1 Push pro Space pro Tag pro User
 * Ruhezeiten: 22-08 Uhr (via SmartPushService)
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceNotificationService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Wird aufgerufen wenn ein neuer Post in einem Space erstellt wird */
    public function onNewSpacePost(int $postId, int $webappId, int $spaceId): array
    {
        $stats = ['member_pushes' => 0, 'teaser_pushes' => 0];

        $space = $this->db->queryOne(
            "SELECT name, access_type, price_eur, price_interval FROM community_spaces WHERE id = ?",
            [$spaceId]
        );
        if (!$space) return $stats;

        $post = $this->db->queryOne(
            "SELECT p.content, p.media_type, COALESCE(p.display_name_override, u.first_name, u.name) as author_name
             FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?",
            [$postId]
        );
        if (!$post) return $stats;

        $isPaid = in_array($space->access_type, ['paid', 'credits']);

        if ($isPaid) {
            $stats['member_pushes'] = $this->pushToMembers($webappId, $spaceId, $space, $post);
            $stats['teaser_pushes'] = $this->pushTeaserToNonMembers($webappId, $spaceId, $space);
        } else {
            // Free Spaces: Nur bei Posts mit Substanz (>100 Zeichen)
            if (mb_strlen($post->content ?? '') > 100) {
                $stats['member_pushes'] = $this->pushToMembers($webappId, $spaceId, $space, $post);
            }
        }

        return $stats;
    }

    /** Push an alle zahlenden/aktiven Space-Mitglieder */
    private function pushToMembers(int $wid, int $spaceId, object $space, object $post): int
    {
        $members = $this->db->query(
            "SELECT sm.user_id FROM community_space_members sm
             WHERE sm.space_id = ? AND sm.payment_status = 'active'
             AND sm.user_id NOT IN (
                 SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin'
             )",
            [$spaceId, $wid]
        );
        if (empty($members)) return 0;

        $push = new PushService();
        $iconUrl = $this->resolvePushIcon($wid);
        $isPaid = in_array($space->access_type, ['paid', 'credits']);
        $hasVideo = ($post->media_type ?? '') === 'video';

        // Varianten
        $variants = $isPaid ? [
            ['t' => "\u{1F451} {$space->name}", 'b' => "Neuer Premium-Beitrag von {$post->author_name}" . ($hasVideo ? ' \u{1F3AC}' : '')],
            ['t' => "Exklusiv: {$space->name}", 'b' => mb_substr($post->content ?? '', 0, 80) . '...'],
        ] : [
            ['t' => "Neues in #{$space->name}", 'b' => "{$post->author_name}: " . mb_substr($post->content ?? '', 0, 60) . '...'],
        ];
        $v = $variants[array_rand($variants)];

        $payload = [
            'title' => $v['t'],
            'body' => $v['b'],
            'icon' => $iconUrl,
            'badge' => '/assets/img/icon-72.png',
            'tag' => 'space-' . $spaceId,
            'renotify' => true,
            'data' => ['url' => '/spaces/' . $spaceId],
            'actions' => [
                ['action' => 'open', 'title' => 'Ansehen'],
                ['action' => 'later', 'title' => 'Sp\u00E4ter'],
            ],
        ];
        if ($isPaid) $payload['requireInteraction'] = true;

        $sent = 0;
        foreach ($members as $m) {
            // Max 1 Space-Push pro Tag pro User
            $today = $this->db->queryOne(
                "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = 'space_post'
                 AND DATE(scheduled_at) = CURDATE() AND status IN ('scheduled','sent')",
                [$wid, $m->user_id]
            );
            if ($today) continue;

            try {
                $result = $push->sendToUser($m->user_id, $wid, $payload);
                if (($result['sent'] ?? 0) > 0) $sent++;
            } catch (\Throwable $e) {}

            // Log fuer Duplikat-Schutz
            $this->db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, scheduled_at, status, sent_at)
                 VALUES (?, ?, 'space_post', ?, ?, ?, NOW(), 'sent', NOW())",
                [$wid, $m->user_id, $v['t'], $v['b'], '/spaces/' . $spaceId]
            );
        }

        return $sent;
    }

    /** Teaser-Push an Nicht-Mitglieder fuer Paid Spaces (Upsell) */
    private function pushTeaserToNonMembers(int $wid, int $spaceId, object $space): int
    {
        // Max 1 Teaser pro Woche pro Space
        $recentTeaser = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND push_type = 'space_teaser'
             AND action_url = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) LIMIT 1",
            [$wid, '/spaces/' . $spaceId . '/preview']
        );
        if ($recentTeaser) return 0;

        // Community-Members die NICHT im Space sind
        $nonMembers = $this->db->query(
            "SELECT ucm.user_id FROM user_community_memberships ucm
             WHERE ucm.webapp_id = ? AND ucm.user_id NOT IN (
                 SELECT sm.user_id FROM community_space_members sm WHERE sm.space_id = ?
             )
             ORDER BY RAND() LIMIT 20",
            [$wid, $spaceId]
        );
        if (empty($nonMembers)) return 0;

        $push = new PushService();
        $iconUrl = $this->resolvePushIcon($wid);
        $priceLabel = number_format((float)$space->price_eur, 2, ',', '.') . ' \u20AC';

        $payload = [
            'title' => "\u{1F48E} Exklusiv: {$space->name}",
            'body' => "Neuer Premium-Content verf\u00FCgbar. Ab {$priceLabel} dabei sein!",
            'icon' => $iconUrl,
            'tag' => 'space-teaser-' . $spaceId,
            'data' => ['url' => '/spaces/' . $spaceId . '/preview'],
            'actions' => [
                ['action' => 'open', 'title' => 'Reinschauen'],
                ['action' => 'later', 'title' => 'Sp\u00E4ter'],
            ],
        ];

        $sent = 0;
        foreach ($nonMembers as $nm) {
            try {
                $result = $push->sendToUser($nm->user_id, $wid, $payload);
                if (($result['sent'] ?? 0) > 0) $sent++;
            } catch (\Throwable $e) {}
        }

        if ($sent > 0) {
            $this->db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, scheduled_at, status, sent_at)
                 VALUES (?, 0, 'space_teaser', ?, ?, ?, NOW(), 'sent', NOW())",
                [$wid, $payload['title'], $payload['body'], '/spaces/' . $spaceId . '/preview']
            );
        }

        return $sent;
    }

    private function resolvePushIcon(int $wid): string
    {
        $row = $this->db->queryOne("SELECT push_icon_url FROM webapps WHERE id = ?", [$wid]);
        return ($row && !empty($row->push_icon_url)) ? $row->push_icon_url : '/assets/img/icon-192.png';
    }
}

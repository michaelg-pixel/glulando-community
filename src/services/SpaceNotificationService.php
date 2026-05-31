<?php
/**
 * glulando.de — SpaceNotificationService v1.2
 * v1.2: FIX — Push-Ziel-URL /spaces/{id} fuehrte in der SPA auf
 *        "Seite nicht gefunden" (Route existiert nicht). Korrekte
 *        Deep-Link-URL ist /dashboard?openSpace={id} (siehe
 *        community-wa-open-space-from-url.js). Teaser analog.
 *        Dedup-Marker fuer Teaser bleibt via action_url-Suffix erhalten.
 * v1.1: Bugfix — Unicode UTF-8 Bytes statt kaputter Escape-Sequenzen
 * v1.0: Push fuer Space-Posts (Paid + Free + Teaser Upsell)
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceNotificationService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function spaceUrl(int $spaceId): string
    {
        return '/dashboard?openSpace=' . $spaceId;
    }

    public function onNewSpacePost(int $postId, int $webappId, int $spaceId): array
    {
        $stats = ['member_pushes' => 0, 'teaser_pushes' => 0];
        $space = $this->db->queryOne("SELECT name, access_type, price_eur, price_interval FROM community_spaces WHERE id = ?", [$spaceId]);
        if (!$space) return $stats;
        $post = $this->db->queryOne("SELECT p.content, p.media_type, COALESCE(p.display_name_override, u.first_name, u.name) as author_name FROM posts p JOIN users u ON u.id = p.user_id WHERE p.id = ?", [$postId]);
        if (!$post) return $stats;

        $isPaid = in_array($space->access_type, ['paid', 'credits']);
        if ($isPaid) {
            $stats['member_pushes'] = $this->pushToMembers($webappId, $spaceId, $space, $post);
            $stats['teaser_pushes'] = $this->pushTeaserToNonMembers($webappId, $spaceId, $space);
        } else {
            if (mb_strlen($post->content ?? '') > 100) {
                $stats['member_pushes'] = $this->pushToMembers($webappId, $spaceId, $space, $post);
            }
        }
        return $stats;
    }

    private function pushToMembers(int $wid, int $spaceId, object $space, object $post): int
    {
        $members = $this->db->query(
            "SELECT sm.user_id FROM community_space_members sm
             WHERE sm.space_id = ? AND sm.payment_status = 'active'
             AND sm.user_id NOT IN (SELECT u.id FROM users u WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND u.role = 'admin')",
            [$spaceId, $wid]
        );
        if (empty($members)) return 0;

        $push = new PushService();
        $iconUrl = $this->resolvePushIcon($wid);
        $isPaid = in_array($space->access_type, ['paid', 'credits']);
        $hasVideo = ($post->media_type ?? '') === 'video';
        $targetUrl = $this->spaceUrl($spaceId);

        // v1.1: UTF-8 Bytes statt kaputter Escapes
        $videoTag = $hasVideo ? " \xF0\x9F\x8E\xAC" : '';
        $variants = $isPaid ? [
            ['t' => "\xF0\x9F\x91\x91 {$space->name}", 'b' => "Neuer Premium-Beitrag von {$post->author_name}{$videoTag}"],
            ['t' => "Exklusiv: {$space->name}", 'b' => mb_substr($post->content ?? '', 0, 80) . '...'],
        ] : [
            ['t' => "Neues in #{$space->name}", 'b' => "{$post->author_name}: " . mb_substr($post->content ?? '', 0, 60) . '...'],
        ];
        $v = $variants[array_rand($variants)];

        $payload = [
            'title' => $v['t'], 'body' => $v['b'], 'icon' => $iconUrl,
            'badge' => '/assets/img/icon-72.png', 'tag' => 'space-' . $spaceId,
            'renotify' => true, 'data' => ['url' => $targetUrl],
            'actions' => [
                ['action' => 'open', 'title' => 'Ansehen'],
                ['action' => 'later', 'title' => "Sp\xC3\xA4ter"],
            ],
        ];
        if ($isPaid) $payload['requireInteraction'] = true;

        $sent = 0;
        foreach ($members as $m) {
            $today = $this->db->queryOne(
                "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = 'space_post' AND DATE(scheduled_at) = CURDATE() AND status IN ('scheduled','sent')",
                [$wid, $m->user_id]
            );
            if ($today) continue;

            try {
                $result = $push->sendToUser($m->user_id, $wid, $payload);
                if (($result['sent'] ?? 0) > 0) $sent++;
            } catch (\Throwable $e) {}

            $this->db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, scheduled_at, status, sent_at) VALUES (?, ?, 'space_post', ?, ?, ?, NOW(), 'sent', NOW())",
                [$wid, $m->user_id, $v['t'], $v['b'], $targetUrl]
            );
        }
        return $sent;
    }

    private function pushTeaserToNonMembers(int $wid, int $spaceId, object $space): int
    {
        // Dedup-Marker behaelt eindeutigen Suffix, Deep-Link zeigt aber auf gueltige Route.
        $dedupUrl = $this->spaceUrl($spaceId) . '&teaser=1';
        $recentTeaser = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND push_type = 'space_teaser' AND action_url = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) LIMIT 1",
            [$wid, $dedupUrl]
        );
        if ($recentTeaser) return 0;

        $nonMembers = $this->db->query(
            "SELECT ucm.user_id FROM user_community_memberships ucm WHERE ucm.webapp_id = ? AND ucm.user_id NOT IN (SELECT sm.user_id FROM community_space_members sm WHERE sm.space_id = ?) ORDER BY RAND() LIMIT 20",
            [$wid, $spaceId]
        );
        if (empty($nonMembers)) return 0;

        $push = new PushService();
        $iconUrl = $this->resolvePushIcon($wid);
        // v1.1: UTF-8 Euro-Zeichen
        $priceLabel = number_format((float)$space->price_eur, 2, ',', '.') . " \xE2\x82\xAC";

        $payload = [
            'title' => "\xF0\x9F\x92\x8E Exklusiv: {$space->name}",
            'body' => "Neuer Premium-Content verf\xC3\xBCgbar. Ab {$priceLabel} dabei sein!",
            'icon' => $iconUrl, 'tag' => 'space-teaser-' . $spaceId,
            'data' => ['url' => $this->spaceUrl($spaceId)],
            'actions' => [
                ['action' => 'open', 'title' => 'Reinschauen'],
                ['action' => 'later', 'title' => "Sp\xC3\xA4ter"],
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
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, scheduled_at, status, sent_at) VALUES (?, 0, 'space_teaser', ?, ?, ?, NOW(), 'sent', NOW())",
                [$wid, $payload['title'], $payload['body'], $dedupUrl]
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

<?php
/**
 * glulando.de — Super Like Controller v1.2
 * v1.2: + Push-Notification an Post-Autor + Batch-Endpoint /posts/super-reactions
 *        fuer Frontend-Anzeige (wer hat super-reagiert)
 * v1.1: Wendet einen super_like_voucher (aus user_perks) auf einen Post an.
 *
 * Endpoints:
 *  POST  /api/v1/posts/{id}/super-like      — Super-Reaktion setzen (verbraucht Voucher)
 *  GET   /api/v1/me/super-like-status       — Voucher verfuegbar?
 *  GET   /api/v1/posts/super-reactions      — Batch: super-likers fuer ?ids=1,2,3
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class SuperLikeController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $count = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'super_like_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())",
            [$user->sub, $webapp->id]
        );
        Response::success(['available_vouchers' => (int)$count->c]);
    }

    /**
     * Batch-Endpoint: pro Post-ID super-Liker (Top 3 + Count + my_super)
     * GET /posts/super-reactions?ids=1,2,3
     * Output: { "1": {count:2, my:false, users:[{id,name,avatar}, ...]}, ... }
     */
    public function batch(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $idsParam = $_GET['ids'] ?? ($params['ids'] ?? '');
        $ids = array_filter(array_map('intval', explode(',', (string)$idsParam)));
        if (empty($ids) || count($ids) > 50) Response::success(['posts' => (object)[]]);

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->query(
            "SELECT l.post_id, l.user_id, u.name, u.avatar_url, l.created_at
             FROM likes l
             LEFT JOIN users u ON u.id = l.user_id
             WHERE l.post_id IN ($placeholders) AND l.reaction_type = 'super'
             ORDER BY l.created_at DESC",
            $ids
        );

        $result = [];
        foreach ($ids as $id) $result[(string)$id] = ['count' => 0, 'my' => false, 'users' => []];

        foreach ($rows as $r) {
            $pid = (string)$r->post_id;
            if (!isset($result[$pid])) continue;
            $result[$pid]['count']++;
            if ((int)$r->user_id === (int)$user->sub) $result[$pid]['my'] = true;
            if (count($result[$pid]['users']) < 5) {
                $result[$pid]['users'][] = [
                    'id'     => (int)$r->user_id,
                    'name'   => (string)($r->name ?? 'Mitglied'),
                    'avatar' => $r->avatar_url ?? null,
                ];
            }
        }

        Response::success(['posts' => $result]);
    }

    public function apply(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, webapp_id, content FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) Response::error('Post nicht gefunden.', 404);
        if ((int)$post->webapp_id !== (int)$webapp->id) Response::error('Falsche Community.', 403);
        if ((int)$post->user_id === (int)$user->sub) Response::error('Du kannst eigene Posts nicht super-liken.', 422);

        $voucher = $this->db->queryOne(
            "SELECT id, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'super_like_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) Response::error('Keine Super-Reaktion verfuegbar.', 422);

        $existing = $this->db->queryOne(
            "SELECT id FROM likes WHERE post_id = ? AND user_id = ?",
            [$postId, $user->sub]
        );
        if ($existing) {
            $this->db->execute(
                "UPDATE likes SET reaction_type = 'super', created_at = NOW() WHERE id = ?",
                [$existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO likes (post_id, user_id, reaction_type, created_at) VALUES (?, ?, 'super', NOW())",
                [$postId, $user->sub]
            );
            $this->db->execute("UPDATE posts SET likes_count = likes_count + 1 WHERE id = ?", [$postId]);
        }

        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $meta['applied_to_post'] = $postId;
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $voucher->id]
        );

        // Push an Post-Autor + In-App-Notification
        try {
            $liker = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$user->sub]);
            $likerName = (string)($liker->name ?? 'Jemand');

            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'super_like', ?, ?, '/feed')",
                [
                    (int)$post->user_id,
                    (int)$webapp->id,
                    "\u{2728} Super-Reaktion!",
                    $likerName . ' hat deinen Post super-bewertet.'
                ]
            );

            $push = new PushService();
            $push->sendToUser((int)$post->user_id, (int)$webapp->id, [
                'title' => "\u{2728} Super-Reaktion!",
                'body'  => $likerName . ' hat deinen Post super-bewertet.',
                'data'  => ['url' => '/feed', 'post_id' => $postId],
            ], 'replies');
        } catch (\Throwable $e) {
            error_log('[SuperLike push] ' . $e->getMessage());
        }

        Response::success([
            'post_id' => $postId,
            'reaction_type' => 'super',
        ], "Super-Reaktion gesetzt! \u{2728}");
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}

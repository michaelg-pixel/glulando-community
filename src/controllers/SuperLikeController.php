<?php
/**
 * glulando.de — Super Like Controller
 * Wendet einen super_like_voucher (aus user_perks) auf einen Post an.
 * Setzt reaction_type='super' in likes-Tabelle und konsumiert den Voucher.
 *
 * Endpoints:
 *  POST  /api/v1/posts/{id}/super-like  — Super-Reaktion setzen (verbraucht Voucher)
 *  GET   /api/v1/me/super-like-status   — Voucher verfuegbar?
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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

    public function apply(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, webapp_id FROM posts WHERE id = ?",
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

        // Existing-Like updaten oder neu anlegen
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

        // Voucher konsumieren — Meta PHP-seitig sicher mergen
        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $meta['applied_to_post'] = $postId;
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $voucher->id]
        );

        Response::success([
            'post_id' => $postId,
            'reaction_type' => 'super',
        ], 'Super-Reaktion gesetzt! \u{2728}');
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

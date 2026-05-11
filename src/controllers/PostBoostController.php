<?php
/**
 * glulando.de — Post Boost Controller v1.1
 * v1.1: + FIFO-Limit: max. 3 gleichzeitige Boosts pro Community.
 *         Bei vollen Slots wird der älteste laufende Boost beendet.
 *       + status() liefert active_boost_count + free_slots + max_slots.
 *
 * Wendet einen post_boost_voucher (aus user_perks) auf einen eigenen Post an.
 * Effekt: 24h Pin im Feed + goldenes Highlight im Frontend.
 *
 * Endpoints:
 *  POST   /api/v1/posts/{id}/boost           — Boost auf eigenen Post anwenden
 *  POST   /api/v1/posts/{id}/boost/cancel    — Boost vorzeitig beenden (eigener Post)
 *  GET    /api/v1/posts/boosted?ids=1,2,3    — Welche Posts sind aktuell aktiv geboostet
 *  GET    /api/v1/me/boost-status            — Habe ich aktive Voucher? + laufende Boosts
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PostBoostController
{
    private Database $db;
    private const BOOST_HOURS = 24;
    private const MAX_ACTIVE_BOOSTS = 3;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Boost anwenden ────────────────────────────────────
    public function apply(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, webapp_id, is_pinned, boost_until FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post)                                  Response::error('Post nicht gefunden.', 404);
        if ((int)$post->user_id !== (int)$user->sub) Response::error('Du kannst nur eigene Posts boosten.', 403);
        if ((int)$post->webapp_id !== (int)$webapp->id) Response::error('Falsche Community.', 403);

        // Bereits aktiv?
        if (!empty($post->boost_until) && strtotime($post->boost_until) > time()) {
            Response::error('Dieser Post ist bereits geboostet.', 409);
        }

        // Aktiven Voucher finden
        $voucher = $this->db->queryOne(
            "SELECT id, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'post_boost_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) Response::error('Kein Boost-Gutschein verfuegbar. Loese zuerst einen Boost-Reward ein.', 422);

        // ── FIFO-Limit: max. 3 gleichzeitige Boosts pro Community ──
        // Bei vollen Slots wird der älteste laufende Boost beendet
        // (kleinstes boost_until = lief am längsten / kommt zuerst).
        $active = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM posts WHERE webapp_id = ? AND boost_until > NOW()",
            [$webapp->id]
        );
        $bumpedPostId = null;
        if ((int)$active->c >= self::MAX_ACTIVE_BOOSTS) {
            $oldest = $this->db->queryOne(
                "SELECT id FROM posts WHERE webapp_id = ? AND boost_until > NOW()
                 ORDER BY boost_until ASC LIMIT 1",
                [$webapp->id]
            );
            if ($oldest) {
                $this->db->execute(
                    "UPDATE posts SET is_pinned = 0, boost_until = NULL WHERE id = ?",
                    [$oldest->id]
                );
                $bumpedPostId = (int)$oldest->id;
            }
        }

        // Voucher konsumieren + Boost setzen
        $until = date('Y-m-d H:i:s', time() + self::BOOST_HOURS * 3600);

        // Meta sicher mergen (PHP-seitig statt JSON_SET wegen Type-Cast-Issues bei NULL)
        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $meta['applied_to_post'] = $postId;

        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $voucher->id]
        );
        $this->db->execute(
            "UPDATE posts SET is_pinned = 1, boost_until = ?, last_activity_at = NOW() WHERE id = ?",
            [$until, $postId]
        );

        $msg = 'Boost aktiv! Dein Post ist jetzt 24 Stunden ganz oben.';
        if ($bumpedPostId !== null) {
            $msg .= ' (Ältester Boost wurde beendet — max. ' . self::MAX_ACTIVE_BOOSTS . ' gleichzeitig.)';
        }

        Response::success([
            'post_id'     => $postId,
            'boost_until' => $until,
            'duration_h'  => self::BOOST_HOURS,
            'bumped'      => $bumpedPostId,
            'max_slots'   => self::MAX_ACTIVE_BOOSTS,
        ], $msg);
    }

    // ─── Boost vorzeitig beenden ───────────────────────────
    public function cancel(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, boost_until FROM posts WHERE id = ? AND webapp_id = ?",
            [$postId, $webapp->id]
        );
        if (!$post) Response::error('Post nicht gefunden.', 404);
        if ((int)$post->user_id !== (int)$user->sub) Response::error('Nur eigene Posts.', 403);
        if (empty($post->boost_until)) Response::error('Post ist nicht geboostet.', 422);

        $this->db->execute("UPDATE posts SET is_pinned = 0, boost_until = NULL WHERE id = ?", [$postId]);
        Response::success(null, 'Boost beendet.');
    }

    // ─── Boost-Status fuer Liste von Post-IDs ──────────────
    public function boosted(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $idsRaw = $_GET['ids'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
        if (empty($ids)) { Response::success(['boosted' => []]); return; }
        $ids = array_slice(array_unique($ids), 0, 100);
        $ph  = implode(',', array_fill(0, count($ids), '?'));

        $rows = $this->db->query(
            "SELECT id, boost_until, user_id FROM posts
             WHERE webapp_id = ? AND id IN ({$ph})
               AND boost_until IS NOT NULL AND boost_until > NOW()",
            array_merge([$webapp->id], $ids)
        );
        $boosted = array_map(function($r) use ($user){
            return [
                'id'          => (int)$r->id,
                'boost_until' => $r->boost_until,
                'is_mine'     => ((int)$r->user_id === (int)$user->sub),
            ];
        }, $rows);
        Response::success(['boosted' => $boosted]);
    }

    // ─── Eigener Status: Voucher + laufende Boosts + Slots ─
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();

        $voucherCount = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'post_boost_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())",
            [$user->sub, $webapp->id]
        );

        $activeBoosts = $this->db->query(
            "SELECT id, boost_until FROM posts
             WHERE user_id = ? AND webapp_id = ?
               AND boost_until IS NOT NULL AND boost_until > NOW()
             ORDER BY boost_until ASC LIMIT 5",
            [$user->sub, $webapp->id]
        );

        // Community-weiter Slot-Status
        $activeCount = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM posts WHERE webapp_id = ? AND boost_until > NOW()",
            [$webapp->id]
        );

        Response::success([
            'available_vouchers' => (int)$voucherCount->c,
            'active_boosts'      => $activeBoosts,
            'active_boost_count' => (int)$activeCount->c,
            'max_slots'          => self::MAX_ACTIVE_BOOSTS,
            'free_slots'         => max(0, self::MAX_ACTIVE_BOOSTS - (int)$activeCount->c),
        ]);
    }

    // ─── Cleanup-Endpoint (Cron) ───────────────────────────
    public function cleanup(array $params): void
    {
        $secret = $_GET['secret'] ?? '';
        $expected = $_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?? '';
        if (!$expected || $secret !== $expected) Response::error('Unauthorized', 401);

        $this->db->execute(
            "UPDATE posts SET is_pinned = 0, boost_until = NULL
             WHERE boost_until IS NOT NULL AND boost_until <= NOW()"
        );
        Response::success(['cleaned' => 'ok']);
    }

    // ─── Helpers ───────────────────────────────────────────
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

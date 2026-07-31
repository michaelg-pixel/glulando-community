<?php
/**
 * glulando.de — Post Boost Controller v1.4
 *
 * v1.4 (2026-07-31): BOOST LAEUFT JETZT WIRKLICH AB + POSITION BLEIBT ERHALTEN.
 *   Problem: apply() setzte is_pinned=1 UND last_activity_at=NOW().
 *     - is_pinned wurde ausschliesslich vom Cron-Endpoint /boost/cleanup
 *       zurueckgesetzt — dafuer existiert aber kein Cron-Job. Der Post blieb
 *       daher dauerhaft ganz oben im Feed, auch Tage nach Boost-Ende.
 *     - last_activity_at=NOW() verschob den Post zusaetzlich permanent nach
 *       vorne, statt ihn nach Ablauf an seine urspruengliche Feed-Position
 *       zurueckkehren zu lassen.
 *   Fix:
 *     (a) last_activity_at wird NICHT mehr angefasst -> nach Ablauf sortiert
 *         der Post wieder nach seinem echten Zeitstempel (Original-Position).
 *     (b) Der vorherige is_pinned-Wert wird in metadata.boost_prev_pinned
 *         gesichert und bei Ablauf / Cancel / FIFO-Bump exakt wiederhergestellt.
 *         Echte Admin-Pins ueberleben einen Boost damit jetzt.
 *     (c) expireDue(): abgelaufene Boosts werden bei JEDEM Boost-Endpoint
 *         lazy aufgeraeumt — kein Cron noetig. /posts/boosted wird vom Feed
 *         ohnehin minuetlich gepollt (member-post-boost-cf-patch.js).
 *     (d) Ablaufzeit via DATE_ADD(NOW(), INTERVAL 24 HOUR) statt PHP-date().
 *         PHP-web laeuft auf Europe/Berlin, MySQL auf UTC -> der Boost lief
 *         real 26 statt 24 Stunden.
 *   Kein Schema-Change (metadata-JSON existiert bereits).
 *
 * v1.3: + Notification an FIFO-verdraengten Member nach Boost-Bump.
 * v1.2: ATOMARE TRANSAKTION um Voucher-Konsum + Post-Update + FIFO-Bump.
 * v1.1: FIFO-Limit max. 3 gleichzeitige Boosts pro Community + Slot-Info.
 *
 * Endpoints:
 *  POST   /api/v1/posts/{id}/boost
 *  POST   /api/v1/posts/{id}/boost/cancel
 *  GET    /api/v1/posts/boosted?ids=1,2,3
 *  GET    /api/v1/me/boost-status
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PostBoostController
{
    private Database $db;
    private const BOOST_HOURS = 24;
    private const MAX_ACTIVE_BOOSTS = 3;
    private const REFUND_VOUCHER_DAYS = 30;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Boost anwenden ────────────────────────────────────
    public function apply(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $this->expireDue();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, webapp_id, is_pinned, boost_until FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post)                                  Response::error('Post nicht gefunden.', 404);
        if ((int)$post->user_id !== (int)$user->sub) Response::error('Du kannst nur eigene Posts boosten.', 403);
        if ((int)$post->webapp_id !== (int)$webapp->id) Response::error('Falsche Community.', 403);

        if (!empty($post->boost_until)) {
            Response::error('Dieser Post ist bereits geboostet.', 409);
        }

        // Voucher finden (noch NICHT konsumieren)
        $voucher = $this->db->queryOne(
            "SELECT id, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'post_boost_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) Response::error('Kein Boost-Gutschein verfuegbar. Loese zuerst einen Boost-Reward ein.', 422);

        // Aktuellen Slot-Count holen
        $active = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM posts WHERE webapp_id = ? AND boost_until > NOW()",
            [$webapp->id]
        );

        // v1.4: Ablaufzeit aus DB-Zeit ableiten (PHP=Berlin, MySQL=UTC).
        $untilRow = $this->db->queryOne(
            "SELECT DATE_ADD(NOW(), INTERVAL " . self::BOOST_HOURS . " HOUR) AS u"
        );
        $until = $untilRow->u ?? date('Y-m-d H:i:s', time() + self::BOOST_HOURS * 3600);

        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $meta['applied_to_post'] = $postId;

        // ═══════════════════════════════════════════════════════════
        // ATOMARE TRANSAKTION: FIFO-Bump + Refund + Voucher-Konsum
        // + Post-Boost. Failed irgendein Schritt → Rollback → keine
        // "Geistervouchers" und keine Halb-Boosts.
        // ═══════════════════════════════════════════════════════════
        $bumpedPostId = null;
        $bumpedUserId = null;
        $refundPerkId = null;

        $this->db->beginTransaction();
        try {
            // 1. FIFO: bei vollen Slots ältesten Boost beenden + Voucher refunden
            if ((int)$active->c >= self::MAX_ACTIVE_BOOSTS) {
                $oldest = $this->db->queryOne(
                    "SELECT id, user_id FROM posts
                     WHERE webapp_id = ? AND boost_until > NOW()
                     ORDER BY boost_until ASC LIMIT 1",
                    [$webapp->id]
                );
                if ($oldest) {
                    // v1.4: Original-Pin-Zustand wiederherstellen statt hart 0
                    $this->clearBoost((int)$oldest->id);
                    $bumpedPostId = (int)$oldest->id;
                    $bumpedUserId = (int)$oldest->user_id;

                    // Voucher-Refund: frischer Voucher für gekickten Member (30 Tage)
                    $refundMeta = [
                        'title'         => 'Post-Boost-Refund',
                        'refund_reason' => 'fifo_bumped',
                        'bumped_post'   => $bumpedPostId,
                        'bumped_at'     => date('Y-m-d H:i:s'),
                    ];
                    $refundExpires = date('Y-m-d H:i:s', time() + self::REFUND_VOUCHER_DAYS * 86400);
                    $refundPerkId = (int)$this->db->insert(
                        "INSERT INTO user_perks
                         (webapp_id, user_id, perk_type, perk_value, meta, reward_id, redemption_id, expires_at)
                         VALUES (?, ?, 'post_boost_voucher', NULL, ?, NULL, NULL, ?)",
                        [
                            $webapp->id,
                            $bumpedUserId,
                            json_encode($refundMeta, JSON_UNESCAPED_UNICODE),
                            $refundExpires
                        ]
                    );
                }
            }

            // 2. Voucher konsumieren
            $this->db->execute(
                "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ?",
                [json_encode($meta, JSON_UNESCAPED_UNICODE), $voucher->id]
            );

            // 3. Post boosten.
            //    WICHTIG: metadata-Zuweisung MUSS vor is_pinned stehen — MySQL
            //    wertet SET-Ausdruecke von links nach rechts aus, nur so wird
            //    der ALTE is_pinned-Wert gesichert.
            //    last_activity_at wird bewusst NICHT gesetzt (v1.4): sonst
            //    kehrt der Post nach Ablauf nicht an seine Position zurueck.
            $this->db->execute(
                "UPDATE posts
                 SET metadata    = JSON_SET(COALESCE(metadata, JSON_OBJECT()), '$.boost_prev_pinned', is_pinned),
                     is_pinned   = 1,
                     boost_until = ?
                 WHERE id = ?",
                [$until, $postId]
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[PostBoostController::apply] Rollback: ' . $e->getMessage());
            Response::error('Boost fehlgeschlagen — Voucher wurde nicht verbraucht. Bitte erneut versuchen.', 500);
            return;
        }

        // ─── Notification an verdraengten Member (v1.3) ─────
        if ($bumpedUserId !== null) {
            try {
                $this->db->execute(
                    "INSERT INTO notifications
                     (user_id, webapp_id, type, title, message, link, is_read)
                     VALUES (?, ?, 'boost_bumped', ?, ?, '/rewards', 0)",
                    [
                        $bumpedUserId,
                        $webapp->id,
                        '🎁 Boost-Voucher zurückerstattet',
                        'Dein Boost wurde von einem neueren überholt. Du hast einen frischen Voucher zurückerhalten – 30 Tage gültig.'
                    ]
                );
            } catch (\Throwable $e) {
                error_log('[PostBoostController::apply] bump-notification failed: ' . $e->getMessage());
            }
        }

        $msg = 'Boost aktiv! Dein Post ist jetzt 24 Stunden ganz oben.';
        if ($bumpedPostId !== null) {
            $msg .= ' (Ältester Boost wurde beendet — max. ' . self::MAX_ACTIVE_BOOSTS
                  . ' gleichzeitig. Verdrängter Member hat einen Voucher zurückerhalten.)';
        }

        Response::success([
            'post_id'        => $postId,
            'boost_until'    => $until,
            'duration_h'     => self::BOOST_HOURS,
            'bumped'         => $bumpedPostId,
            'bumped_user'    => $bumpedUserId,
            'refund_perk_id' => $refundPerkId,
            'max_slots'      => self::MAX_ACTIVE_BOOSTS,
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

        $this->clearBoost($postId);
        Response::success(null, 'Boost beendet.');
    }

    // ─── Boost-Status fuer Liste von Post-IDs ──────────────
    public function boosted(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $this->expireDue();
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
        $this->expireDue();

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

    // ─── Cleanup-Endpoint (optional, Cron) ─────────────────
    public function cleanup(array $params): void
    {
        $secret = $_GET['secret'] ?? '';
        $expected = $_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?? '';
        if (!$expected || $secret !== $expected) Response::error('Unauthorized', 401);

        $this->expireDue();
        Response::success(['cleaned' => 'ok']);
    }

    // ─── Helpers ───────────────────────────────────────────

    /**
     * v1.4: Beendet EINEN Boost und stellt den vorherigen Pin-Zustand
     * wieder her (metadata.boost_prev_pinned). last_activity_at bleibt
     * unangetastet -> Post landet wieder an seiner Original-Position.
     */
    private function clearBoost(int $postId): void
    {
        $this->db->execute(
            "UPDATE posts
             SET is_pinned   = COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.boost_prev_pinned')) AS UNSIGNED), 0),
                 metadata    = JSON_REMOVE(metadata, '$.boost_prev_pinned'),
                 boost_until = NULL
             WHERE id = ?",
            [$postId]
        );
    }

    /**
     * v1.4: Lazy-Cleanup aller abgelaufenen Boosts. Wird von jedem
     * Boost-Endpoint aufgerufen; /posts/boosted pollt der Feed ohnehin
     * minuetlich -> kein Cron-Job noetig. Fail-silent.
     */
    private function expireDue(): void
    {
        try {
            $this->db->execute(
                "UPDATE posts
                 SET is_pinned   = COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.boost_prev_pinned')) AS UNSIGNED), 0),
                     metadata    = JSON_REMOVE(metadata, '$.boost_prev_pinned'),
                     boost_until = NULL
                 WHERE boost_until IS NOT NULL AND boost_until <= NOW()"
            );
        } catch (\Throwable $e) {
            error_log('[PostBoostController::expireDue] ' . $e->getMessage());
        }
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

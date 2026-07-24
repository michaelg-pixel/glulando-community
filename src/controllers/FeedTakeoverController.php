<?php
/**
 * glulando.de — Feed Takeover Controller v1.1
 *
 * Der Feed-Takeover ist die Top-Belohnung (5.000 P): ein eigener Post steht
 * 7 Tage lang ganz oben im Feed, mit besonderem Rahmen.
 *
 * v1.1 (24.07.2026): drei Fixes vor Erstdeploy —
 *   1. Nach jedem Response::error() steht jetzt ein return. Response::error()
 *      beendet die Ausfuehrung nicht zuverlaessig; ohne return waere nach
 *      "kein Voucher" trotzdem weitergelaufen und haette gepinnt.
 *   2. Admin-Pin bleibt erhalten: war der Post schon VOR dem Takeover
 *      gepinnt, merken wir das in metadata.pin_before und setzen is_pinned
 *      im Cleanup nicht zurueck. Sonst haette der Takeover-Ablauf einen
 *      Admin-Pin stillschweigend geloescht.
 *   3. Cleanup entfernt auch pin_before aus den Metadaten.
 *
 * Bewusste Unterschiede zum Post-Boost (PostBoostController):
 *  - Nur EIN Takeover gleichzeitig pro Community. Bei 5.000 P ist das
 *    Knappheitsgefuehl der halbe Wert — drei parallele "Takeovers" waeren
 *    keine mehr. Deshalb KEIN FIFO-Bump: ein laufender Takeover blockiert,
 *    der Voucher bleibt unangetastet und der Member versucht es spaeter.
 *    (Beim Boost ist FIFO richtig, weil 24h kurz sind. Bei 7 Tagen waere
 *    ein Bump nach 6 Tagen bitter — auch mit Refund.)
 *  - Takeover und Boost teilen sich das Feld boost_until, damit das
 *    Feed-Sorting nicht angefasst werden muss. Unterschieden wird ueber
 *    posts.metadata->takeover.
 *
 * Endpoints:
 *  POST /api/v1/posts/{id}/takeover
 *  GET  /api/v1/me/takeover-status
 *  GET  /api/v1/cron/takeover-cleanup
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FeedTakeoverController
{
    private Database $db;

    private const DEFAULT_DAYS = 7;
    private const MAX_ACTIVE   = 1;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Takeover anwenden ─────────────────────────────────
    public function apply(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, user_id, webapp_id, is_pinned, boost_until, metadata FROM posts WHERE id = ?",
            [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->user_id !== (int)$user->sub) {
            Response::error('Du kannst nur eigene Posts nach oben holen.', 403); return;
        }
        if ((int)$post->webapp_id !== (int)$webapp->id) {
            Response::error('Falsche Community.', 403); return;
        }
        if (!empty($post->boost_until) && strtotime($post->boost_until) > time()) {
            Response::error('Dieser Post steht bereits oben.', 409); return;
        }

        // Voucher finden (noch NICHT konsumieren)
        $voucher = $this->db->queryOne(
            "SELECT id, perk_value, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'feed_takeover_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) {
            Response::error('Kein Takeover verfuegbar. Loese zuerst den Feed-Takeover in den Belohnungen ein.', 422);
            return;
        }

        // Slot pruefen: laeuft bereits ein Takeover in dieser Community?
        $running = $this->db->queryOne(
            "SELECT p.id, p.boost_until
             FROM posts p
             WHERE p.webapp_id = ? AND p.boost_until > NOW()
               AND JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.takeover')) = '1'
             ORDER BY p.boost_until DESC LIMIT 1",
            [$webapp->id]
        );
        if ($running) {
            $freeAt = date('d.m.Y H:i', strtotime($running->boost_until));
            Response::error(
                'Gerade laeuft ein anderer Takeover (noch bis ' . $freeAt . ' Uhr). '
                . 'Dein Gutschein bleibt erhalten — versuche es danach erneut.',
                409
            );
            return;
        }

        $days = (int)($voucher->perk_value ?: self::DEFAULT_DAYS);
        if ($days < 1 || $days > 30) $days = self::DEFAULT_DAYS;
        $until = date('Y-m-d H:i:s', time() + $days * 86400);

        // Voucher-Meta ergaenzen
        $vMeta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $vMeta['applied_to_post'] = $postId;
        $vMeta['applied_at']      = date('Y-m-d H:i:s');

        // Post-Meta ergaenzen (bestehende Keys erhalten!)
        // pin_before merkt sich einen bereits gesetzten Admin-Pin, damit der
        // Cleanup ihn nicht mitloescht.
        $pMeta = is_string($post->metadata) ? (json_decode($post->metadata, true) ?: []) : ($post->metadata ?: []);
        if (!is_array($pMeta)) $pMeta = [];
        $pMeta['takeover']       = '1';
        $pMeta['takeover_until'] = $until;
        $pMeta['pin_before']     = ((int)($post->is_pinned ?? 0) === 1) ? '1' : '0';

        // ─── Atomar: Voucher konsumieren + Post pinnen ─────
        $this->db->beginTransaction();
        try {
            $this->db->execute(
                "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ? AND consumed_at IS NULL",
                [json_encode($vMeta, JSON_UNESCAPED_UNICODE), $voucher->id]
            );

            $this->db->execute(
                "UPDATE posts SET is_pinned = 1, boost_until = ?, metadata = ?, last_activity_at = NOW()
                 WHERE id = ?",
                [$until, json_encode($pMeta, JSON_UNESCAPED_UNICODE), $postId]
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[FeedTakeoverController::apply] Rollback: ' . $e->getMessage());
            Response::error('Takeover fehlgeschlagen — dein Gutschein wurde nicht verbraucht. Bitte erneut versuchen.', 500);
            return;
        }

        // Community informieren (best-effort)
        $this->announce((int)$webapp->id, (int)$user->sub, $postId, $days);

        Response::success([
            'post_id'    => $postId,
            'until'      => $until,
            'duration_d' => $days,
        ], 'Dein Post steht jetzt ' . $days . ' Tage ganz oben im Feed.');
    }

    /**
     * Notification an die Community. Bewusst best-effort und ausserhalb
     * der Transaction — ein fehlgeschlagener Hinweis darf den Takeover
     * nicht rueckgaengig machen.
     */
    private function announce(int $webappId, int $userId, int $postId, int $days): void
    {
        try {
            $u = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
            $name = $u ? (string)$u->name : 'Ein Member';

            $this->db->execute(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read)
                 SELECT id, ?, 'feed_takeover', ?, ?, ?, 0
                 FROM users
                 WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ? LIMIT 1)
                   AND id <> ?
                 LIMIT 500",
                [
                    $webappId,
                    "\u{2B50} Beitrag der Woche",
                    $name . ' hat den Feed-Takeover eingeloest — der Beitrag steht ' . $days . ' Tage oben.',
                    '/post/' . $postId,
                    $webappId,
                    $userId,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[FeedTakeoverController::announce] ' . $e->getMessage());
        }
    }

    // ─── Eigener Status ────────────────────────────────────
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();

        $vouchers = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'feed_takeover_voucher'
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())",
            [$user->sub, $webapp->id]
        );

        $running = $this->db->queryOne(
            "SELECT p.id, p.user_id, p.boost_until
             FROM posts p
             WHERE p.webapp_id = ? AND p.boost_until > NOW()
               AND JSON_UNQUOTE(JSON_EXTRACT(p.metadata, '$.takeover')) = '1'
             ORDER BY p.boost_until DESC LIMIT 1",
            [$webapp->id]
        );

        Response::success([
            'available_vouchers' => (int)($vouchers->c ?? 0),
            'slot_free'          => $running ? false : true,
            'running'            => $running ? [
                'post_id' => (int)$running->id,
                'until'   => $running->boost_until,
                'is_mine' => ((int)$running->user_id === (int)$user->sub),
            ] : null,
            'max_active'         => self::MAX_ACTIVE,
        ]);
    }

    // ─── Cleanup (Cron) ────────────────────────────────────
    public function cleanup(array $params): void
    {
        $secret = $_GET['secret'] ?? '';
        $expected = $_ENV['CRON_SECRET'] ?? getenv('CRON_SECRET') ?? '';
        if (!$expected || $secret !== $expected) { Response::error('Unauthorized', 401); return; }

        // Abgelaufene Takeover zuruecksetzen.
        // is_pinned wird NUR entfernt, wenn der Post vor dem Takeover nicht
        // schon gepinnt war (pin_before != '1') — sonst wuerde ein
        // Admin-Pin beim Ablauf des Takeovers stillschweigend verschwinden.
        $this->db->execute(
            "UPDATE posts
             SET is_pinned = CASE
                     WHEN JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.pin_before')) = '1' THEN 1
                     ELSE 0 END,
                 boost_until = NULL,
                 metadata = JSON_REMOVE(metadata, '$.takeover', '$.takeover_until', '$.pin_before')
             WHERE boost_until IS NOT NULL AND boost_until <= NOW()
               AND JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.takeover')) = '1'"
        );
        Response::success(['cleaned' => 'ok']);
    }

    // ─── Helpers ───────────────────────────────────────────
    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }
}

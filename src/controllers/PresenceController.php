<?php
/**
 * glulando.de — PresenceController v1.0
 *
 * Echtes "Online"-Tracking. Bisher zeigte die Admin-Home-Kachel "Online"
 * die Zahl der HEUTE eingeloggten User (last_login_at) — nicht die
 * tatsaechlich aktiven. users.last_seen_at wird jetzt per Heartbeat aus
 * der SPA gesetzt (alle 60s, nur bei sichtbarem Tab).
 *
 * Routes (Auth):
 *   POST /api/v1/presence/ping     — Heartbeat des eingeloggten Users
 *   GET  /api/v1/presence/online   — Live-Zahl + Avatare (Fenster 5 Min)
 *
 * UTC: MySQL laeuft UTC -> durchgaengig UTC_TIMESTAMP() (kein PHP date()).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PresenceController
{
    /** Sichtbarkeitsfenster "online" in Minuten. */
    private const WINDOW_MIN = 5;

    /** Schreib-Throttle: haeufigere Pings werden ignoriert (Sekunden). */
    private const WRITE_THROTTLE_SEC = 45;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/presence/ping */
    public function ping(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user || empty($user->sub)) { Response::error('Nicht autorisiert', 401); return; }

        try {
            $this->db->execute(
                "UPDATE users
                    SET last_seen_at = UTC_TIMESTAMP()
                  WHERE id = ?
                    AND (last_seen_at IS NULL
                         OR last_seen_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND))",
                [(int)$user->sub, self::WRITE_THROTTLE_SEC]
            );
        } catch (\Throwable $e) {
            // Fail-silent: Presence darf die App nie blockieren.
            error_log('[Presence] ping: ' . $e->getMessage());
        }

        Response::success(['ok' => true]);
    }

    /** GET /api/v1/presence/online */
    public function online(): void
    {
        $tid = $GLOBALS['tenant_id'] ?? null;
        if (!$tid) { Response::success(['total_online' => 0, 'users' => [], 'window_min' => self::WINDOW_MIN]); return; }

        try {
            $rows = $this->db->query(
                "SELECT id, name, first_name, avatar_url, last_seen_at
                   FROM users
                  WHERE tenant_id = ?
                    AND role IN ('member','free')
                    AND status = 'active'
                    AND last_seen_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)
                  ORDER BY last_seen_at DESC
                  LIMIT 12",
                [(int)$tid, self::WINDOW_MIN]
            ) ?: [];

            $total = $this->db->queryOne(
                "SELECT COUNT(*) AS cnt
                   FROM users
                  WHERE tenant_id = ?
                    AND role IN ('member','free')
                    AND status = 'active'
                    AND last_seen_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? MINUTE)",
                [(int)$tid, self::WINDOW_MIN]
            );
        } catch (\Throwable $e) {
            error_log('[Presence] online: ' . $e->getMessage());
            Response::success(['total_online' => 0, 'users' => [], 'window_min' => self::WINDOW_MIN]);
            return;
        }

        Response::success([
            'total_online' => (int)($total->cnt ?? 0),
            'window_min'   => self::WINDOW_MIN,
            'users'        => array_map(static function ($u) {
                $label = $u->first_name ?: ($u->name ?: 'Member');
                return [
                    'id'         => (int)$u->id,
                    'name'       => $label,
                    'avatar_url' => $u->avatar_url,
                    'initials'   => mb_strtoupper(mb_substr($label, 0, 1)),
                ];
            }, $rows),
        ]);
    }
}

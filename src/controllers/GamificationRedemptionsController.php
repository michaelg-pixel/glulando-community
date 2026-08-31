<?php
/**
 * glulando.de — Gamification Redemptions Controller v1.0
 *
 * Admin-Uebersicht: WELCHES Mitglied hat WELCHE Praemie eingeloest,
 * zu welchen Punkte-Kosten und mit welchem AKTUELLEN Punktestand.
 *
 * Additiv — GamificationController bleibt unveraendert.
 *
 * Hinweis: gamification_redemptions kann Waisen enthalten (User geloescht).
 * Deshalb LEFT JOIN auf users; das Frontend zeigt dann "Geloeschtes Mitglied".
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class GamificationRedemptionsController
{
    private const MAX_LIMIT = 200;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── ADMIN: GET /admin/gamification/redemptions ─────────
    public function index(array $params): void
    {
        [$user, $webapp] = $this->auth();

        // LIMIT/OFFSET werden als validierte Integer interpoliert —
        // als PDO-Platzhalter bindet MySQL sie als String (Syntaxfehler).
        $limit  = (int)($params['limit'] ?? 100);
        $limit  = max(1, min(self::MAX_LIMIT, $limit));
        $offset = max(0, (int)($params['offset'] ?? 0));

        $where  = 'r.webapp_id = ?';
        $args   = [$webapp->id];

        $rewardId = (int)($params['reward_id'] ?? 0);
        if ($rewardId > 0) {
            $where .= ' AND r.reward_id = ?';
            $args[] = $rewardId;
        }

        $q = trim((string)($params['q'] ?? ''));
        if ($q !== '') {
            $where .= ' AND (u.name LIKE ? OR u.email LIKE ? OR rw.title LIKE ?)';
            $like = '%' . $q . '%';
            $args[] = $like; $args[] = $like; $args[] = $like;
        }

        $rows = $this->db->query(
            "SELECT r.id, r.user_id, r.reward_id, r.points_spent, r.redeemed_at,
                    u.name AS user_name, u.email AS user_email, u.avatar_url,
                    rw.title AS reward_title, rw.reward_type,
                    (SELECT COALESCE(SUM(CASE WHEN gp.type IN ('earn','admin','refund')
                                              THEN gp.points ELSE -gp.points END), 0)
                       FROM gamification_points gp
                      WHERE gp.user_id = r.user_id AND gp.webapp_id = r.webapp_id) AS balance
               FROM gamification_redemptions r
               LEFT JOIN gamification_rewards rw ON rw.id = r.reward_id
               LEFT JOIN users u ON u.id = r.user_id
              WHERE $where
              ORDER BY r.redeemed_at DESC, r.id DESC
              LIMIT $limit OFFSET $offset",
            $args
        );

        $total = $this->db->queryOne(
            "SELECT COUNT(*) AS c
               FROM gamification_redemptions r
               LEFT JOIN gamification_rewards rw ON rw.id = r.reward_id
               LEFT JOIN users u ON u.id = r.user_id
              WHERE $where",
            $args
        );

        // Filter-Dropdown: nur Praemien, die tatsaechlich eingeloest wurden
        $filters = $this->db->query(
            "SELECT rw.id, rw.title, COUNT(*) AS cnt
               FROM gamification_redemptions r
               JOIN gamification_rewards rw ON rw.id = r.reward_id
              WHERE r.webapp_id = ?
              GROUP BY rw.id, rw.title
              ORDER BY cnt DESC, rw.title ASC",
            [$webapp->id]
        );

        foreach ($rows as $r) {
            $r->points_spent = (int)$r->points_spent;
            $r->balance      = (int)$r->balance;
            $r->is_orphan    = ($r->user_name === null && $r->user_email === null);
        }

        Response::success([
            'redemptions' => $rows,
            'total'       => (int)($total->c ?? 0),
            'limit'       => $limit,
            'offset'      => $offset,
            'filters'     => $filters,
        ]);
    }

    // ─── Helpers ────────────────────────────────────────────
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

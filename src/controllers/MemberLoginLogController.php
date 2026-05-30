<?php
/**
 * glulando.de — MemberLoginLogController v1.0 (2026-05-30)
 *
 * Login-Nachweis fuer den Mitgliederbereich (glulando.de/mitglied).
 * Liefert dem SuperAdmin-Dashboard, WANN sich gekaufte Mitglieder
 * eingeloggt haben. Quelle: member_login_log (geschrieben in
 * PlatformMemberAreaController::logLogin, v1.5).
 *
 * Routen (Prefix /api/v1/superadmin, SuperAdmin-only):
 *   GET /member-logins         -> Liste + Kennzahlen (Suche/Pagination)
 *
 * Query-Params:
 *   ?search=  E-Mail-Teilstring
 *   ?page=    1-basiert, 50/Seite
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberLoginLogController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(array $params = []): void
    {
        $search = trim((string)($_GET['search'] ?? ''));
        $page   = max(1, (int)($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $where = []; $p = [];
        if ($search !== '') {
            $where[] = "l.email LIKE ?";
            $p[] = "%{$search}%";
        }
        $wc = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        // Kennzahlen (immer ueber gesamten Datenbestand, ungefiltert)
        $stats = $this->db->queryOne(
            "SELECT
                COUNT(*) AS total_logins,
                COUNT(DISTINCT user_id) AS unique_members,
                SUM(CASE WHEN logged_in_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) THEN 1 ELSE 0 END) AS logins_24h,
                SUM(CASE WHEN logged_in_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS logins_7d,
                MAX(logged_in_at) AS last_login_at
             FROM member_login_log"
        );

        $total = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM member_login_log l {$wc}", $p
        );

        // Eintraege + Vor-/Nachname aus users (LEFT JOIN, falls geloescht)
        $rows = $this->db->query(
            "SELECT l.id, l.user_id, l.email, l.ip_address, l.user_agent, l.logged_in_at,
                    u.first_name, u.last_name
             FROM member_login_log l
             LEFT JOIN users u ON u.id = l.user_id
             {$wc}
             ORDER BY l.logged_in_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $p
        );

        Response::success([
            'logins' => $rows,
            'stats'  => [
                'total_logins'   => (int)($stats->total_logins ?? 0),
                'unique_members' => (int)($stats->unique_members ?? 0),
                'logins_24h'     => (int)($stats->logins_24h ?? 0),
                'logins_7d'      => (int)($stats->logins_7d ?? 0),
                'last_login_at'  => $stats->last_login_at ?? null,
            ],
            'pagination' => [
                'page'  => $page,
                'limit' => $limit,
                'total' => (int)($total->n ?? 0),
            ],
            'filter' => ['search' => $search],
        ]);
    }
}

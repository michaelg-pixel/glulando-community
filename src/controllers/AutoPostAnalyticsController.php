<?php
/**
 * glulando — AutoPost Analytics Stub v1.0
 * Liefert einfache Post-Statistiken fuer das Admin-Home-Widget.
 * Eigener Controller damit CommunityAutoPostController.php unveraendert bleibt.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AutoPostAnalyticsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function analytics(array $params = []): void
    {
        $wid = $this->webappId();

        $row = $this->db->queryOne(
            "SELECT
                COUNT(*)                        AS total,
                COALESCE(AVG(likes_count), 0)   AS avg_reactions,
                COALESCE(AVG(comments_count), 0) AS avg_comments
             FROM posts
             WHERE webapp_id = ?
               AND is_ai_generated = 1
               AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$wid]
        );

        $total = (int)($row->total ?? 0);
        $avgR  = round((float)($row->avg_reactions ?? 0), 1);
        $avgC  = round((float)($row->avg_comments  ?? 0), 1);

        if ($total >= 10) {
            $trend = 'steigend';
        } elseif ($total >= 3) {
            $trend = 'stabil';
        } elseif ($total > 0) {
            $trend = 'wachsend';
        } else {
            $trend = 'noch keine Daten';
        }

        $recommendations = [];
        if ($total === 0) {
            $recommendations[] = 'Aktiviere AutoPost und starte deinen ersten KI-Post.';
        } elseif ($avgR < 1) {
            $recommendations[] = 'Posts mit Fragen am Ende erhalten mehr Reaktionen.';
        }

        Response::success([
            'total'           => $total,
            'avg_reactions'   => $avgR,
            'avg_comments'    => $avgC,
            'trend'           => $trend,
            'recommendations' => $recommendations,
        ]);
    }

    private function webappId(): int
    {
        $u   = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Auth', 401); exit; }
        $uid = (int)$u->sub;
        $sa  = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override && !empty($GLOBALS['webapp_id'])) $override = (int)$GLOBALS['webapp_id'];
        if (!$override) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($row && $row->active_webapp_id) $override = (int)$row->active_webapp_id;
        }

        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$override])
                : $this->db->queryOne(
                    "SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id
                     WHERE w.id = ? AND t.owner_user_id = ? AND w.status = 'active'", [$override, $uid]
                );
            if ($w) return (int)$w->id;
        }

        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]
        );
        if (!$w) { Response::error('WebApp', 404); exit; }
        return (int)$w->id;
    }
}

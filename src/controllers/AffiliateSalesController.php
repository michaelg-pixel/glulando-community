<?php
/**
 * glulando.de — Affiliate Sales Controller v1.0 (Lite)
 * Liefert Affiliate-Sales-Uebersicht und -Aggregat fuer den Admin.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AffiliateSalesController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Helper: prueft ob die affiliate_sales-Tabelle existiert */
    private function tableExists(): bool
    {
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'affiliate_sales'"
        );
        return $r && (int)$r->c > 0;
    }

    /** GET /admin/affiliate-sales — Liste */
    public function index(): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$this->tableExists()) {
            Response::success(['sales' => [], 'total' => 0]);
            return;
        }

        $status = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
        $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
        $days = isset($_GET['days']) ? max(1, min(365, (int)$_GET['days'])) : 90;
        $limit = isset($_GET['limit']) ? max(1, min(200, (int)$_GET['limit'])) : 100;

        $where = ['s.webapp_id = ?', 's.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)'];
        $params = [$webappId, $days];
        if ($status !== '') { $where[] = 's.status = ?'; $params[] = $status; }
        if ($userId > 0) { $where[] = 's.user_id = ?'; $params[] = $userId; }
        $w = implode(' AND ', $where);

        $sales = $this->db->query(
            "SELECT s.id, s.user_id, s.ds24_order_id, s.ds24_billing_type,
                    s.product_id, s.product_name, s.expert_id, s.post_id,
                    s.sale_amount, s.commission_amount, s.currency,
                    s.buyer_email, s.buyer_first_name, s.status, s.created_at,
                    u.first_name, u.last_name, u.email AS user_email
             FROM affiliate_sales s
             LEFT JOIN users u ON u.id = s.user_id
             WHERE $w
             ORDER BY s.created_at DESC
             LIMIT $limit",
            $params
        );

        $totalRow = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM affiliate_sales s WHERE $w",
            $params
        );

        Response::success([
            'sales' => $sales ?: [],
            'total' => (int)($totalRow->c ?? 0),
            'days'  => $days,
        ]);
    }

    /** GET /admin/affiliate-sales/summary — Aggregat */
    public function summary(): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $empty = [
            'totals' => ['count' => 0, 'sale_total' => 0.0, 'commission_total' => 0.0,
                         'commission_pending' => 0.0, 'commission_paid' => 0.0],
            'by_day' => [], 'top_products' => [], 'top_members' => [],
        ];
        if (!$this->tableExists()) { Response::success($empty); return; }

        $days = isset($_GET['days']) ? max(7, min(365, (int)$_GET['days'])) : 30;

        $totals = $this->db->queryOne(
            "SELECT COUNT(*) AS c,
                    COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN sale_amount ELSE 0 END), 0) AS sale_total,
                    COALESCE(SUM(CASE WHEN status IN ('approved','paid') THEN commission_amount ELSE 0 END), 0) AS commission_total,
                    COALESCE(SUM(CASE WHEN status = 'pending' THEN commission_amount ELSE 0 END), 0) AS commission_pending,
                    COALESCE(SUM(CASE WHEN status = 'paid' THEN commission_amount ELSE 0 END), 0) AS commission_paid
             FROM affiliate_sales
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$webappId, $days]
        );

        $byDay = $this->db->query(
            "SELECT DATE(created_at) AS day,
                    COUNT(*) AS count,
                    COALESCE(SUM(commission_amount), 0) AS commission
             FROM affiliate_sales
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$webappId, $days]
        );

        $topProducts = $this->db->query(
            "SELECT product_id, COALESCE(product_name, product_id) AS product_name,
                    COUNT(*) AS sales_count,
                    COALESCE(SUM(commission_amount), 0) AS commission_total
             FROM affiliate_sales
             WHERE webapp_id = ? AND status IN ('approved','paid')
                   AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY product_id, product_name
             ORDER BY commission_total DESC LIMIT 10",
            [$webappId, $days]
        );

        $topMembers = $this->db->query(
            "SELECT s.user_id,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), ''), u.email, s.buyer_email) AS name,
                    COUNT(*) AS sales_count,
                    COALESCE(SUM(s.commission_amount), 0) AS commission_total
             FROM affiliate_sales s LEFT JOIN users u ON u.id = s.user_id
             WHERE s.webapp_id = ? AND s.status IN ('approved','paid')
                   AND s.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY s.user_id, name
             ORDER BY commission_total DESC LIMIT 10",
            [$webappId, $days]
        );

        Response::success([
            'totals' => [
                'count' => (int)($totals->c ?? 0),
                'sale_total' => (float)($totals->sale_total ?? 0),
                'commission_total' => (float)($totals->commission_total ?? 0),
                'commission_pending' => (float)($totals->commission_pending ?? 0),
                'commission_paid' => (float)($totals->commission_paid ?? 0),
            ],
            'by_day' => $byDay ?: [],
            'top_products' => $topProducts ?: [],
            'top_members' => $topMembers ?: [],
            'days' => $days,
        ]);
    }
}

<?php
/**
 * glulando.de — Bubble Revenue Controller v1.0
 * Revenue-Dashboard fuer die KI-Bubble.
 * Zeigt ROI: Credits verbraucht vs. Verkaeufe, Klicks, Reaktivierungen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BubbleRevenueController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/bubble/revenue */
    public function dashboard(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $period = $_GET['period'] ?? 'week';
        $interval = match($period) {
            'day'   => 'INTERVAL 1 DAY',
            'month' => 'INTERVAL 30 DAY',
            'all'   => 'INTERVAL 365 DAY',
            default => 'INTERVAL 7 DAY',
        };

        // Revenue-Events aggregieren
        $events = $this->db->query(
            "SELECT event_type, COUNT(*) as cnt, SUM(revenue_eur) as revenue, SUM(credits_used) as credits
             FROM agent_revenue_events
             WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), {$interval})
             GROUP BY event_type",
            [$wid]
        );

        $stats = [
            'recommendations_shown' => 0,
            'recommendations_clicked' => 0,
            'sales_count' => 0,
            'sales_revenue' => 0,
            'affiliate_clicks' => 0,
            'members_reactivated' => 0,
            'questions_answered' => 0,
            'content_generated' => 0,
            'streaks_saved' => 0,
            'credits_used' => 0,
        ];

        foreach ($events as $e) {
            $stats['credits_used'] += (int)$e->credits;
            switch ($e->event_type) {
                case 'product_recommendation_shown': $stats['recommendations_shown'] = (int)$e->cnt; break;
                case 'product_recommendation_clicked': $stats['recommendations_clicked'] = (int)$e->cnt; break;
                case 'product_sold_via_bubble': $stats['sales_count'] = (int)$e->cnt; $stats['sales_revenue'] = (float)$e->revenue; break;
                case 'affiliate_click': $stats['affiliate_clicks'] = (int)$e->cnt; break;
                case 'member_reactivated': $stats['members_reactivated'] = (int)$e->cnt; break;
                case 'question_answered': $stats['questions_answered'] = (int)$e->cnt; break;
                case 'content_generated': $stats['content_generated'] = (int)$e->cnt; break;
                case 'streak_saved': $stats['streaks_saved'] = (int)$e->cnt; break;
            }
        }

        // ROI berechnen
        $creditCostEur = $stats['credits_used'] * 0.09;
        $totalRevenue = $stats['sales_revenue'] + ($stats['affiliate_clicks'] * 3); // ~3 EUR pro Affiliate-Klick geschaetzt
        $roi = $creditCostEur > 0 ? round($totalRevenue / $creditCostEur, 1) : 0;

        // Bubble-Interaktionen (Chat-Messages)
        $interactions = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages WHERE webapp_id = ? AND agent_key = 'coach' AND role = 'user' AND created_at >= DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Push-Stats
        $pushStats = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
                    SUM(CASE WHEN status = 'clicked' THEN 1 ELSE 0 END) as clicked
             FROM agent_push_queue WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        Response::success([
            'period' => $period,
            'roi' => ['credits_used' => $stats['credits_used'], 'credit_cost_eur' => round($creditCostEur, 2), 'revenue_eur' => round($totalRevenue, 2), 'roi_factor' => $roi],
            'sales' => ['count' => $stats['sales_count'], 'revenue_eur' => round($stats['sales_revenue'], 2)],
            'recommendations' => ['shown' => $stats['recommendations_shown'], 'clicked' => $stats['recommendations_clicked'], 'ctr' => $stats['recommendations_shown'] > 0 ? round(($stats['recommendations_clicked'] / $stats['recommendations_shown']) * 100, 1) : 0],
            'engagement' => ['interactions' => (int)($interactions->cnt ?? 0), 'questions_answered' => $stats['questions_answered'], 'members_reactivated' => $stats['members_reactivated'], 'streaks_saved' => $stats['streaks_saved']],
            'push' => ['total' => (int)($pushStats->total ?? 0), 'sent' => (int)($pushStats->sent ?? 0), 'clicked' => (int)($pushStats->clicked ?? 0)],
        ]);
    }

    /** GET /admin/bubble/revenue/top-products */
    public function topProducts(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $products = $this->db->query(
            "SELECT pc.name, pc.category, pc.price_eur,
                    COUNT(CASE WHEN are.event_type = 'product_recommendation_shown' THEN 1 END) as shown,
                    COUNT(CASE WHEN are.event_type = 'product_recommendation_clicked' THEN 1 END) as clicked,
                    COUNT(CASE WHEN are.event_type = 'product_sold_via_bubble' THEN 1 END) as sold,
                    SUM(CASE WHEN are.event_type = 'product_sold_via_bubble' THEN are.revenue_eur ELSE 0 END) as revenue
             FROM agent_revenue_events are
             JOIN product_catalog pc ON pc.id = are.product_id
             WHERE are.webapp_id = ? AND are.product_id IS NOT NULL
             AND are.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY are.product_id
             ORDER BY revenue DESC, sold DESC
             LIMIT 10",
            [$wid]
        );

        Response::success(['products' => $products]);
    }
}

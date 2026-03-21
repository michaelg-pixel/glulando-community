<?php
/**
 * glulando.de — SuperAdmin Bubble Analytics Controller v1.0
 * Plattform-weite KI-Bubble Statistiken.
 * - Gesamt-Revenue aller Bubbles
 * - Top WebApps nach Bubble-Revenue
 * - Credit-Verbrauch Breakdown
 * - Engagement-Metriken (Interactions, Retention, Churn saves)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminBubbleController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /superadmin/bubble/analytics */
    public function analytics(array $params = []): void
    {
        $period = $_GET['period'] ?? 'week';
        $interval = match($period) {
            'day' => 'INTERVAL 1 DAY', 'month' => 'INTERVAL 30 DAY',
            'all' => 'INTERVAL 365 DAY', default => 'INTERVAL 7 DAY',
        };

        // Gesamt-Revenue Events
        $totals = $this->db->queryOne(
            "SELECT COUNT(*) as total_events, SUM(revenue_eur) as revenue, SUM(credits_used) as credits,
                    COUNT(DISTINCT webapp_id) as active_webapps,
                    COUNT(DISTINCT user_id) as active_users
             FROM agent_revenue_events WHERE created_at >= DATE_SUB(NOW(), {$interval})"
        );

        // Breakdown nach Event-Type
        $breakdown = $this->db->query(
            "SELECT event_type, COUNT(*) as cnt, SUM(revenue_eur) as revenue, SUM(credits_used) as credits
             FROM agent_revenue_events WHERE created_at >= DATE_SUB(NOW(), {$interval})
             GROUP BY event_type ORDER BY cnt DESC"
        );

        // Top 10 WebApps nach Revenue
        $topWebapps = $this->db->query(
            "SELECT are.webapp_id, w.name, w.subdomain,
                    COUNT(*) as events, SUM(are.revenue_eur) as revenue, SUM(are.credits_used) as credits
             FROM agent_revenue_events are
             JOIN webapps w ON w.id = are.webapp_id
             WHERE are.created_at >= DATE_SUB(NOW(), {$interval})
             GROUP BY are.webapp_id ORDER BY revenue DESC LIMIT 10"
        );

        // Autopilot-Stats
        $autopilot = $this->db->queryOne(
            "SELECT COUNT(DISTINCT webapp_id) as active, SUM(credits_used) as credits, COUNT(*) as actions
             FROM autopilot_log WHERE created_at >= DATE_SUB(NOW(), {$interval})"
        );

        // Onboarding Completion Rate
        $onboarding = $this->db->queryOne(
            "SELECT COUNT(DISTINCT CONCAT(webapp_id,'-',user_id)) as started,
                    (SELECT COUNT(DISTINCT CONCAT(webapp_id,'-',user_id)) FROM agent_onboarding WHERE day_number = 7 AND completed_at IS NOT NULL) as completed
             FROM agent_onboarding"
        );

        // Buddy-Match Stats
        $buddies = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(CASE WHEN status='accepted' THEN 1 ELSE 0 END) as accepted
             FROM buddy_matches WHERE suggested_at >= DATE_SUB(NOW(), {$interval})"
        );

        // Michael's Revenue (Credits verkauft vs API-Kosten)
        $creditRevenue = (int)($totals->credits ?? 0) * 0.09;
        $apiCost = (int)($totals->credits ?? 0) * 0.03;
        $margin = $creditRevenue - $apiCost;

        Response::success([
            'period' => $period,
            'totals' => [
                'events' => (int)($totals->total_events ?? 0),
                'revenue_eur' => round((float)($totals->revenue ?? 0), 2),
                'credits_used' => (int)($totals->credits ?? 0),
                'active_webapps' => (int)($totals->active_webapps ?? 0),
                'active_users' => (int)($totals->active_users ?? 0),
            ],
            'margin' => [
                'credit_revenue_eur' => round($creditRevenue, 2),
                'api_cost_eur' => round($apiCost, 2),
                'profit_eur' => round($margin, 2),
                'margin_pct' => $creditRevenue > 0 ? round(($margin / $creditRevenue) * 100, 1) : 0,
            ],
            'breakdown' => $breakdown,
            'top_webapps' => $topWebapps,
            'autopilot' => [
                'active_webapps' => (int)($autopilot->active ?? 0),
                'total_actions' => (int)($autopilot->actions ?? 0),
                'credits_used' => (int)($autopilot->credits ?? 0),
            ],
            'onboarding' => [
                'started' => (int)($onboarding->started ?? 0),
                'completed' => (int)($onboarding->completed ?? 0),
                'rate' => (int)($onboarding->started ?? 0) > 0 ? round(((int)$onboarding->completed / (int)$onboarding->started) * 100, 1) : 0,
            ],
            'buddies' => [
                'total' => (int)($buddies->total ?? 0),
                'accepted' => (int)($buddies->accepted ?? 0),
                'accept_rate' => (int)($buddies->total ?? 0) > 0 ? round(((int)$buddies->accepted / (int)$buddies->total) * 100, 1) : 0,
            ],
        ]);
    }
}

<?php
/**
 * glulando.de — Sales Tracking Controller v1.0
 * Member: Checkout-Klick tracken
 * Admin: Sales-Signal-Statistiken (Dashboard-Widget)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SalesReplyService;

class SalesTrackingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /api/v1/sales/track-click
     * Body: { course_id: 123 }
     */
    public function trackClick(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = $GLOBALS['webapp_id'] ?? 0;
        if (!$user || !$wid) { Response::error('Unauthorized', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $courseId = (int)($input['course_id'] ?? 0);
        if (!$courseId) { Response::error('course_id fehlt', 422); return; }

        SalesReplyService::trackClick($wid, (int)$user->id, $courseId);
        Response::success(['tracked' => true]);
    }

    /**
     * GET /api/v1/admin/sales-signals/stats
     * Admin-Dashboard: Wochen/Monats-Statistiken
     */
    public function adminStats(): void
    {
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$wid) { Response::error('Unauthorized', 401); return; }

        $period = $_GET['period'] ?? '7d';
        $interval = match ($period) {
            '30d' => 'INTERVAL 30 DAY',
            '90d' => 'INTERVAL 90 DAY',
            default => 'INTERVAL 7 DAY',
        };

        // Kaufsignale erkannt
        $signals = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_interest_signals
             WHERE webapp_id = ? AND signal_type = 'detected' AND created_at > DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Community-Replies gepostet
        $replies = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM sales_reply_queue
             WHERE webapp_id = ? AND status = 'done' AND created_at > DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Sales-Chatraeume erstellt
        $rooms = $this->db->queryOne(
            "SELECT COUNT(*) as cnt, SUM(CASE WHEN status = 'purchased' THEN 1 ELSE 0 END) as purchased
             FROM sales_chat_rooms WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Checkout-Klicks + Kaeufe
        $conversions = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks,
                    SUM(CASE WHEN purchased_at IS NOT NULL THEN 1 ELSE 0 END) as purchases,
                    COALESCE(SUM(purchase_value_eur), 0) as revenue
             FROM sales_reply_conversions WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Proaktive Posts
        $proactive = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND JSON_EXTRACT(metadata, '$.type') = 'proactive_sales'
               AND created_at > DATE_SUB(NOW(), {$interval})",
            [$wid]
        );

        // Best Hook-Typ
        $bestHook = $this->db->queryOne(
            "SELECT hook_type, COUNT(*) as total,
                    SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks,
                    SUM(CASE WHEN purchased_at IS NOT NULL THEN 1 ELSE 0 END) as sales
             FROM sales_reply_conversions WHERE webapp_id = ? AND hook_type IS NOT NULL
               AND created_at > DATE_SUB(NOW(), {$interval})
             GROUP BY hook_type ORDER BY sales DESC, clicks DESC LIMIT 1",
            [$wid]
        );

        // Tagesvergleich (letzte 7 Tage)
        $daily = $this->db->query(
            "SELECT DATE(created_at) as day,
                    COUNT(*) as signals
             FROM course_interest_signals
             WHERE webapp_id = ? AND signal_type = 'detected' AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY DATE(created_at) ORDER BY day ASC",
            [$wid]
        );

        $totalSignals = (int)($signals->cnt ?? 0);
        $totalReplies = (int)($replies->cnt ?? 0);
        $totalClicks = (int)($conversions->clicks ?? 0);
        $totalPurchases = (int)($conversions->purchases ?? 0);
        $convRate = $totalClicks > 0 ? round(($totalPurchases / $totalClicks) * 100, 1) : 0;

        Response::success([
            'period' => $period,
            'signals_detected' => $totalSignals,
            'community_replies' => $totalReplies,
            'proactive_posts' => (int)($proactive->cnt ?? 0),
            'sales_rooms_created' => (int)($rooms->cnt ?? 0),
            'sales_rooms_converted' => (int)($rooms->purchased ?? 0),
            'checkout_clicks' => $totalClicks,
            'purchases' => $totalPurchases,
            'revenue_eur' => round((float)($conversions->revenue ?? 0), 2),
            'conversion_rate' => $convRate,
            'best_hook' => $bestHook ? [
                'type' => $bestHook->hook_type,
                'clicks' => (int)$bestHook->clicks,
                'sales' => (int)$bestHook->sales,
            ] : null,
            'daily_signals' => $daily ?: [],
        ]);
    }
}

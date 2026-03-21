<?php
/**
 * glulando.de — Autopilot Controller v1.0
 * Admin: Autopilot konfigurieren, Status abrufen, Report sehen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AutopilotService;

class AutopilotController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/autopilot/config */
    public function getConfig(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $svc = new AutopilotService();
        $config = $svc->getConfig($wid);

        if (!$config) {
            // Default-Config zurueckgeben
            Response::success([
                'enabled' => false,
                'feed_posts_enabled' => true, 'feed_posts_per_week' => 3,
                'daily_nuggets_enabled' => true, 'quiz_enabled' => true,
                'answer_questions' => true,
                'feed_reactions_enabled' => true, 'feed_reactions_max_day' => 5,
                'welcome_new_members' => true, 'buddy_matching' => true,
                'inactivity_push' => true, 'churn_intervention' => true,
                'product_recommendations' => true,
                'max_credits_day' => 25, 'max_credits_week' => 120,
                'daily_report_enabled' => true, 'daily_report_via' => 'push',
                'weekly_report_enabled' => true,
            ]);
            return;
        }

        Response::success([
            'enabled' => (bool)$config->enabled,
            'feed_posts_enabled' => (bool)$config->feed_posts_enabled,
            'feed_posts_per_week' => (int)$config->feed_posts_per_week,
            'daily_nuggets_enabled' => (bool)$config->daily_nuggets_enabled,
            'quiz_enabled' => (bool)$config->quiz_enabled,
            'answer_questions' => (bool)$config->answer_questions,
            'feed_reactions_enabled' => (bool)$config->feed_reactions_enabled,
            'feed_reactions_max_day' => (int)$config->feed_reactions_max_day,
            'welcome_new_members' => (bool)$config->welcome_new_members,
            'buddy_matching' => (bool)$config->buddy_matching,
            'inactivity_push' => (bool)$config->inactivity_push,
            'churn_intervention' => (bool)$config->churn_intervention,
            'product_recommendations' => (bool)$config->product_recommendations,
            'max_credits_day' => (int)$config->max_credits_day,
            'max_credits_week' => (int)$config->max_credits_week,
            'daily_report_enabled' => (bool)$config->daily_report_enabled,
            'daily_report_via' => $config->daily_report_via,
            'weekly_report_enabled' => (bool)$config->weekly_report_enabled,
        ]);
    }

    /** PATCH /admin/autopilot/config */
    public function updateConfig(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $svc = new AutopilotService();
        $svc->saveConfig($wid, $body);

        Response::success(['message' => 'Autopilot-Einstellungen gespeichert.']);
    }

    /** GET /admin/autopilot/status — Heutiger Status + Budget */
    public function status(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $config = (new AutopilotService())->getConfig($wid);
        $maxDay = (int)($config->max_credits_day ?? 25);
        $maxWeek = (int)($config->max_credits_week ?? 120);

        $todayUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used),0) as used, COUNT(*) as actions FROM autopilot_log WHERE webapp_id = ? AND DATE(created_at) = CURDATE()", [$wid]
        );
        $weekUsed = $this->db->queryOne(
            "SELECT COALESCE(SUM(credits_used),0) as used FROM autopilot_log WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$wid]
        );

        // Letzte Aktionen
        $recent = $this->db->query(
            "SELECT action_type, description, credits_used, created_at FROM autopilot_log WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 10", [$wid]
        );

        Response::success([
            'enabled' => (bool)($config->enabled ?? false),
            'budget' => [
                'day_used' => (int)($todayUsed->used ?? 0),
                'day_max' => $maxDay,
                'day_remaining' => max(0, $maxDay - (int)($todayUsed->used ?? 0)),
                'week_used' => (int)($weekUsed->used ?? 0),
                'week_max' => $maxWeek,
            ],
            'today_actions' => (int)($todayUsed->actions ?? 0),
            'recent_actions' => $recent,
        ]);
    }

    /** GET /admin/autopilot/report — Tages-Report */
    public function report(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        $w = $this->db->queryOne("SELECT bubble_coach_name, name FROM webapps WHERE id = ?", [$wid]);
        $coachName = $w->bubble_coach_name ?: $w->name ?: 'Coach';

        $svc = new AutopilotService();
        $report = $svc->generateDailyReport($wid, $coachName);

        Response::success($report ?: ['title' => 'Kein Report', 'body' => 'Heute keine Autopilot-Aktionen.', 'credits_used' => 0]);
    }
}

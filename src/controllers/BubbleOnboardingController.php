<?php
/**
 * glulando.de — Bubble Onboarding Controller v1.0
 * Member: Onboarding-Status abrufen.
 * Admin: Onboarding-Statistiken (Completion-Rate, Drop-offs).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\OnboardingSequenceService;

class BubbleOnboardingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/onboarding-status — Member-Status */
    public function status(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $svc = new OnboardingSequenceService();
        $status = $svc->getStatus($wid, $user->sub);

        Response::success($status);
    }

    /** GET /admin/bubble/onboarding-stats — Admin-Uebersicht */
    public function adminStats(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::error('Keine WebApp.', 404); return; }

        // Gesamt-Stats
        $total = $this->db->queryOne(
            "SELECT COUNT(DISTINCT user_id) as total FROM agent_onboarding WHERE webapp_id = ?",
            [$wid]
        );

        $completed = $this->db->queryOne(
            "SELECT COUNT(DISTINCT user_id) as cnt FROM agent_onboarding WHERE webapp_id = ? AND day_number = 7 AND completed_at IS NOT NULL",
            [$wid]
        );

        // Drop-off pro Tag
        $dayStats = $this->db->query(
            "SELECT day_number, COUNT(*) as started, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed
             FROM agent_onboarding WHERE webapp_id = ? GROUP BY day_number ORDER BY day_number",
            [$wid]
        );

        $totalMembers = (int)($total->total ?? 0);
        $completedMembers = (int)($completed->cnt ?? 0);
        $completionRate = $totalMembers > 0 ? round(($completedMembers / $totalMembers) * 100, 1) : 0;

        Response::success([
            'total_members' => $totalMembers,
            'completed_7day' => $completedMembers,
            'completion_rate' => $completionRate,
            'day_stats' => $dayStats,
        ]);
    }
}

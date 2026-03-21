<?php
/**
 * AgentTaskController v1.0
 * API fuer Nacht-Aufgaben: Queue, Status, Briefing.
 *
 * POST /agent/tasks          — Task in Queue legen
 * GET  /agent/tasks          — Eigene Tasks auflisten
 * GET  /agent/tasks/briefing — Ungelesene Ergebnisse (Morgen-Briefing)
 * POST /agent/tasks/briefing/{id}/read — Briefing als gelesen markieren
 */

namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\AgentTaskService;

class AgentTaskController
{
    private AgentTaskService $tasks;

    public function __construct()
    {
        $this->tasks = new AgentTaskService();
    }

    /** POST /agent/tasks — Neue Aufgabe einreihen */
    public function create(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? 0;
        if (!$user || !$wid) { Response::error('Unauthorized', 401); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = $input['task_type'] ?? '';
        $taskInput = $input['input'] ?? [];
        $scheduledAt = $input['scheduled_at'] ?? null;

        // Credit-Schaetzung pro Typ
        $creditMap = [
            'analyze_page' => 2, 'content_draft' => 3, 'churn_check' => 2,
            'weekly_report' => 2, 'credit_forecast' => 0, 'rag_gap_scan' => 2,
            'morning_briefing' => 1,
        ];
        $est = $creditMap[$type] ?? 2;

        $id = $this->tasks->queue($wid, (int)$user->sub, $type, $taskInput, $scheduledAt, $est);
        if (!$id) {
            Response::error('Task konnte nicht erstellt werden. Prüfe Credits und offene Tasks.', 400);
            return;
        }

        Response::success([
            'task_id' => $id,
            'estimated_credits' => $est,
            'message' => "Aufgabe eingeplant. Ich arbeite dran und melde mich mit dem Ergebnis.",
        ]);
    }

    /** GET /agent/tasks — Eigene Tasks auflisten */
    public function list(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Unauthorized', 401); return; }

        $db = \Glulando\Core\Database::getInstance();
        $tasks = $db->query(
            "SELECT id, task_type, status, credits_estimated, credits_used, created_at, completed_at
             FROM agent_tasks WHERE user_id = ? ORDER BY created_at DESC LIMIT 20",
            [(int)$user->sub]
        );

        Response::success(['tasks' => $tasks]);
    }

    /** GET /agent/tasks/briefing — Morgen-Briefing */
    public function briefing(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Unauthorized', 401); return; }

        $pending = $this->tasks->getPendingBriefings((int)$user->sub);
        $summary = $this->tasks->buildBriefingSummary($pending);

        $items = array_map(fn($t) => [
            'id' => (int)$t->id,
            'type' => $t->task_type,
            'result' => json_decode($t->task_result, true),
            'credits_used' => (int)$t->credits_used,
            'completed_at' => $t->completed_at,
        ], $pending);

        Response::success([
            'has_briefing' => !empty($pending),
            'count' => count($pending),
            'summary' => $summary,
            'items' => $items,
        ]);
    }

    /** POST /agent/tasks/briefing/{id}/read */
    public function markRead(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Unauthorized', 401); return; }

        $id = (int)($params['id'] ?? 0);
        $this->tasks->markBriefingDelivered($id);
        Response::success(null, 'OK');
    }
}

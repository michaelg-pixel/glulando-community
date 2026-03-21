<?php
/**
 * AgentTaskService v1.0
 * Verwaltet geplante KI-Aufgaben (Nacht-Tasks, Morgen-Briefing).
 * 
 * Admin sagt: "Analysiere meine Salespage ueber Nacht"
 * -> Task wird in agent_tasks gespeichert
 * -> Cron (NightTaskRunner) arbeitet Queue ab
 * -> Morgens zeigt Bubble das Ergebnis
 *
 * Task-Typen:
 *   analyze_page    — Seite analysieren + Optimierungsvorschlaege
 *   content_draft   — Content-Entwuerfe generieren
 *   churn_check     — Inaktive Members identifizieren + Nachrichten
 *   weekly_report   — Wochen-Report fuer Admin
 *   credit_forecast — Credit-Verbrauchsprognose
 *   rag_gap_scan    — Wissensluecken in RAG erkennen
 *   morning_briefing — Automatisches Morgen-Briefing
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentTaskService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Task in die Queue legen */
    public function queue(int $wid, int $userId, string $type, array $input, ?string $scheduledAt = null, int $estCredits = 2): ?int
    {
        $validTypes = ['analyze_page','content_draft','churn_check','weekly_report','credit_forecast','rag_gap_scan','morning_briefing'];
        if (!in_array($type, $validTypes)) return null;

        // Credit-Check: genug Guthaben?
        $balance = $this->db->queryOne(
            "SELECT COALESCE(SUM(amount),0) as bal FROM webapp_credits WHERE webapp_id = ?", [$wid]
        );
        if (($balance->bal ?? 0) < $estCredits) return null;

        // Max 10 offene Tasks pro Admin (Schutz vor Spam)
        $open = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_tasks WHERE webapp_id = ? AND status IN ('queued','running')", [$wid]
        );
        if (($open->cnt ?? 0) >= 10) return null;

        return $this->db->insert(
            "INSERT INTO agent_tasks (webapp_id, user_id, task_type, task_input, credits_estimated, scheduled_at, status)
             VALUES (?, ?, ?, ?, ?, ?, 'queued')",
            [$wid, $userId, $type, json_encode($input, JSON_UNESCAPED_UNICODE), $estCredits, $scheduledAt]
        );
    }

    /** Naechste faellige Tasks holen (fuer Cron) */
    public function getReadyTasks(int $limit = 5): array
    {
        return $this->db->query(
            "SELECT t.*, w.name as webapp_name
             FROM agent_tasks t
             JOIN webapps w ON w.id = t.webapp_id
             WHERE t.status = 'queued'
               AND (t.scheduled_at IS NULL OR t.scheduled_at <= NOW())
             ORDER BY t.created_at ASC
             LIMIT ?", [$limit]
        );
    }

    /** Task starten */
    public function markRunning(int $taskId): void
    {
        $this->db->execute(
            "UPDATE agent_tasks SET status = 'running', started_at = NOW() WHERE id = ?", [$taskId]
        );
    }

    /** Task erfolgreich abschliessen */
    public function complete(int $taskId, array $result, int $creditsUsed): void
    {
        $this->db->execute(
            "UPDATE agent_tasks SET status = 'completed', task_result = ?, credits_used = ?, completed_at = NOW() WHERE id = ?",
            [json_encode($result, JSON_UNESCAPED_UNICODE), $creditsUsed, $taskId]
        );
    }

    /** Task fehlgeschlagen */
    public function fail(int $taskId, string $error): void
    {
        $this->db->execute(
            "UPDATE agent_tasks SET status = 'failed', error_message = ?, completed_at = NOW() WHERE id = ?",
            [$error, $taskId]
        );
    }

    /** Ungelesene Ergebnisse fuer Morgen-Briefing holen */
    public function getPendingBriefings(int $userId): array
    {
        return $this->db->query(
            "SELECT id, task_type, task_input, task_result, credits_used, completed_at
             FROM agent_tasks
             WHERE user_id = ? AND status = 'completed' AND briefing_delivered = 0
             ORDER BY completed_at DESC LIMIT 10", [$userId]
        );
    }

    /** Briefing als zugestellt markieren */
    public function markBriefingDelivered(int $taskId): void
    {
        $this->db->execute(
            "UPDATE agent_tasks SET briefing_delivered = 1, briefing_delivered_at = NOW() WHERE id = ?", [$taskId]
        );
    }

    /** Zusammenfassung fuer Bubble generieren */
    public function buildBriefingSummary(array $tasks): string
    {
        if (empty($tasks)) return '';

        $count = count($tasks);
        $totalCredits = array_sum(array_column($tasks, 'credits_used'));
        $lines = ["Ich habe ueber Nacht {$count} Aufgaben erledigt ({$totalCredits} Credits):"];

        foreach ($tasks as $t) {
            $result = json_decode($t->task_result, true) ?: [];
            $summary = $result['summary'] ?? 'Ergebnis liegt vor';
            $icon = match($t->task_type) {
                'analyze_page' => 'Seitenanalyse',
                'content_draft' => 'Content-Entwurf',
                'churn_check' => 'Churn-Check',
                'weekly_report' => 'Wochen-Report',
                'credit_forecast' => 'Credit-Prognose',
                'rag_gap_scan' => 'Wissensluecken-Scan',
                default => $t->task_type,
            };
            $lines[] = "- {$icon}: {$summary}";
        }

        $lines[] = "\nSag 'Details' zu einer Aufgabe fuer mehr Infos.";
        return implode("\n", $lines);
    }
}

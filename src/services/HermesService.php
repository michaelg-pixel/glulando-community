<?php
/**
 * glulando.de — Hermes Service v1.0
 *
 * Zustand und Aufgaben des KI-Agenten Hermes je Mitglied.
 * Tabellen: member_agent_state (Gedaechtnis), member_agent_steps (Aufgaben).
 * Migration: migrations/2026_08_26_hermes_agent_state.sql
 *
 * Bewusst OHNE KI-Anbindung. Prompt-Block: HermesContextService.
 * Frust-Erkennung bleibt in FrustrationDetectorService, Ansprache in
 * agent_proactive_queue - hier wird nichts davon dupliziert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class HermesService
{
    public const PHASES = ['discovery', 'setup', 'traffic', 'offer', 'scale'];

    private const FAIR_USE_MONTH = 300;
    private const CHECKIN_DAYS   = 7;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /* ---------------------------------------------------------------- State */

    /**
     * Zustand laden. Legt beim ersten Aufruf eine Zeile an.
     */
    public function state(int $userId, int $webappId): ?object
    {
        if ($userId <= 0 || $webappId <= 0) return null;

        $row = $this->fetchState($userId, $webappId);
        if ($row) return $row;

        // UNIQUE(webapp_id,user_id) faengt parallele Requests ab
        $this->db->execute(
            "INSERT INTO member_agent_state (webapp_id, user_id, phase, phase_started_at, next_checkin_at)
             VALUES (?, ?, 'discovery', NOW(), DATE_ADD(NOW(), INTERVAL " . self::CHECKIN_DAYS . " DAY))
             ON DUPLICATE KEY UPDATE id = id",
            [$webappId, $userId]
        );

        return $this->fetchState($userId, $webappId);
    }

    private function fetchState(int $userId, int $webappId): ?object
    {
        $row = $this->db->queryOne(
            "SELECT * FROM member_agent_state WHERE webapp_id = ? AND user_id = ? LIMIT 1",
            [$webappId, $userId]
        );
        return $row ?: null;
    }

    /**
     * Profil aus dem Discovery-Interview speichern (merge, nicht ersetzen).
     */
    public function saveProfile(int $userId, int $webappId, array $profile): bool
    {
        $this->state($userId, $webappId);
        $current = $this->decode($this->fetchState($userId, $webappId)?->profile_json ?? null);
        $merged  = array_merge($current, $profile);

        return $this->db->execute(
            "UPDATE member_agent_state SET profile_json = ? WHERE webapp_id = ? AND user_id = ?",
            [$this->encode($merged), $webappId, $userId]
        ) >= 0;
    }

    /**
     * Entscheidung mit Begruendung festhalten - das macht Hermes langfristig wertvoll.
     * Beispiel: recordDecision($u, $w, 'kanal_tiktok', 'verworfen', 'will nicht vor die Kamera')
     */
    public function recordDecision(int $userId, int $webappId, string $key, string $value, string $reason = ''): bool
    {
        $this->state($userId, $webappId);
        $all = $this->decode($this->fetchState($userId, $webappId)?->decisions_json ?? null);

        $all[$key] = [
            'value'  => mb_substr($value, 0, 120),
            'reason' => mb_substr($reason, 0, 300),
            'at'     => date('Y-m-d'),
        ];

        return $this->db->execute(
            "UPDATE member_agent_state SET decisions_json = ? WHERE webapp_id = ? AND user_id = ?",
            [$this->encode($all), $webappId, $userId]
        ) >= 0;
    }

    public function setPhase(int $userId, int $webappId, string $phase): bool
    {
        if (!in_array($phase, self::PHASES, true)) return false;
        $this->state($userId, $webappId);

        return $this->db->execute(
            "UPDATE member_agent_state SET phase = ?, phase_started_at = NOW()
             WHERE webapp_id = ? AND user_id = ?",
            [$phase, $webappId, $userId]
        ) >= 0;
    }

    public function setGoal(int $userId, int $webappId, string $goal, ?int $weeklyHours = null): bool
    {
        $this->state($userId, $webappId);
        return $this->db->execute(
            "UPDATE member_agent_state SET goal_text = ?, weekly_hours = COALESCE(?, weekly_hours)
             WHERE webapp_id = ? AND user_id = ?",
            [mb_substr($goal, 0, 255), $weeklyHours, $webappId, $userId]
        ) >= 0;
    }

    /* -------------------------------------------------------------- Aufgaben */

    /**
     * Genau EINE offene Aufgabe. Bewusst kein Listen-Rueckgabewert.
     */
    public function nextStep(int $userId, int $webappId): ?object
    {
        $row = $this->db->queryOne(
            "SELECT * FROM member_agent_steps
             WHERE webapp_id = ? AND user_id = ? AND status = 'open'
             ORDER BY sort_order ASC, id ASC LIMIT 1",
            [$webappId, $userId]
        );
        return $row ?: null;
    }

    public function addStep(int $userId, int $webappId, string $title, array $opts = []): int
    {
        $title = trim(mb_substr($title, 0, 180));
        if ($title === '' || $userId <= 0 || $webappId <= 0) return 0;

        $dueDays = isset($opts['due_days']) ? max(1, (int)$opts['due_days']) : null;

        return (int)$this->db->insert(
            "INSERT INTO member_agent_steps
               (webapp_id, user_id, phase, title, detail, artifact_type, artifact_id, sort_order, due_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, " . ($dueDays ? "DATE_ADD(NOW(), INTERVAL {$dueDays} DAY)" : "NULL") . ")",
            [
                $webappId,
                $userId,
                $opts['phase'] ?? null,
                $title,
                isset($opts['detail']) ? mb_substr((string)$opts['detail'], 0, 2000) : null,
                $opts['artifact_type'] ?? null,
                isset($opts['artifact_id']) ? (int)$opts['artifact_id'] : null,
                isset($opts['sort_order']) ? (int)$opts['sort_order'] : $this->nextSortOrder($userId, $webappId),
            ]
        );
    }

    private function nextSortOrder(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(MAX(sort_order), 0) + 10 AS nxt FROM member_agent_steps
             WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
        return (int)($row->nxt ?? 10);
    }

    /**
     * user_id wird mitgeprueft - sonst koennte ein Mitglied fremde Aufgaben schliessen.
     */
    public function completeStep(int $stepId, int $userId, int $webappId): bool
    {
        $n = $this->db->execute(
            "UPDATE member_agent_steps SET status = 'done', done_at = NOW()
             WHERE id = ? AND user_id = ? AND webapp_id = ? AND status IN ('open','blocked')",
            [$stepId, $userId, $webappId]
        );
        return $n > 0;
    }

    public function blockStep(int $stepId, int $userId, int $webappId, string $reason): bool
    {
        $n = $this->db->execute(
            "UPDATE member_agent_steps SET status = 'blocked', blocked_reason = ?
             WHERE id = ? AND user_id = ? AND webapp_id = ? AND status = 'open'",
            [mb_substr($reason, 0, 255), $stepId, $userId, $webappId]
        );
        return $n > 0;
    }

    public function skipStep(int $stepId, int $userId, int $webappId): bool
    {
        $n = $this->db->execute(
            "UPDATE member_agent_steps SET status = 'skipped'
             WHERE id = ? AND user_id = ? AND webapp_id = ? AND status IN ('open','blocked')",
            [$stepId, $userId, $webappId]
        );
        return $n > 0;
    }

    /* -------------------------------------------------------------- Fair Use */

    /**
     * Zaehlt eine Nachricht. false = Kontingent erschoepft (Hinweis, keine Sperre).
     */
    public function countMessage(int $userId, int $webappId, int $limit = self::FAIR_USE_MONTH): bool
    {
        $s = $this->state($userId, $webappId);
        if (!$s) return true;

        $month = date('Y-m');
        $count = ((string)($s->msg_month ?? '') === $month) ? (int)$s->msg_count_month : 0;

        $this->db->execute(
            "UPDATE member_agent_state SET msg_month = ?, msg_count_month = ?
             WHERE webapp_id = ? AND user_id = ?",
            [$month, $count + 1, $webappId, $userId]
        );

        return ($count + 1) <= $limit;
    }

    /**
     * Faellige Check-ins fuer den Cron. Zustellung ueber agent_proactive_queue.
     */
    public function dueForCheckin(int $webappId, int $limit = 25): array
    {
        $limit = max(1, min(100, $limit));
        return $this->db->query(
            "SELECT user_id, phase, goal_text, last_checkin_at FROM member_agent_state
             WHERE webapp_id = ? AND status = 'active'
               AND (next_checkin_at IS NULL OR next_checkin_at <= NOW())
             ORDER BY next_checkin_at ASC LIMIT {$limit}",
            [$webappId]
        ) ?: [];
    }

    public function touchCheckin(int $userId, int $webappId, int $days = self::CHECKIN_DAYS): void
    {
        $days = max(1, min(60, $days));
        $this->db->execute(
            "UPDATE member_agent_state
                SET last_checkin_at = NOW(), next_checkin_at = DATE_ADD(NOW(), INTERVAL {$days} DAY)
              WHERE webapp_id = ? AND user_id = ?",
            [$webappId, $userId]
        );
    }

    /* --------------------------------------------------------------- Helfer */

    public function decode($json): array
    {
        if (empty($json)) return [];
        if (is_array($json)) return $json;
        $out = json_decode((string)$json, true);
        return is_array($out) ? $out : [];
    }

    private function encode(array $data): string
    {
        return (string)json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}

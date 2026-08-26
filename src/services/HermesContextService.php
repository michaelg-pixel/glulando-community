<?php
/**
 * glulando.de — Hermes Context Service v1.0
 *
 * Baut den Soll-gegen-Ist-Block fuer den System-Prompt von Hermes.
 * Soll = offene Aufgabe aus member_agent_steps.
 * Ist  = grobe Aktivitaet aus users.last_seen_at + member_view_log.
 *
 * KEIN Klick-Tracking: Hermes kennt seinen Plan, nicht jeden Mausweg.
 * Zustand/Aufgaben: HermesService.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class HermesContextService
{
    private const STAGNATION_DAYS = 14;
    private const ACTIVITY_DAYS   = 14;

    private Database $db;
    private HermesService $hermes;

    public function __construct(?HermesService $hermes = null)
    {
        $this->db     = Database::getInstance();
        $this->hermes = $hermes ?? new HermesService();
    }

    /**
     * Vollstaendiger Kontextblock. Leerstring, wenn kein Zustand vorhanden.
     */
    public function build(int $userId, int $webappId): string
    {
        $s = $this->hermes->state($userId, $webappId);
        if (!$s) return '';

        $parts = [];

        $head = 'PHASE: ' . ($s->phase ?? 'discovery');
        if (!empty($s->goal_text))    $head .= " | ZIEL: {$s->goal_text}";
        if (!empty($s->weekly_hours)) $head .= " | ZEITBUDGET: {$s->weekly_hours} h/Woche";
        $parts[] = $head;

        $profile = $this->hermes->decode($s->profile_json ?? null);
        if ($profile) {
            $lines = [];
            foreach ($profile as $k => $v) {
                if (is_scalar($v)) $lines[] = "- {$k}: " . mb_substr((string)$v, 0, 160);
            }
            if ($lines) $parts[] = "PROFIL:\n" . implode("\n", array_slice($lines, 0, 12));
        }

        $decisions = $this->hermes->decode($s->decisions_json ?? null);
        if ($decisions) {
            $lines = [];
            foreach (array_slice($decisions, -8, 8, true) as $k => $d) {
                $val = is_array($d) ? (string)($d['value'] ?? '') : (string)$d;
                $why = is_array($d) ? (string)($d['reason'] ?? '') : '';
                $lines[] = "- {$k}: {$val}" . ($why !== '' ? " (weil: {$why})" : '');
            }
            $parts[] = "FRUEHERE ENTSCHEIDUNGEN (gelten weiter):\n" . implode("\n", $lines);
        }

        $step = $this->hermes->nextStep($userId, $webappId);
        if ($step) {
            $due = !empty($step->due_at) ? ' | faellig: ' . date('d.m.Y', strtotime($step->due_at)) : '';
            $parts[] = "OFFENE AUFGABE: {$step->title}{$due}";
        } else {
            $parts[] = 'OFFENE AUFGABE: keine - naechsten Schritt festlegen.';
        }

        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS c, MAX(done_at) AS last_done FROM member_agent_steps
             WHERE webapp_id = ? AND user_id = ? AND status = 'done'",
            [$webappId, $userId]
        );
        $parts[] = 'ERLEDIGT GESAMT: ' . (int)($done->c ?? 0)
                 . (!empty($done->last_done) ? ' | zuletzt: ' . date('d.m.Y', strtotime($done->last_done)) : '');

        $act = $this->recentActivity($userId, $webappId);
        if ($act !== '') $parts[] = "LETZTE AKTIVITAET:\n" . $act;

        $stagn = $this->stagnationDays($userId, $webappId);
        if ($stagn >= self::STAGNATION_DAYS) {
            $parts[] = "HINWEIS: Seit {$stagn} Tagen keine Aufgabe abgeschlossen. "
                     . 'Nicht mehr Aufgaben geben, sondern nachfragen was blockiert und die Aufgabe verkleinern.';
        }

        return implode("\n\n", $parts);
    }

    /**
     * Grobe Ist-Seite: letzter Besuch + zuletzt aufgerufene Bereiche.
     */
    public function recentActivity(int $userId, int $webappId): string
    {
        $lines = [];

        $u = $this->db->queryOne("SELECT last_seen_at FROM users WHERE id = ? LIMIT 1", [$userId]);
        if ($u && !empty($u->last_seen_at)) {
            $ts = strtotime($u->last_seen_at);
            if ($ts) {
                $days = (int)max(0, floor((time() - $ts) / 86400));
                $lines[] = '- zuletzt online: vor ' . $days . ' Tag(en)';
            }
        }

        $views = $this->db->query(
            "SELECT target_type, target_id, SUM(view_count) AS views, MAX(last_view_at) AS seen
             FROM member_view_log
             WHERE webapp_id = ? AND user_id = ?
               AND view_date > DATE_SUB(CURDATE(), INTERVAL " . self::ACTIVITY_DAYS . " DAY)
             GROUP BY target_type, target_id
             ORDER BY seen DESC LIMIT 5",
            [$webappId, $userId]
        );
        foreach (($views ?: []) as $v) {
            $lines[] = "- {$v->target_type} #{$v->target_id}: " . (int)($v->views ?? 0) . ' Aufruf(e)';
        }

        return implode("\n", $lines);
    }

    /**
     * Tage seit der letzten abgeschlossenen Aufgabe (Fallback: seit Anlage des Zustands).
     */
    public function stagnationDays(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(
                      (SELECT MAX(done_at) FROM member_agent_steps
                        WHERE webapp_id = ? AND user_id = ? AND status = 'done'),
                      (SELECT created_at FROM member_agent_state
                        WHERE webapp_id = ? AND user_id = ? LIMIT 1)
                    ) AS ref",
            [$webappId, $userId, $webappId, $userId]
        );

        $ref = $row->ref ?? null;
        if (!$ref) return 0;

        $ts = strtotime((string)$ref);
        if (!$ts) return 0;

        return (int)max(0, floor((time() - $ts) / 86400));
    }
}

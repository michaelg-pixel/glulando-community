<?php
/**
 * glulando.de — Course Tool Controller v1.2
 * v1.2: + Access-Check (Enrollment) + Tool-Report/Regenerate via Queue
 * v1.1: + ToolDataController Referenz
 * v1.0: Rendert Mini-Tools + Datenpersistenz fuer Members
 *
 * GET  /api/v1/course/{id}/tools           → Tools eines Kurses laden
 * GET  /api/v1/tool/{id}/render            → Tool-HTML laden (iframe)
 * GET  /api/v1/tool-data/{id}/{key}        → User-Daten lesen
 * POST /api/v1/tool-data/{id}/{key}        → User-Daten speichern
 * POST /api/v1/admin/course/{id}/generate-tools → Tools generieren
 * POST /api/v1/tool/{id}/report            → Tool als defekt melden + Regenerate
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseToolGeneratorService;

class CourseToolController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/course/{id}/tools */
    public function listTools(array $params): void
    {
        $user = $this->auth();
        $courseId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        if (!$this->hasAccess($user, $courseId, $wid)) {
            Response::error('Kein Zugriff auf diesen Kurs.', 403);
            return;
        }

        $tools = $this->db->query(
            "SELECT id, name, description, tool_type, icon, has_persistence, code_status
             FROM course_tools WHERE course_id = ? AND webapp_id = ? AND active = 1 AND code_status = 'ready'
             ORDER BY sort_order",
            [$courseId, $wid]
        );

        Response::success(['tools' => $tools ?: []]);
    }

    /** GET /api/v1/tool/{id}/render */
    public function renderTool(array $params): void
    {
        $user = $this->auth();
        $toolId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $tool = $this->db->queryOne(
            "SELECT code_html, name, course_id, webapp_id FROM course_tools WHERE id = ? AND code_status = 'ready' AND active = 1",
            [$toolId]
        );

        if (!$tool || empty($tool->code_html)) {
            Response::error('Tool nicht gefunden.', 404);
            return;
        }

        if (!$this->hasAccess($user, (int)$tool->course_id, (int)$tool->webapp_id)) {
            Response::error('Kein Zugriff.', 403);
            return;
        }

        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $tool->code_html;
        exit;
    }

    /** POST /api/v1/tool/{id}/report — Tool als defekt melden + Queue-Regenerate */
    public function reportTool(array $params): void
    {
        $user = $this->auth();
        $toolId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $tool = $this->db->queryOne(
            "SELECT id, course_id, webapp_id, name, code_status FROM course_tools WHERE id = ? AND active = 1",
            [$toolId]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if (!$this->hasAccess($user, (int)$tool->course_id, (int)$tool->webapp_id)) {
            Response::error('Kein Zugriff.', 403);
            return;
        }

        // Rate-Limit: max 1 Report pro Tool pro User pro 24h
        $recent = $this->db->queryOne(
            "SELECT id FROM course_tool_reports WHERE tool_id = ? AND user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)",
            [$toolId, $user->sub]
        );
        if ($recent) {
            Response::success(null, 'Bereits gemeldet — wird bearbeitet.');
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $reason = mb_substr(trim($input['reason'] ?? ''), 0, 500);

        // Report speichern
        $this->db->insert(
            "INSERT INTO course_tool_reports (tool_id, course_id, webapp_id, user_id, reason, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$toolId, $tool->course_id, $tool->webapp_id, $user->sub, $reason ?: 'Tool funktioniert nicht']
        );

        // Wie oft wurde dieses Tool gemeldet? Ab 2 Reports: auto-regenerate
        $reportCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_tool_reports WHERE tool_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$toolId]
        );
        $cnt = (int)($reportCount->cnt ?? 0);

        if ($cnt >= 2) {
            // Schon ein Regenerate in der Queue?
            $queued = $this->db->queryOne(
                "SELECT id FROM course_generation_queue WHERE course_id = ? AND task_type = 'tool_generation' AND status IN ('pending','processing') AND JSON_EXTRACT(payload, '$.tool_id') = ?",
                [$tool->course_id, $toolId]
            );
            if (!$queued) {
                // Tool auf failed setzen + Regenerate queuen
                $this->db->execute("UPDATE course_tools SET code_status = 'idea', code_html = NULL WHERE id = ?", [$toolId]);
                $this->db->insert(
                    "INSERT INTO course_generation_queue (webapp_id, course_id, task_type, status, priority, payload, created_at) VALUES (?, ?, 'tool_generation', 'pending', 3, ?, NOW())",
                    [$tool->webapp_id, $tool->course_id, json_encode([
                        'course_id'    => (int)$tool->course_id,
                        'tool_id'      => $toolId,
                        'personalized' => true,
                        'user_id'      => $user->sub,
                        'reason'       => 'auto_regenerate_reports',
                    ])]
                );
            }
            Response::success(['regenerating' => true], 'Tool wird neu erstellt.');
        } else {
            Response::success(['regenerating' => false], 'Danke f\u00fcr die Meldung!');
        }
    }

    /** GET /api/v1/tool-data/{id}/{key} */
    public function loadData(array $params): void
    {
        $user = $this->auth();
        $toolId = (int)($params['id'] ?? 0);
        $key = trim($params['key'] ?? '');

        if (!$toolId || empty($key)) { Response::error('Tool-ID und Key erforderlich.', 422); return; }

        $row = $this->db->queryOne(
            "SELECT data_value FROM course_tool_user_data WHERE tool_id = ? AND user_id = ? AND data_key = ?",
            [$toolId, $user->sub, $key]
        );

        Response::success(['value' => $row ? json_decode($row->data_value, true) : null]);
    }

    /** POST /api/v1/tool-data/{id}/{key} */
    public function saveData(array $params): void
    {
        $user = $this->auth();
        $toolId = (int)($params['id'] ?? 0);
        $key = trim($params['key'] ?? '');
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        if (!$toolId || empty($key)) { Response::error('Tool-ID und Key erforderlich.', 422); return; }

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id FROM course_tools WHERE id = ? AND active = 1",
            [$toolId]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $value = json_encode($input['value'] ?? null);

        $this->db->execute(
            "INSERT INTO course_tool_user_data (tool_id, user_id, data_key, data_value, created_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE data_value = VALUES(data_value)",
            [$toolId, $user->sub, $key, $value]
        );

        Response::success(null, 'Gespeichert.');
    }

    /** POST /api/v1/admin/course/{id}/generate-tools */
    public function generateTools(array $params): void
    {
        $this->auth();
        $courseId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $existing = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_tools WHERE course_id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if ($existing && (int)$existing->cnt > 0) {
            Response::error('Kurs hat bereits Tools. Loesche erst die bestehenden.', 409);
            return;
        }

        $svc = new CourseToolGeneratorService();
        $result = $svc->generateForCourse($courseId, $wid);

        Response::success($result, "{$result['ideas']} Ideen, {$result['built']} gebaut.");
    }

    // ═══════════════════════════════════════════
    // Access-Check: Enrollment oder Free Course
    // ═══════════════════════════════════════════

    private function hasAccess(object $user, int $courseId, int $wid): bool
    {
        if (!$courseId) return false;

        // Admins + SuperAdmins haben immer Zugriff
        $role = $user->role ?? '';
        if (in_array($role, ['admin', 'superadmin'])) return true;

        // Kurs access_level pruefen
        $course = $this->db->queryOne(
            "SELECT access_level FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) return false;

        // Kostenlose Kurse: jeder Member
        if (($course->access_level ?? '') === 'member') return true;

        // Premium-Kurs: Enrollment pruefen
        $enrolled = $this->db->queryOne(
            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ? AND status = 'active'",
            [$user->sub, $courseId]
        );
        return (bool)$enrolled;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

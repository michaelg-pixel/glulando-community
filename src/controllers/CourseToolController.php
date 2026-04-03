<?php
/**
 * glulando.de — Course Tool Controller v1.0
 * Rendert Mini-Tools + Datenpersistenz fuer Members
 *
 * GET  /api/v1/course/{id}/tools        → Tools eines Kurses laden
 * GET  /api/v1/tool/{id}/render         → Tool-HTML laden
 * GET  /api/v1/tool-data/{id}/{key}     → User-Daten lesen
 * POST /api/v1/tool-data/{id}/{key}     → User-Daten speichern
 * POST /api/v1/admin/course/{id}/generate-tools → Tools generieren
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

    /** GET /api/v1/course/{id}/tools — Tools eines Kurses */
    public function listTools(array $params): void
    {
        $this->auth();
        $courseId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $tools = $this->db->query(
            "SELECT id, name, description, tool_type, icon, has_persistence, code_status
             FROM course_tools WHERE course_id = ? AND webapp_id = ? AND active = 1 AND code_status = 'ready'
             ORDER BY sort_order",
            [$courseId, $wid]
        );

        Response::success(['tools' => $tools ?: []]);
    }

    /** GET /api/v1/tool/{id}/render — Tool-HTML fuer iframe */
    public function renderTool(array $params): void
    {
        $this->auth();
        $toolId = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT code_html, name FROM course_tools WHERE id = ? AND code_status = 'ready' AND active = 1",
            [$toolId]
        );

        if (!$tool || empty($tool->code_html)) {
            Response::error('Tool nicht gefunden.', 404);
            return;
        }

        // HTML direkt ausgeben fuer iframe
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        echo $tool->code_html;
        exit;
    }

    /** GET /api/v1/tool-data/{id}/{key} — User-Daten lesen */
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

    /** POST /api/v1/tool-data/{id}/{key} — User-Daten speichern */
    public function saveData(array $params): void
    {
        $user = $this->auth();
        $toolId = (int)($params['id'] ?? 0);
        $key = trim($params['key'] ?? '');
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        if (!$toolId || empty($key)) { Response::error('Tool-ID und Key erforderlich.', 422); return; }

        // Tool gehoert zur WebApp des Users?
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

    /** POST /api/v1/admin/course/{id}/generate-tools — Tools generieren (Admin) */
    public function generateTools(array $params): void
    {
        $this->auth();
        $courseId = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'] ?? 0;

        // Schon Tools vorhanden?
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

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

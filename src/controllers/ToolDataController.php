<?php
/**
 * glulando.de — Tool Data Controller v1.1
 * v1.1: FIX toolExists() — prueft jetzt BEIDE Tabellen (generated_tools + course_tools)
 *       FIX saveByKey() — neuer Endpoint POST /{toolId}/{key} fuer Tool-HTML-Kompatibilitaet
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ToolDataController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/tool-data/{toolId} */
    public function getAll(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        if (!$toolId) { Response::error('Tool-ID fehlt.', 400); return; }
        if (!$this->toolExists($toolId)) { Response::error('Tool nicht gefunden.', 404); return; }

        $rows = $this->db->query(
            "SELECT data_key, data_value, updated_at FROM tool_user_data WHERE tool_id = ? AND user_id = ? ORDER BY data_key",
            [$toolId, $user->sub]
        );

        $data = [];
        foreach ($rows ?: [] as $r) {
            $data[$r->data_key] = [
                'value'      => json_decode($r->data_value, true),
                'updated_at' => $r->updated_at,
            ];
        }

        Response::success(['tool_id' => $toolId, 'data' => $data, 'count' => count($data)]);
    }

    /** GET /api/v1/tool-data/{toolId}/{key} */
    public function getKey(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        $key = $params['key'] ?? '';
        if (!$toolId || !$key) { Response::error('Tool-ID oder Key fehlt.', 400); return; }

        $row = $this->db->queryOne(
            "SELECT data_value, updated_at FROM tool_user_data WHERE tool_id = ? AND user_id = ? AND data_key = ?",
            [$toolId, $user->sub, $key]
        );

        // Nicht gefunden = leerer Wert (kein 404 — Tool ist neu gestartet)
        Response::success([
            'key'   => $key,
            'value' => $row ? json_decode($row->data_value, true) : null,
        ]);
    }

    /** POST /api/v1/tool-data/{toolId} — Batch/Key-Value Save */
    public function save(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        if (!$toolId) { Response::error('Tool-ID fehlt.', 400); return; }
        if (!$this->toolExists($toolId)) { Response::error('Tool nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $entries = $input['entries'] ?? null;
        if (!$entries && isset($input['key'])) {
            $entries = [['key' => $input['key'], 'value' => $input['value'] ?? null]];
        }
        if (!$entries || !is_array($entries)) {
            Response::error('key + value oder entries[] erforderlich.', 422);
            return;
        }
        if (count($entries) > 50) { Response::error('Max 50 pro Request.', 422); return; }

        $saved = 0;
        foreach ($entries as $entry) {
            $key = trim($entry['key'] ?? '');
            if (!$key || strlen($key) > 100) continue;
            $value = json_encode($entry['value'] ?? null, JSON_UNESCAPED_UNICODE);
            if (strlen($value) > 1048576) continue;

            $this->db->execute(
                "INSERT INTO tool_user_data (tool_id, user_id, data_key, data_value) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE data_value = VALUES(data_value)",
                [$toolId, $user->sub, $key, $value]
            );
            $saved++;
        }

        Response::success(['saved' => $saved]);
    }

    /**
     * POST /api/v1/tool-data/{toolId}/{key} — Direktes Key-Save
     * v1.1: Neuer Endpoint — generierte Tool-HTML-Dateien rufen POST /{toolId}/{key} auf
     * Body: { "value": ... }
     */
    public function saveByKey(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        $key = trim($params['key'] ?? '');
        if (!$toolId || !$key) { Response::error('Tool-ID oder Key fehlt.', 400); return; }
        if (!$this->toolExists($toolId)) { Response::error('Tool nicht gefunden.', 404); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $value = json_encode($input['value'] ?? null, JSON_UNESCAPED_UNICODE);
        if (strlen($value) > 1048576) { Response::error('Wert zu gross.', 422); return; }

        $this->db->execute(
            "INSERT INTO tool_user_data (tool_id, user_id, data_key, data_value) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE data_value = VALUES(data_value)",
            [$toolId, $user->sub, $key, $value]
        );

        Response::success(null, 'Gespeichert.');
    }

    /** DELETE /api/v1/tool-data/{toolId}/{key} */
    public function deleteKey(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        $key = $params['key'] ?? '';
        if (!$toolId || !$key) { Response::error('Tool-ID oder Key fehlt.', 400); return; }

        $this->db->execute(
            "DELETE FROM tool_user_data WHERE tool_id = ? AND user_id = ? AND data_key = ?",
            [$toolId, $user->sub, $key]
        );

        Response::success(null, 'Geloescht.');
    }

    private function requireAuth(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    /**
     * v1.1 FIX: Prueft BEIDE Tool-Tabellen
     */
    private function toolExists(int $toolId): bool
    {
        $t = $this->db->queryOne(
            "SELECT id FROM generated_tools WHERE id = ? UNION SELECT id FROM course_tools WHERE id = ? LIMIT 1",
            [$toolId, $toolId]
        );
        return (bool) $t;
    }
}

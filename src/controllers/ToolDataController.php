<?php
/**
 * glulando.de — Tool Data Controller v1.0
 * CRUD API fuer persistente Tool-User-Daten
 * Tools rufen diese API auf um Nutzerdaten zu speichern/laden
 * 
 * GET    /api/v1/tool-data/{toolId}          → Alle Daten des Users fuer ein Tool
 * GET    /api/v1/tool-data/{toolId}/{key}    → Einzelner Key
 * POST   /api/v1/tool-data/{toolId}          → Key-Value speichern (upsert)
 * DELETE /api/v1/tool-data/{toolId}/{key}    → Key loeschen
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

    /**
     * GET /api/v1/tool-data/{toolId} — Alle Daten des Users laden
     */
    public function getAll(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        if (!$toolId) { Response::error('Tool-ID fehlt.', 400); return; }

        if (!$this->toolExists($toolId)) {
            Response::error('Tool nicht gefunden.', 404);
            return;
        }

        $rows = $this->db->query(
            "SELECT data_key, data_value, updated_at FROM tool_user_data WHERE tool_id = ? AND user_id = ? ORDER BY data_key",
            [$toolId, $user->sub]
        );

        $data = [];
        foreach ($rows as $r) {
            $data[$r->data_key] = [
                'value'      => json_decode($r->data_value, true),
                'updated_at' => $r->updated_at,
            ];
        }

        Response::success(['tool_id' => $toolId, 'data' => $data, 'count' => count($data)]);
    }

    /**
     * GET /api/v1/tool-data/{toolId}/{key} — Einzelnen Key laden
     */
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

        if (!$row) { Response::error('Key nicht gefunden.', 404); return; }

        Response::success([
            'key'        => $key,
            'value'      => json_decode($row->data_value, true),
            'updated_at' => $row->updated_at,
        ]);
    }

    /**
     * POST /api/v1/tool-data/{toolId} — Key-Value speichern (Upsert)
     * Body: { "key": "weight_log", "value": {...} }
     * Oder Batch: { "entries": [{ "key": "...", "value": {...} }, ...] }
     */
    public function save(array $params = []): void
    {
        $user = $this->requireAuth();
        $toolId = (int) ($params['toolId'] ?? 0);
        if (!$toolId) { Response::error('Tool-ID fehlt.', 400); return; }

        if (!$this->toolExists($toolId)) {
            Response::error('Tool nicht gefunden.', 404);
            return;
        }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        // Batch-Modus
        $entries = $input['entries'] ?? null;
        if (!$entries && isset($input['key'])) {
            $entries = [['key' => $input['key'], 'value' => $input['value'] ?? null]];
        }

        if (!$entries || !is_array($entries)) {
            Response::error('key + value oder entries[] erforderlich.', 422);
            return;
        }

        // Max 50 Entries pro Request
        if (count($entries) > 50) {
            Response::error('Maximal 50 Eintraege pro Request.', 422);
            return;
        }

        $saved = 0;
        foreach ($entries as $entry) {
            $key = trim($entry['key'] ?? '');
            if (!$key || strlen($key) > 100) continue;

            $value = json_encode($entry['value'] ?? null, JSON_UNESCAPED_UNICODE);
            // Max 1MB pro Value
            if (strlen($value) > 1048576) continue;

            $this->db->execute(
                "INSERT INTO tool_user_data (tool_id, user_id, data_key, data_value) 
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE data_value = VALUES(data_value)",
                [$toolId, $user->sub, $key, $value]
            );
            $saved++;
        }

        Response::success(['saved' => $saved], "{$saved} Eintraege gespeichert.");
    }

    /**
     * DELETE /api/v1/tool-data/{toolId}/{key} — Key loeschen
     */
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

    // ─── Helpers ────────────────────────────────────────────

    private function requireAuth(): object
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        return $user;
    }

    private function toolExists(int $toolId): bool
    {
        $t = $this->db->queryOne("SELECT id FROM generated_tools WHERE id = ?", [$toolId]);
        return (bool) $t;
    }
}

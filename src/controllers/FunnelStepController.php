<?php
/**
 * glulando.de — Funnel Step Controller v1.0
 * Step-CRUD, reorder, link assets, Canvas-Positionen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FunnelStepController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /funnels/{id}/steps */
    public function addStep(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();

        $title = trim($input['title'] ?? 'Neuer Step');
        $type = trim($input['step_type'] ?? '');
        $validTypes = [
            'optin','vsl','salespage','thankyou','downsell',
            'webinar','course','podcast',
            'email_sequence','push','wait','condition',
            'checkout','upsell',
            'phone_call','call_booking','sms',
            'note','tag'
        ];
        if (!in_array($type, $validTypes)) {
            Response::error('Ungueltiger Step-Typ: ' . $type, 422);
        }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(step_order), 0) AS mx FROM funnel_steps WHERE funnel_id = ?",
            [$funnel->id]
        );

        $id = $this->db->insert(
            "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $funnel->id, $title, $type,
                ($maxOrder->mx ?? 0) + 1,
                json_encode($input['config'] ?? []),
                (int)($input['canvas_x'] ?? 0),
                (int)($input['canvas_y'] ?? 0),
            ]
        );
        Response::success(['id' => $id], 'Step hinzugefuegt.', 201);
    }

    /** PATCH /funnels/{id}/steps/{stepId} */
    public function updateStep(array $params = []): void
    {
        $step = $this->loadStep($params);
        $input = $this->json();
        $allowed = [
            'title','step_type','step_order','config',
            'linked_page_id','linked_webinar_id','linked_vsl_id','linked_course_id',
            'call_script','phone_provider',
            'email_trigger','email_tag',
            'push_title','push_body','push_delay_hours',
            'condition_rules','canvas_x','canvas_y','status'
        ];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $input)) continue;
            $val = $input[$f];
            if (in_array($f, ['config','condition_rules']) && is_array($val)) {
                $val = json_encode($val);
            }
            $fields[] = "{$f} = ?";
            $values[] = $val;
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }

        $values[] = $step->id;
        $this->db->execute(
            "UPDATE funnel_steps SET " . implode(', ', $fields) . " WHERE id = ?", $values
        );
        Response::success(null, 'Step aktualisiert.');
    }

    /** DELETE /funnels/{id}/steps/{stepId} */
    public function deleteStep(array $params = []): void
    {
        $step = $this->loadStep($params);
        $this->db->execute("DELETE FROM funnel_connections WHERE from_step_id = ? OR to_step_id = ?", [$step->id, $step->id]);
        $this->db->execute("DELETE FROM funnel_email_sequences WHERE step_id = ?", [$step->id]);
        $this->db->execute("DELETE FROM push_funnel_triggers WHERE step_id = ?", [$step->id]);
        $this->db->execute("DELETE FROM funnel_steps WHERE id = ?", [$step->id]);
        Response::success(null, 'Step geloescht.');
    }

    /** POST /funnels/{id}/steps/reorder */
    public function reorder(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();
        $order = $input['order'] ?? [];

        if (!is_array($order) || empty($order)) {
            Response::error('order Array erforderlich.', 422);
        }

        foreach ($order as $idx => $stepId) {
            $this->db->execute(
                "UPDATE funnel_steps SET step_order = ? WHERE id = ? AND funnel_id = ?",
                [$idx + 1, (int)$stepId, $funnel->id]
            );
        }
        Response::success(null, 'Reihenfolge aktualisiert.');
    }

    /** POST /funnels/{id}/steps/positions — Canvas-Positionen batch speichern */
    public function savePositions(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();
        $positions = $input['positions'] ?? [];

        foreach ($positions as $pos) {
            $stepId = (int)($pos['id'] ?? 0);
            if ($stepId < 1) continue;
            $this->db->execute(
                "UPDATE funnel_steps SET canvas_x = ?, canvas_y = ? WHERE id = ? AND funnel_id = ?",
                [(int)($pos['x'] ?? 0), (int)($pos['y'] ?? 0), $stepId, $funnel->id]
            );
        }
        Response::success(null, 'Positionen gespeichert.');
    }

    // ─── Connection Routes ─────────────────────────

    /** POST /funnels/{id}/connections */
    public function addConnection(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();
        $fromId = (int)($input['from_step_id'] ?? 0);
        $toId = (int)($input['to_step_id'] ?? 0);

        if ($fromId < 1 || $toId < 1 || $fromId === $toId) {
            Response::error('Ungueltige Step-IDs.', 422);
        }

        // Pruefen ob beide Steps zum Funnel gehoeren
        $check = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM funnel_steps WHERE funnel_id = ? AND id IN (?, ?)",
            [$funnel->id, $fromId, $toId]
        );
        if (($check->cnt ?? 0) < 2) {
            Response::error('Steps gehoeren nicht zu diesem Funnel.', 422);
        }

        $id = $this->db->insert(
            "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, label, condition_type, condition_value)
             VALUES (?, ?, ?, ?, ?, ?)",
            [
                $funnel->id, $fromId, $toId,
                $input['label'] ?? null,
                $input['condition_type'] ?? 'default',
                $input['condition_value'] ?? null,
            ]
        );
        Response::success(['id' => $id], 'Verbindung erstellt.', 201);
    }

    /** DELETE /funnels/{id}/connections/{connId} */
    public function deleteConnection(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $connId = (int)($params['connId'] ?? 0);
        $this->db->execute(
            "DELETE FROM funnel_connections WHERE id = ? AND funnel_id = ?",
            [$connId, $funnel->id]
        );
        Response::success(null, 'Verbindung geloescht.');
    }

    // ─── Helpers ─────────────────────────────────────

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function loadStep(array $params): object
    {
        $funnel = $this->loadFunnel($params);
        $stepId = (int)($params['stepId'] ?? 0);
        $s = $this->db->queryOne("SELECT * FROM funnel_steps WHERE id = ? AND funnel_id = ?", [$stepId, $funnel->id]);
        if (!$s) { Response::error('Step nicht gefunden.', 404); exit; }
        return $s;
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

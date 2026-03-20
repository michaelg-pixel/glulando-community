<?php
/**
 * glulando.de — Funnel Push Controller v1.0
 * Push-Trigger pro Step konfigurieren, senden, Analytics
 * Nutzt bestehenden PushService
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class FunnelPushController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/{id}/push */
    public function list(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $triggers = $this->db->query(
            "SELECT * FROM push_funnel_triggers WHERE funnel_id = ? ORDER BY delay_minutes ASC",
            [$funnel->id]
        );
        Response::success(['triggers' => array_map([$this, 'fmt'], $triggers)]);
    }

    /** POST /funnels/{id}/push */
    public function create(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();

        $id = $this->db->insert(
            "INSERT INTO push_funnel_triggers (funnel_id, step_id, trigger_type, trigger_value, push_title, push_body, push_url, delay_minutes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $funnel->id,
                (int)($input['step_id'] ?? 0),
                $input['trigger_type'] ?? 'manual',
                $input['trigger_value'] ?? null,
                $input['push_title'] ?? '',
                $input['push_body'] ?? '',
                $input['push_url'] ?? null,
                (int)($input['delay_minutes'] ?? 0),
            ]
        );
        Response::success(['id' => $id], 'Push-Trigger erstellt.', 201);
    }

    /** PATCH /funnels/{id}/push/{triggerId} */
    public function update(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $triggerId = (int)($params['triggerId'] ?? 0);
        $trigger = $this->db->queryOne(
            "SELECT id FROM push_funnel_triggers WHERE id = ? AND funnel_id = ?",
            [$triggerId, $funnel->id]
        );
        if (!$trigger) { Response::error('Trigger nicht gefunden.', 404); }

        $input = $this->json();
        $allowed = ['step_id','trigger_type','trigger_value','push_title','push_body','push_url','delay_minutes','status'];
        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $input)) continue;
            $fields[] = "{$f} = ?";
            $values[] = $input[$f];
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }

        $values[] = $triggerId;
        $this->db->execute("UPDATE push_funnel_triggers SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Push-Trigger aktualisiert.');
    }

    /** DELETE /funnels/{id}/push/{triggerId} */
    public function delete(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $triggerId = (int)($params['triggerId'] ?? 0);
        $this->db->execute("DELETE FROM push_funnel_triggers WHERE id = ? AND funnel_id = ?", [$triggerId, $funnel->id]);
        Response::success(null, 'Push-Trigger geloescht.');
    }

    /** POST /funnels/{id}/push/{triggerId}/send — Push manuell senden */
    public function send(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $triggerId = (int)($params['triggerId'] ?? 0);

        $trigger = $this->db->queryOne(
            "SELECT * FROM push_funnel_triggers WHERE id = ? AND funnel_id = ?",
            [$triggerId, $funnel->id]
        );
        if (!$trigger) { Response::error('Trigger nicht gefunden.', 404); }

        try {
            $pushService = new PushService();
            $sent = $pushService->sendToWebapp($wid, $trigger->push_title, $trigger->push_body, $trigger->push_url);

            $this->db->execute(
                "UPDATE push_funnel_triggers SET stats_sent = stats_sent + ? WHERE id = ?",
                [$sent, $triggerId]
            );

            Response::success(['sent' => $sent], "{$sent} Push-Nachrichten gesendet.");
        } catch (\Throwable $e) {
            Response::error('Push fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /** GET /funnels/{id}/push/stats */
    public function stats(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $stats = $this->db->query(
            "SELECT trigger_type, push_title, stats_sent, stats_clicked, delay_minutes
             FROM push_funnel_triggers WHERE funnel_id = ? ORDER BY delay_minutes",
            [$funnel->id]
        );
        $totals = $this->db->queryOne(
            "SELECT SUM(stats_sent) as total_sent, SUM(stats_clicked) as total_clicked
             FROM push_funnel_triggers WHERE funnel_id = ?",
            [$funnel->id]
        );
        Response::success(['triggers' => $stats, 'totals' => $totals]);
    }

    // ─── Helpers ─────────────────────────────────────

    private function fmt(object $t): array
    {
        return [
            'id' => $t->id, 'funnel_id' => $t->funnel_id, 'step_id' => $t->step_id,
            'trigger_type' => $t->trigger_type, 'trigger_value' => $t->trigger_value,
            'push_title' => $t->push_title, 'push_body' => $t->push_body,
            'push_url' => $t->push_url, 'delay_minutes' => (int)$t->delay_minutes,
            'stats_sent' => (int)($t->stats_sent ?? 0),
            'stats_clicked' => (int)($t->stats_clicked ?? 0),
            'status' => $t->status,
        ];
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0);
        $webapp = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; }
        return $f;
    }

    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

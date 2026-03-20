<?php
/**
 * glulando.de — Funnel Controller v1.0
 * CRUD: list, show, create, update, delete, duplicate
 * Stats: stats, activate, pause
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FunnelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels */
    public function index(array $params = []): void
    {
        $webapp = $this->webapp();
        $funnels = $this->db->query(
            "SELECT f.*, 
                    (SELECT COUNT(*) FROM funnel_steps WHERE funnel_id = f.id) AS step_count
             FROM funnels f 
             WHERE f.webapp_id = ? 
             ORDER BY f.updated_at DESC",
            [$webapp->id]
        );
        Response::success([
            'funnels' => array_map([$this, 'fmt'], $funnels),
            'count'   => count($funnels)
        ]);
    }

    /** GET /funnels/{id} */
    public function show(array $params = []): void
    {
        $funnel = $this->load($params);

        $steps = $this->db->query(
            "SELECT * FROM funnel_steps WHERE funnel_id = ? ORDER BY step_order ASC",
            [$funnel->id]
        );
        $connections = $this->db->query(
            "SELECT * FROM funnel_connections WHERE funnel_id = ?",
            [$funnel->id]
        );

        $data = $this->fmt($funnel);
        $data['steps'] = array_map([$this, 'fmtStep'], $steps);
        $data['connections'] = array_map(fn($c) => [
            'id' => $c->id, 'from_step_id' => $c->from_step_id,
            'to_step_id' => $c->to_step_id, 'label' => $c->label,
            'condition_type' => $c->condition_type, 'condition_value' => $c->condition_value,
        ], $connections);

        Response::success(['funnel' => $data]);
    }

    /** POST /funnels */
    public function create(array $params = []): void
    {
        $webapp = $this->webapp();
        $input = $this->json();
        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }

        $id = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, status, created_by)
             VALUES (?, ?, ?, ?, 'draft', ?)",
            [
                $webapp->id, $title,
                $input['description'] ?? null,
                $input['template_type'] ?? 'custom',
                $this->user()->sub
            ]
        );
        Response::success(['id' => $id], 'Funnel erstellt.', 201);
    }

    /** PATCH /funnels/{id} */
    public function update(array $params = []): void
    {
        $funnel = $this->load($params);
        $input = $this->json();
        $allowed = ['title','description','template_type','status','settings'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $val = $input[$f];
                if ($f === 'settings' && is_array($val)) { $val = json_encode($val); }
                $fields[] = "{$f} = ?";
                $values[] = $val;
            }
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }

        $values[] = $funnel->id;
        $this->db->execute(
            "UPDATE funnels SET " . implode(', ', $fields) . " WHERE id = ?", $values
        );
        Response::success(null, 'Funnel aktualisiert.');
    }

    /** DELETE /funnels/{id} */
    public function delete(array $params = []): void
    {
        $funnel = $this->load($params);
        $this->db->execute("DELETE FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_email_sequences WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM push_funnel_triggers WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_steps WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnels WHERE id = ?", [$funnel->id]);
        Response::success(null, 'Funnel geloescht.');
    }

    /** POST /funnels/{id}/duplicate */
    public function duplicate(array $params = []): void
    {
        $funnel = $this->load($params);
        $webapp = $this->webapp();

        $newId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, settings, status, created_by)
             VALUES (?, ?, ?, ?, ?, 'draft', ?)",
            [
                $webapp->id, $funnel->title . ' (Kopie)',
                $funnel->description, $funnel->template_type,
                $funnel->settings, $this->user()->sub
            ]
        );

        // Steps kopieren + Mapping fuer Connections
        $oldSteps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ?", [$funnel->id]);
        $stepMap = [];
        foreach ($oldSteps as $s) {
            $newStepId = $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$newId, $s->title, $s->step_type, $s->step_order, $s->config, $s->canvas_x, $s->canvas_y, $s->status]
            );
            $stepMap[$s->id] = $newStepId;
        }

        // Connections kopieren mit neuen Step-IDs
        $oldConns = $this->db->query("SELECT * FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        foreach ($oldConns as $c) {
            $fromNew = $stepMap[$c->from_step_id] ?? null;
            $toNew = $stepMap[$c->to_step_id] ?? null;
            if ($fromNew && $toNew) {
                $this->db->insert(
                    "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, label, condition_type, condition_value)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    [$newId, $fromNew, $toNew, $c->label, $c->condition_type, $c->condition_value]
                );
            }
        }

        Response::success(['id' => $newId], 'Funnel dupliziert.');
    }

    /** POST /funnels/{id}/activate */
    public function activate(array $params = []): void
    {
        $funnel = $this->load($params);
        $this->db->execute("UPDATE funnels SET status = 'active' WHERE id = ?", [$funnel->id]);
        Response::success(null, 'Funnel aktiviert.');
    }

    /** POST /funnels/{id}/pause */
    public function pause(array $params = []): void
    {
        $funnel = $this->load($params);
        $this->db->execute("UPDATE funnels SET status = 'paused' WHERE id = ?", [$funnel->id]);
        Response::success(null, 'Funnel pausiert.');
    }

    /** GET /funnels/{id}/stats */
    public function stats(array $params = []): void
    {
        $funnel = $this->load($params);
        $steps = $this->db->query(
            "SELECT fs.id, fs.title, fs.step_type,
                    lp.view_count, lp.conversion_count
             FROM funnel_steps fs
             LEFT JOIN landing_pages lp ON lp.funnel_step_id = fs.id
             WHERE fs.funnel_id = ?
             ORDER BY fs.step_order",
            [$funnel->id]
        );
        $emails = $this->db->query(
            "SELECT SUM(stats_sent) as sent, SUM(stats_opened) as opened, SUM(stats_clicked) as clicked
             FROM funnel_email_sequences WHERE funnel_id = ?",
            [$funnel->id]
        );
        Response::success([
            'funnel_id'  => $funnel->id,
            'steps'      => $steps,
            'email_stats' => $emails[0] ?? null,
            'total_views' => (int)$funnel->total_views,
            'total_conversions' => (int)$funnel->total_conversions,
        ]);
    }

    // ─── Helpers ─────────────────────────────────────

    private function fmt(object $f): array
    {
        return [
            'id' => $f->id, 'webapp_id' => $f->webapp_id,
            'title' => $f->title, 'description' => $f->description,
            'template_type' => $f->template_type, 'status' => $f->status,
            'health_score' => (int)($f->health_score ?? 0),
            'total_views' => (int)($f->total_views ?? 0),
            'total_conversions' => (int)($f->total_conversions ?? 0),
            'settings' => json_decode($f->settings ?? '{}', true),
            'step_count' => (int)($f->step_count ?? 0),
            'created_at' => $f->created_at,
            'updated_at' => $f->updated_at ?? null,
        ];
    }

    private function fmtStep(object $s): array
    {
        return [
            'id' => $s->id, 'funnel_id' => $s->funnel_id,
            'title' => $s->title, 'step_type' => $s->step_type,
            'step_order' => (int)$s->step_order,
            'config' => json_decode($s->config ?? '{}', true),
            'linked_page_id' => $s->linked_page_id,
            'linked_webinar_id' => $s->linked_webinar_id,
            'linked_vsl_id' => $s->linked_vsl_id,
            'linked_course_id' => $s->linked_course_id,
            'canvas_x' => (int)$s->canvas_x,
            'canvas_y' => (int)$s->canvas_y,
            'status' => $s->status,
        ];
    }

    private function load(array $params): object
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

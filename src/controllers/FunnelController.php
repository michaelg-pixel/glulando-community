<?php
/**
 * glulando.de — Funnel Controller v1.4
 * v1.4: Credit-Check bei activate + duplicate
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FunnelTemplateService;
use Glulando\Services\FunnelCreditService;

class FunnelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params = []): void
    {
        $webapp = $this->webapp();
        $funnels = $this->db->query(
            "SELECT f.*, (SELECT COUNT(*) FROM funnel_steps WHERE funnel_id = f.id) AS step_count
             FROM funnels f WHERE f.webapp_id = ? ORDER BY f.updated_at DESC",
            [$webapp->id]
        );
        // Balance mitliefern fuer Frontend
        $cs = new FunnelCreditService();
        $balance = $cs->check($webapp->id, 0)['balance'];
        Response::success(['funnels' => array_map([$this, 'fmt'], $funnels), 'count' => count($funnels), 'credits_balance' => $balance]);
    }

    public function show(array $params = []): void
    {
        $funnel = $this->load($params);
        $wid = $this->webapp()->id;
        $steps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ? ORDER BY step_order ASC", [$funnel->id]);
        $connections = $this->db->query("SELECT * FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        $data = $this->fmt($funnel);
        $data['steps'] = array_map([$this, 'fmtStep'], $steps);
        $data['connections'] = array_map(fn($c) => [
            'id' => $c->id, 'from_step_id' => $c->from_step_id, 'to_step_id' => $c->to_step_id,
            'label' => $c->label, 'condition_type' => $c->condition_type, 'condition_value' => $c->condition_value,
            'variant' => $c->variant ?? null,
        ], $connections);
        // Credit-Info mitliefern
        $cs = new FunnelCreditService();
        $data['credits'] = $cs->preview($funnel->id, $wid);
        Response::success(['funnel' => $data]);
    }

    public function create(array $params = []): void
    {
        $webapp = $this->webapp();
        $user = $this->user();
        $input = $this->json();
        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }

        $templateType = $input['template_type'] ?? 'custom';
        $niche = trim($input['niche'] ?? '');
        $price = trim($input['price'] ?? '297');

        $id = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, status, settings, created_by)
             VALUES (?, ?, ?, ?, 'draft', ?, ?)",
            [$webapp->id, $title, $input['description'] ?? null, $templateType,
             json_encode(['niche' => $niche, 'price' => $price]), $user->sub]
        );

        $stepCount = 0;
        if ($templateType !== 'custom') {
            $tplService = new FunnelTemplateService();
            $stepCount = $tplService->applyTemplate($id, $templateType, $webapp->id, $user->sub, $niche, $price);
        }

        Response::success(['id' => $id, 'step_count' => $stepCount], 'Funnel erstellt.', 201);
    }

    public function update(array $params = []): void
    {
        $funnel = $this->load($params);
        $input = $this->json();
        $allowed = ['title','description','template_type','status','settings'];
        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $input)) continue;
            $val = $input[$f];
            if ($f === 'settings' && is_array($val)) $val = json_encode($val);
            $fields[] = "{$f} = ?"; $values[] = $val;
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }
        $values[] = $funnel->id;
        $this->db->execute("UPDATE funnels SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Funnel aktualisiert.');
    }

    public function delete(array $params = []): void
    {
        $funnel = $this->load($params);
        $this->db->execute("UPDATE landing_pages SET funnel_id = NULL, funnel_step_id = NULL WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_email_sequences WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM push_funnel_triggers WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_split_tests WHERE step_id IN (SELECT id FROM funnel_steps WHERE funnel_id = ?)", [$funnel->id]);
        $this->db->execute("DELETE FROM funnel_steps WHERE funnel_id = ?", [$funnel->id]);
        $this->db->execute("DELETE FROM funnels WHERE id = ?", [$funnel->id]);
        Response::success(null, 'Funnel geloescht.');
    }

    /** POST /funnels/:id/duplicate — Credits pro Seiten-Step */
    public function duplicate(array $params = []): void
    {
        $funnel = $this->load($params);
        $webapp = $this->webapp();
        $user = $this->user();
        $cs = new FunnelCreditService();

        // Credit-Check
        $cost = $cs->getDuplicateCost($funnel->id, $webapp->id);
        if ($cost > 0) {
            $check = $cs->check($webapp->id, $cost);
            if (!$check['ok']) {
                Response::error('Nicht genug Credits zum Duplizieren. Benoetigt: ' . $check['cost'] . ', Vorhanden: ' . $check['balance'], 402);
                return;
            }
        }

        $newId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, template_type, settings, status, created_by) VALUES (?, ?, ?, ?, ?, 'draft', ?)",
            [$webapp->id, $funnel->title . ' (Kopie)', $funnel->description, $funnel->template_type, $funnel->settings, $user->sub]
        );
        $oldSteps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ?", [$funnel->id]);
        $stepMap = [];
        foreach ($oldSteps as $s) {
            $sid = $this->db->insert("INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$newId, $s->title, $s->step_type, $s->step_order, $s->config, $s->canvas_x, $s->canvas_y, $s->status]);
            $stepMap[$s->id] = $sid;
        }
        $oldConns = $this->db->query("SELECT * FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        foreach ($oldConns as $c) {
            $f = $stepMap[$c->from_step_id] ?? null; $t = $stepMap[$c->to_step_id] ?? null;
            if ($f && $t) {
                $this->db->insert("INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, label, condition_type, condition_value, variant) VALUES (?, ?, ?, ?, ?, ?, ?)",
                    [$newId, $f, $t, $c->label, $c->condition_type, $c->condition_value, $c->variant ?? null]);
            }
        }
        $oldSplits = $this->db->query("SELECT * FROM funnel_split_tests WHERE step_id IN (SELECT id FROM funnel_steps WHERE funnel_id = ?)", [$funnel->id]);
        foreach ($oldSplits as $sp) {
            $newSid = $stepMap[$sp->step_id] ?? null;
            if ($newSid) {
                $this->db->insert("INSERT INTO funnel_split_tests (step_id, variant_a_title, variant_b_title, traffic_split_a, status, winner) VALUES (?, ?, ?, ?, 'running', 'none')",
                    [$newSid, $sp->variant_a_title, $sp->variant_b_title, $sp->traffic_split_a]);
            }
        }

        // Credits abziehen
        if ($cost > 0) {
            try { $cs->charge($webapp->id, $user->sub, 'funnel_duplicate_step', 'Funnel dupliziert: ' . $funnel->title . ' (' . count($stepMap) . ' Steps)', $cost);
            } catch (\Throwable $e) {}
        }

        $newBalance = $cs->check($webapp->id, 0)['balance'];
        Response::success(['id' => $newId, 'step_count' => count($stepMap), 'credits_used' => $cost, 'credits_balance' => $newBalance], 'Funnel dupliziert.');
    }

    /** POST /funnels/:id/activate — 1 Credit */
    public function activate(array $params = []): void
    {
        $f = $this->load($params);
        $wid = $this->webapp()->id;
        $user = $this->user();
        $cs = new FunnelCreditService();

        // Nur beim ersten Aktivieren Credits abziehen
        if ($f->status === 'draft') {
            $cost = $cs->getActivateCost($wid);
            $check = $cs->check($wid, $cost);
            if (!$check['ok']) {
                Response::error('Nicht genug Credits. Benoetigt: ' . $check['cost'] . ', Vorhanden: ' . $check['balance'], 402);
                return;
            }
            try { $cs->charge($wid, $user->sub, 'funnel_activate', 'Funnel aktiviert: ' . $f->title, $cost);
            } catch (\Throwable $e) {}
        }

        $this->db->execute("UPDATE funnels SET status = 'active' WHERE id = ?", [$f->id]);
        $newBalance = $cs->check($wid, 0)['balance'];
        Response::success(['credits_balance' => $newBalance], 'Funnel aktiviert.');
    }

    public function pause(array $params = []): void
    {
        $f = $this->load($params);
        $this->db->execute("UPDATE funnels SET status = 'paused' WHERE id = ?", [$f->id]);
        Response::success(null, 'Funnel pausiert.');
    }

    public function stats(array $params = []): void
    {
        $f = $this->load($params);
        $steps = $this->db->query("SELECT fs.id, fs.title, fs.step_type, lp.view_count, lp.conversion_count FROM funnel_steps fs LEFT JOIN landing_pages lp ON lp.funnel_step_id = fs.id WHERE fs.funnel_id = ? ORDER BY fs.step_order", [$f->id]);
        Response::success(['funnel_id' => $f->id, 'steps' => $steps, 'total_views' => (int)$f->total_views, 'total_conversions' => (int)$f->total_conversions]);
    }

    private function fmt(object $f): array
    {
        return ['id' => $f->id, 'webapp_id' => $f->webapp_id, 'title' => $f->title, 'description' => $f->description,
            'template_type' => $f->template_type, 'status' => $f->status, 'health_score' => (int)($f->health_score ?? 0),
            'total_views' => (int)($f->total_views ?? 0), 'total_conversions' => (int)($f->total_conversions ?? 0),
            'settings' => json_decode($f->settings ?? '{}', true), 'step_count' => (int)($f->step_count ?? 0),
            'created_at' => $f->created_at, 'updated_at' => $f->updated_at ?? null];
    }
    private function fmtStep(object $s): array
    {
        return ['id' => $s->id, 'funnel_id' => $s->funnel_id, 'title' => $s->title, 'step_type' => $s->step_type,
            'step_order' => (int)$s->step_order, 'config' => json_decode($s->config ?? '{}', true),
            'linked_page_id' => $s->linked_page_id, 'linked_webinar_id' => $s->linked_webinar_id ?? null,
            'linked_vsl_id' => $s->linked_vsl_id ?? null, 'linked_course_id' => $s->linked_course_id ?? null,
            'canvas_x' => (int)$s->canvas_x, 'canvas_y' => (int)$s->canvas_y, 'status' => $s->status];
    }
    private function load(array $params): object
    {
        $id = (int)($params['id'] ?? 0); $w = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $w->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; } return $f;
    }
    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

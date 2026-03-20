<?php
/**
 * glulando.de — Funnel Controller v1.7
 * v1.7: Dankeseite-URL (thankyou_url) in Funnel-Liste + show()
 * v1.6.1: FIX custom_domains hat 'verified' statt 'status'
 * v1.6: Entry-URL (erste Seite) in Funnel-Liste + show()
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

        $entryMap = $this->loadEntryPages($webapp->id);
        $tyMap = $this->loadThankYouPages($webapp->id);
        $baseUrl = $this->getBaseUrl($webapp);

        $cs = new FunnelCreditService();
        $balance = $cs->check($webapp->id, 0)['balance'];

        $formatted = array_map(function($f) use ($entryMap, $tyMap, $baseUrl) {
            $data = $this->fmt($f);
            $entry = $entryMap[$f->id] ?? null;
            $data['entry_slug'] = $entry->slug ?? null;
            $data['entry_page_id'] = $entry->page_id ?? null;
            $data['entry_url'] = $entry ? $baseUrl . '/p/' . $entry->slug : null;
            $ty = $tyMap[$f->id] ?? null;
            $data['thankyou_slug'] = $ty->slug ?? null;
            $data['thankyou_page_id'] = $ty->page_id ?? null;
            $data['thankyou_url'] = $ty ? $baseUrl . '/p/' . $ty->slug : null;
            return $data;
        }, $funnels);

        Response::success(['funnels' => $formatted, 'count' => count($funnels), 'credits_balance' => $balance]);
    }

    public function show(array $params = []): void
    {
        $funnel = $this->load($params);
        $wid = $this->webapp()->id;
        $steps = $this->db->query("SELECT * FROM funnel_steps WHERE funnel_id = ? ORDER BY step_order ASC", [$funnel->id]);
        $connections = $this->db->query("SELECT * FROM funnel_connections WHERE funnel_id = ?", [$funnel->id]);
        $data = $this->fmt($funnel);

        $entryMap = $this->loadEntryPages($wid, $funnel->id);
        $tyMap = $this->loadThankYouPages($wid, $funnel->id);
        $baseUrl = $this->getBaseUrl($this->webapp());
        $entry = $entryMap[$funnel->id] ?? null;
        $data['entry_slug'] = $entry->slug ?? null;
        $data['entry_url'] = $entry ? $baseUrl . '/p/' . $entry->slug : null;
        $ty = $tyMap[$funnel->id] ?? null;
        $data['thankyou_slug'] = $ty->slug ?? null;
        $data['thankyou_url'] = $ty ? $baseUrl . '/p/' . $ty->slug : null;

        $data['steps'] = array_map([$this, 'fmtStep'], $steps);
        $data['connections'] = array_map(fn($c) => [
            'id' => $c->id, 'from_step_id' => $c->from_step_id, 'to_step_id' => $c->to_step_id,
            'label' => $c->label, 'condition_type' => $c->condition_type, 'condition_value' => $c->condition_value,
            'variant' => $c->variant ?? null,
        ], $connections);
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

    public function duplicate(array $params = []): void
    {
        $funnel = $this->load($params);
        $webapp = $this->webapp();
        $user = $this->user();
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
        Response::success(['id' => $newId, 'step_count' => count($stepMap)], 'Funnel dupliziert.');
    }

    public function activate(array $params = []): void
    {
        $f = $this->load($params);
        $this->db->execute("UPDATE funnels SET status = 'active' WHERE id = ?", [$f->id]);
        Response::success(null, 'Funnel aktiviert.');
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

    private function loadEntryPages(int $wid, ?int $funnelId = null): array
    {
        $sql = "SELECT fs.funnel_id, lp.slug, lp.id AS page_id
                FROM funnel_steps fs
                JOIN landing_pages lp ON lp.id = fs.linked_page_id
                WHERE fs.step_type != 'split_test' AND lp.slug IS NOT NULL
                AND fs.funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)";
        $params = [$wid];
        if ($funnelId) { $sql .= " AND fs.funnel_id = ?"; $params[] = $funnelId; }
        $sql .= " ORDER BY fs.funnel_id, fs.step_order ASC";
        $rows = $this->db->query($sql, $params);
        $map = [];
        foreach ($rows as $r) {
            $fid = (int)$r->funnel_id;
            if (!isset($map[$fid])) $map[$fid] = $r;
        }
        return $map;
    }

    /**
     * Dankeseiten laden — sucht Steps mit step_type 'thankyou' und deren verknuepfte Landing Pages
     */
    private function loadThankYouPages(int $wid, ?int $funnelId = null): array
    {
        $sql = "SELECT fs.funnel_id, lp.slug, lp.id AS page_id
                FROM funnel_steps fs
                JOIN landing_pages lp ON lp.id = fs.linked_page_id
                WHERE fs.step_type = 'thankyou' AND lp.slug IS NOT NULL
                AND fs.funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)";
        $params = [$wid];
        if ($funnelId) { $sql .= " AND fs.funnel_id = ?"; $params[] = $funnelId; }
        $sql .= " ORDER BY fs.funnel_id, fs.step_order ASC";
        $rows = $this->db->query($sql, $params);
        $map = [];
        foreach ($rows as $r) {
            $fid = (int)$r->funnel_id;
            // Erste Dankeseite pro Funnel nehmen
            if (!isset($map[$fid])) $map[$fid] = $r;
        }
        return $map;
    }

    private function getBaseUrl(object $webapp): string
    {
        // Custom Domain pruefen (verified = 1)
        try {
            $cd = $this->db->queryOne(
                "SELECT domain FROM custom_domains WHERE webapp_id = ? AND verified = 1 LIMIT 1",
                [$webapp->id]
            );
            if ($cd && !empty($cd->domain)) {
                return 'https://' . $cd->domain;
            }
        } catch (\Throwable $e) {
            // Tabelle/Spalte nicht vorhanden — ignorieren
        }

        // Subdomain Fallback
        $tenant = $this->db->queryOne("SELECT subdomain FROM tenants WHERE id = ?", [$webapp->tenant_id]);
        $sub = $tenant->subdomain ?? 'app';
        return 'https://' . $sub . '.glulando.de';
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
    private function webapp(): object {
        $u = $this->user();
        $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]);
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

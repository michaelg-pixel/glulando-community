<?php
/**
 * glulando.de — Funnel Step Controller v1.8
 * v1.8: + push_title/push_body/push_delay_hours in updateStep allowed
 * v1.7: + getStep GET Endpoint fuer Panel-Daten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FunnelPageTemplates;
use Glulando\Services\FunnelCreditService;

class FunnelStepController
{
    private Database $db;

    private const PAGE_TYPES = [
        'optin' => 'optin', 'vsl' => 'vsl_page', 'salespage' => 'salespage',
        'thankyou' => 'thankyou', 'downsell' => 'salespage',
        'checkout' => 'funnel', 'upsell' => 'funnel',
    ];

    private const VALID_TYPES = [
        'optin','vsl','salespage','thankyou','downsell',
        'webinar','course','podcast',
        'email_sequence','push','wait','condition',
        'checkout','upsell',
        'phone_call','call_booking','sms','note','tag',
        'split_test','exit_popup','countdown','utm_routing','whatsapp','booking',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /funnels/:id/steps/:stepId — Einzelnen Step laden */
    public function getStep(array $params = []): void
    {
        $step = $this->loadStep($params);
        Response::success(['step' => [
            'id' => $step->id,
            'funnel_id' => $step->funnel_id,
            'title' => $step->title,
            'step_type' => $step->step_type,
            'step_order' => (int)$step->step_order,
            'config' => json_decode($step->config ?? '{}', true),
            'linked_page_id' => $step->linked_page_id,
            'linked_webinar_id' => $step->linked_webinar_id ?? null,
            'linked_vsl_id' => $step->linked_vsl_id ?? null,
            'linked_course_id' => $step->linked_course_id ?? null,
            'call_script' => $step->call_script ?? null,
            'phone_provider' => $step->phone_provider ?? null,
            'email_trigger' => $step->email_trigger ?? null,
            'email_tag' => $step->email_tag ?? null,
            'push_title' => $step->push_title ?? null,
            'push_body' => $step->push_body ?? null,
            'push_delay_hours' => (int)($step->push_delay_hours ?? 0),
            'canvas_x' => (int)$step->canvas_x,
            'canvas_y' => (int)$step->canvas_y,
            'status' => $step->status,
            'upsell_price' => $step->upsell_price ?? null,
            'upsell_original_price' => $step->upsell_original_price ?? null,
            'upsell_label' => $step->upsell_label ?? null,
        ]]);
    }

    /** POST /funnels/:id/steps — Alle Elemente GRATIS */
    public function addStep(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input  = $this->json();
        $wid    = $GLOBALS['webapp_id'] ?? 0;
        $title  = trim($input['title'] ?? 'Neuer Step');
        $type   = trim($input['step_type'] ?? '');

        if (!in_array($type, self::VALID_TYPES)) {
            Response::error('Ungueltiger Step-Typ: ' . $type, 422);
            return;
        }

        $maxOrder = $this->db->queryOne(
            "SELECT COALESCE(MAX(step_order), 0) AS mx FROM funnel_steps WHERE funnel_id = ?",
            [$funnel->id]
        );

        $stepId = $this->db->insert(
            "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, canvas_x, canvas_y) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$funnel->id, $title, $type, ($maxOrder->mx ?? 0) + 1,
             json_encode($input['config'] ?? []),
             (int)($input['canvas_x'] ?? 0),
             (int)($input['canvas_y'] ?? 0)]
        );

        $linkedPageId = null;
        if (isset(self::PAGE_TYPES[$type])) {
            $settings = json_decode($funnel->settings ?? '{}', true);
            $linkedPageId = $this->autoCreatePage($funnel, $stepId, $title, $type, $wid, $settings['niche'] ?? '', $settings['price'] ?? '297');
        }

        Response::success(['id' => $stepId, 'linked_page_id' => $linkedPageId], 'Step hinzugefuegt.', 201);
    }

    /** GET /funnels/:id/credit-preview */
    public function creditPreview(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $wid    = $GLOBALS['webapp_id'] ?? 0;
        $cs     = new FunnelCreditService();
        Response::success($cs->preview($funnel->id, $wid));
    }

    private function autoCreatePage(object $funnel, int $stepId, string $title, string $stepType, int $wid, string $niche = '', string $price = '297'): ?int
    {
        $pageType = self::PAGE_TYPES[$stepType] ?? 'custom';
        $slug     = $this->generateSlug($title, $wid);
        $pageData = FunnelPageTemplates::generate($stepType, $niche, $title, $price);
        try {
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, funnel_id, funnel_step_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 'draft', ?, ?, ?, NOW())",
                [$wid, $title, $slug, $pageType, $pageData, $funnel->id, $stepId, $this->user()->sub]
            );
            $this->db->execute("UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?", [$pageId, $stepId]);
            return $pageId;
        } catch (\Throwable $e) {
            error_log("FunnelStep autoCreatePage: " . $e->getMessage());
            return null;
        }
    }

    private function generateSlug(string $title, int $wid): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        if (empty($base)) $base = 'page';
        $slug = $base; $i = 1;
        while ($this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $wid])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    public function updateStep(array $params = []): void
    {
        $step  = $this->loadStep($params);
        $input = $this->json();

        // v1.8: push_title, push_body, push_delay_hours hinzugefuegt
        $allowed = ['title','step_type','step_order','config','linked_page_id','linked_webinar_id',
                    'linked_vsl_id','linked_course_id','canvas_x','canvas_y','status',
                    'call_script','phone_provider','email_trigger','email_tag',
                    'push_title','push_body','push_delay_hours',
                    'upsell_price','upsell_original_price','upsell_label'];
        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (!array_key_exists($f, $input)) continue;
            $val = $input[$f];
            if (in_array($f, ['config','condition_rules']) && is_array($val)) $val = json_encode($val);
            $fields[] = "{$f} = ?"; $values[] = $val;
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); return; }
        $values[] = $step->id;
        $this->db->execute("UPDATE funnel_steps SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        if (isset($input['title']) && $step->linked_page_id) {
            $this->db->execute("UPDATE landing_pages SET title = ? WHERE id = ?", [trim($input['title']), $step->linked_page_id]);
        }
        Response::success(null, 'Step aktualisiert.');
    }

    public function deleteStep(array $params = []): void
    {
        $step = $this->loadStep($params);
        if ($step->linked_page_id) {
            $this->db->execute("UPDATE landing_pages SET funnel_id = NULL, funnel_step_id = NULL WHERE id = ?", [$step->linked_page_id]);
        }
        $this->db->execute("DELETE FROM funnel_connections WHERE from_step_id = ? OR to_step_id = ?", [$step->id, $step->id]);
        $this->db->execute("DELETE FROM funnel_email_sequences WHERE step_id = ?", [$step->id]);
        $this->db->execute("DELETE FROM push_funnel_triggers WHERE step_id = ?", [$step->id]);
        $this->db->execute("DELETE FROM funnel_split_tests WHERE step_id = ?", [$step->id]);
        $this->db->execute("DELETE FROM funnel_steps WHERE id = ?", [$step->id]);
        Response::success(null, 'Step geloescht.');
    }

    public function reorder(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $order  = ($this->json())['order'] ?? [];
        if (!is_array($order) || empty($order)) { Response::error('order Array erforderlich.', 422); return; }
        foreach ($order as $idx => $stepId) {
            $this->db->execute("UPDATE funnel_steps SET step_order = ? WHERE id = ? AND funnel_id = ?", [$idx + 1, (int)$stepId, $funnel->id]);
        }
        Response::success(null, 'Reihenfolge aktualisiert.');
    }

    public function savePositions(array $params = []): void
    {
        $funnel    = $this->loadFunnel($params);
        $positions = ($this->json())['positions'] ?? [];
        foreach ($positions as $pos) {
            $sid = (int)($pos['id'] ?? 0); if ($sid < 1) continue;
            $this->db->execute("UPDATE funnel_steps SET canvas_x = ?, canvas_y = ? WHERE id = ? AND funnel_id = ?",
                [(int)($pos['x'] ?? 0), (int)($pos['y'] ?? 0), $sid, $funnel->id]);
        }
        Response::success(null, 'Positionen gespeichert.');
    }

    public function addConnection(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input  = $this->json();
        $from   = (int)($input['from_step_id'] ?? 0);
        $to     = (int)($input['to_step_id']   ?? 0);
        $variant = in_array($input['variant'] ?? '', ['a','b']) ? $input['variant'] : null;
        if ($from < 1 || $to < 1 || $from === $to) { Response::error('Ungueltige Step-IDs.', 422); return; }
        $check = $this->db->queryOne("SELECT COUNT(*) AS cnt FROM funnel_steps WHERE funnel_id = ? AND id IN (?, ?)", [$funnel->id, $from, $to]);
        if (($check->cnt ?? 0) < 2) { Response::error('Steps gehoeren nicht zu diesem Funnel.', 422); return; }
        $this->ensureVariantColumn();
        $id = $this->db->insert(
            "INSERT INTO funnel_connections (funnel_id, from_step_id, to_step_id, label, condition_type, condition_value, variant) VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$funnel->id, $from, $to, $input['label'] ?? null, $input['condition_type'] ?? 'default', $input['condition_value'] ?? null, $variant]
        );
        Response::success(['id' => $id, 'variant' => $variant], 'Verbindung erstellt.', 201);
    }

    public function deleteConnection(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $connId = (int)($params['connId'] ?? 0);
        $this->db->execute("DELETE FROM funnel_connections WHERE id = ? AND funnel_id = ?", [$connId, $funnel->id]);
        Response::success(null, 'Verbindung geloescht.');
    }

    private function ensureVariantColumn(): void
    {
        static $done = false; if ($done) return;
        try { $col = $this->db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnel_connections' AND COLUMN_NAME = 'variant'");
            if (!$col) { $this->db->execute("ALTER TABLE funnel_connections ADD COLUMN variant ENUM('a','b') NULL DEFAULT NULL"); }
        } catch (\Throwable $e) {} $done = true;
    }

    private function loadFunnel(array $params): object
    {
        $id = (int)($params['id'] ?? 0); $w = $this->webapp();
        $f = $this->db->queryOne("SELECT * FROM funnels WHERE id = ? AND webapp_id = ?", [$id, $w->id]);
        if (!$f) { Response::error('Funnel nicht gefunden.', 404); exit; } return $f;
    }
    private function loadStep(array $params): object
    {
        $funnel = $this->loadFunnel($params); $sid = (int)($params['stepId'] ?? 0);
        $s = $this->db->queryOne("SELECT * FROM funnel_steps WHERE id = ? AND funnel_id = ?", [$sid, $funnel->id]);
        if (!$s) { Response::error('Step nicht gefunden.', 404); exit; } return $s;
    }
    private function user(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(): object { $u = $this->user(); $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$u->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

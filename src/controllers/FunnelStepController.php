<?php
/**
 * glulando.de — Funnel Step Controller v1.1
 * v1.1: Auto-Create Landing Page im Page Builder bei Seiten-Nodes
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FunnelStepController
{
    private Database $db;

    // Step-Typen die automatisch eine Landing Page bekommen
    private const PAGE_TYPES = [
        'optin'     => 'optin',
        'vsl'       => 'vsl_page',
        'salespage' => 'salespage',
        'thankyou'  => 'thankyou',
        'downsell'  => 'salespage',
        'checkout'  => 'funnel',
        'upsell'    => 'funnel',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /funnels/{id}/steps */
    public function addStep(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $input = $this->json();
        $wid = $GLOBALS['webapp_id'] ?? 0;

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

        $stepId = $this->db->insert(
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

        // Auto-Create Landing Page fuer Seiten-Nodes
        $linkedPageId = null;
        if (isset(self::PAGE_TYPES[$type])) {
            $linkedPageId = $this->autoCreatePage($funnel, $stepId, $title, $type, $wid);
        }

        Response::success([
            'id' => $stepId,
            'linked_page_id' => $linkedPageId,
        ], 'Step hinzugefuegt.', 201);
    }

    /**
     * Erstellt automatisch eine Landing Page im Page Builder.
     * Die Seite ist sofort im Builder bearbeitbar.
     */
    private function autoCreatePage(object $funnel, int $stepId, string $title, string $stepType, int $webappId): ?int
    {
        $pageType = self::PAGE_TYPES[$stepType] ?? 'custom';
        $slug = $this->generateSlug($title, $webappId);

        // Basis page_data mit einer leeren Section (damit der Builder nicht leer startet)
        $pageData = json_encode([
            'globalStyles' => [
                'maxWidth' => 'full',
                'font' => 'system',
                'bgColor' => '#ffffff',
                'textColor' => '#1e293b',
            ],
            'sections' => [
                [
                    'id' => 'hero_' . time(),
                    'type' => 'headline',
                    'content' => $title,
                    'settings' => ['size' => '2xl', 'align' => 'center', 'color' => '#1e293b'],
                ],
            ],
        ]);

        try {
            $pageId = $this->db->insert(
                "INSERT INTO landing_pages (webapp_id, title, slug, page_type, page_data, status, funnel_id, funnel_step_id, created_by, created_at)
                 VALUES (?, ?, ?, ?, ?, 'draft', ?, ?, ?, NOW())",
                [
                    $webappId,
                    $title,
                    $slug,
                    $pageType,
                    $pageData,
                    $funnel->id,
                    $stepId,
                    $this->user()->sub,
                ]
            );

            // Step mit Page verknuepfen
            $this->db->execute(
                "UPDATE funnel_steps SET linked_page_id = ? WHERE id = ?",
                [$pageId, $stepId]
            );

            return $pageId;
        } catch (\Throwable $e) {
            error_log("FunnelStep autoCreatePage failed: " . $e->getMessage());
            return null;
        }
    }

    private function generateSlug(string $title, int $webappId): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        if (empty($base)) $base = 'page';
        $slug = $base;
        $i = 1;
        while ($this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $webappId])) {
            $slug = $base . '-' . $i;
            $i++;
        }
        return $slug;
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

        // Wenn Titel geaendert, auch Landing Page Titel updaten
        if (isset($input['title']) && $step->linked_page_id) {
            $this->db->execute(
                "UPDATE landing_pages SET title = ? WHERE id = ?",
                [trim($input['title']), $step->linked_page_id]
            );
        }

        Response::success(null, 'Step aktualisiert.');
    }

    /** DELETE /funnels/{id}/steps/{stepId} */
    public function deleteStep(array $params = []): void
    {
        $step = $this->loadStep($params);

        // Verknuepfte Landing Page entfernen (optional: nur Verknuepfung, Page bleibt)
        if ($step->linked_page_id) {
            $this->db->execute(
                "UPDATE landing_pages SET funnel_id = NULL, funnel_step_id = NULL WHERE id = ?",
                [$step->linked_page_id]
            );
        }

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

    /** POST /funnels/{id}/steps/positions */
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
            [$funnel->id, $fromId, $toId, $input['label'] ?? null, $input['condition_type'] ?? 'default', $input['condition_value'] ?? null]
        );
        Response::success(['id' => $id], 'Verbindung erstellt.', 201);
    }

    /** DELETE /funnels/{id}/connections/{connId} */
    public function deleteConnection(array $params = []): void
    {
        $funnel = $this->loadFunnel($params);
        $connId = (int)($params['connId'] ?? 0);
        $this->db->execute("DELETE FROM funnel_connections WHERE id = ? AND funnel_id = ?", [$connId, $funnel->id]);
        Response::success(null, 'Verbindung geloescht.');
    }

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

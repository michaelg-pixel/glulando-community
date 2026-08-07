<?php
/**
 * glulando.de — Tool ↔ Community Zuordnung v1.0
 * Ein Admin kann mehrere Communitys (webapps) unter derselben tenant_id haben.
 * Tools haengen 1:1 an webapp_id. Dieser Controller erlaubt es, ein
 * bestehendes Tool einer anderen eigenen Community zuzuordnen:
 *   - mode=move : Tool wechselt die Community (space_id/linked_course_id werden
 *                 geleert, da Spaces und Kurse pro Community existieren)
 *   - mode=copy : Tool wird in die Zielcommunity dupliziert (Statistiken
 *                 zurueckgesetzt, neuer Slug, KI-Endpoint-ID im HTML gefixt)
 * Rein additiv — ToolGeneratorController bleibt unveraendert.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ToolWebappController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/tools/webapps
     * Alle aktiven Communitys des Tenants + Tool-Anzahl.
     */
    public function listWebapps(array $params = []): void
    {
        $user     = $this->authUser();
        $tenantId = $this->tenantId($user);
        if (!$tenantId) { Response::success(['communities' => [], 'active_webapp_id' => 0]); return; }

        $rows = $this->db->query(
            "SELECT w.id, w.name, w.emoji, w.subdomain, w.primary_color,
                    (SELECT COUNT(*) FROM generated_tools gt
                      WHERE gt.webapp_id = w.id AND gt.role = 'admin') AS tool_count
             FROM webapps w
             WHERE w.tenant_id = ? AND w.status = 'active'
             ORDER BY w.id ASC",
            [$tenantId]
        );

        Response::success([
            'communities'      => $rows ?: [],
            'active_webapp_id' => (int)($GLOBALS['webapp_id'] ?? 0),
        ]);
    }

    /**
     * PUT /api/v1/admin/tools/generated/{id}/link-webapp
     * Body: { "webapp_id": 138, "mode": "move"|"copy" }
     */
    public function assign(array $params = []): void
    {
        $user     = $this->authUser();
        $tenantId = $this->tenantId($user);
        $id       = (int)($params['id'] ?? 0);
        $input    = $this->jsonInput();
        $targetId = (int)($input['webapp_id'] ?? 0);
        $mode     = ($input['mode'] ?? 'move') === 'copy' ? 'copy' : 'move';

        if (!$id || !$targetId) { Response::error('Ungueltige Anfrage.', 422); return; }

        // Quelle: Tool muss einer Community des eigenen Tenants gehoeren.
        $tool = $this->db->queryOne(
            "SELECT gt.*, w.tenant_id AS src_tenant
             FROM generated_tools gt
             JOIN webapps w ON w.id = gt.webapp_id
             WHERE gt.id = ?",
            [$id]
        );
        if (!$tool || (int)$tool->src_tenant !== (int)$tenantId) {
            Response::error('Tool nicht gefunden.', 404); return;
        }

        // Ziel: muss ebenfalls dem eigenen Tenant gehoeren und aktiv sein.
        $target = $this->db->queryOne(
            "SELECT id, name FROM webapps WHERE id = ? AND tenant_id = ? AND status = 'active'",
            [$targetId, $tenantId]
        );
        if (!$target) { Response::error('Community nicht gefunden.', 404); return; }

        if ($mode === 'move') {
            if ((int)$tool->webapp_id === $targetId) {
                Response::success(['id' => $id, 'webapp_id' => $targetId], 'Tool ist bereits in dieser Community.');
                return;
            }
            // space_id + linked_course_id gehoeren zur Quell-Community -> leeren.
            $this->db->execute(
                "UPDATE generated_tools
                    SET webapp_id = ?, space_id = NULL, linked_course_id = NULL, updated_at = NOW()
                  WHERE id = ?",
                [$targetId, $id]
            );
            Response::success(
                ['id' => $id, 'webapp_id' => $targetId, 'mode' => 'move'],
                'Tool verschoben nach: ' . $target->name
            );
            return;
        }

        // copy
        $newId = $this->duplicate($tool, $targetId);
        if (!$newId) { Response::error('Kopie fehlgeschlagen.', 500); return; }

        Response::success(
            ['id' => $newId, 'source_id' => $id, 'webapp_id' => $targetId, 'mode' => 'copy'],
            'Kopie erstellt in: ' . $target->name
        );
    }

    /** Tool in Ziel-Community duplizieren. Gibt neue ID oder null. */
    private function duplicate(object $tool, int $targetId): ?int
    {
        $slug = $this->copySlug((string)($tool->tool_slug ?? 'tool'));

        try {
            $newId = $this->db->insert(
                "INSERT INTO generated_tools
                    (webapp_id, user_id, role, title, description, category, tool_type,
                     template_id, ki_model, prompt, html_content, tool_slug,
                     is_paid, price_eur, points_price, daily_ai_limit, digistore_product_id, status)
                 VALUES (?, NULL, 'admin', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')",
                [
                    $targetId,
                    (string)$tool->title,
                    $tool->description ?? null,
                    $tool->category ?? 'general',
                    $tool->tool_type ?? 'static',
                    $tool->template_id ?? null,
                    $tool->ki_model ?? null,
                    (string)$tool->prompt,
                    (string)($tool->html_content ?? ''),
                    $slug,
                    (int)($tool->is_paid ?? 0),
                    $tool->price_eur ?? null,
                    $tool->points_price ?? null,
                    $tool->daily_ai_limit ?? null,
                    $tool->digistore_product_id ?? null,
                ]
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (!$newId) return null;

        // KI-Tools rufen /api/v1/tool/{id}/ai auf — ID in der Kopie umbiegen.
        $html = (string)($tool->html_content ?? '');
        if ($html !== '') {
            $fixed = str_replace(
                '/api/v1/tool/' . (int)$tool->id . '/ai',
                '/api/v1/tool/' . (int)$newId . '/ai',
                $html
            );
            if ($fixed !== $html) {
                try {
                    $this->db->execute("UPDATE generated_tools SET html_content = ? WHERE id = ?", [$fixed, $newId]);
                } catch (\Throwable $e) { /* Kopie bleibt nutzbar */ }
            }
        }

        return (int)$newId;
    }

    /** Eindeutigen Slug fuer die Kopie bilden (max. 100 Zeichen Spaltenlimit). */
    private function copySlug(string $slug): string
    {
        $base = preg_replace('/-[a-z0-9]{4}$/i', '', $slug);
        $base = trim((string)$base, '-');
        if ($base === '') $base = 'tool';
        return mb_substr($base, 0, 80) . '-' . substr(uniqid(), -4);
    }

    private function authUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function tenantId(object $user): int
    {
        $row = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ?", [$user->sub ?? 0]);
        return $row ? (int)$row->tenant_id : 0;
    }

    private function jsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

<?php
/**
 * glulando.de — SuperAdmin Credit Cost Controller v1.1
 * v1.1: bulkUpdate setzt min_credits = credits_required (Admin kann nie billiger)
 * GET  /superadmin/credit-costs       → Alle Feature-Kosten
 * PATCH /superadmin/credit-costs      → Bulk-Update Credits + active
 * POST /superadmin/credit-costs       → Neues Feature anlegen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminCreditCostController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /superadmin/credit-costs
     */
    public function index(array $params = []): void
    {
        $rows = $this->db->query(
            "SELECT feature_key, category, credits_required, api_cost_eur,
                    min_credits, description, api_providers, active
             FROM credit_costs ORDER BY category, feature_key"
        );

        $costs = array_map(function ($r) {
            return [
                'feature_key'      => $r->feature_key,
                'category'         => $r->category ?? 'other',
                'credits_required' => (int) $r->credits_required,
                'api_cost_eur'     => (float) $r->api_cost_eur,
                'min_credits'      => (int) ($r->min_credits ?? 1),
                'description'      => $r->description ?? '',
                'api_providers'    => $r->api_providers ?? '',
                'active'           => (bool) $r->active,
            ];
        }, $rows);

        Response::success(['costs' => $costs]);
    }

    /**
     * PATCH /superadmin/credit-costs — Bulk-Update
     * Setzt credits_required UND min_credits synchron.
     * Admin kann nie unter SuperAdmin-Default gehen.
     */
    public function bulkUpdate(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $items = $data['costs'] ?? [];

        if (empty($items)) {
            Response::error('Keine Features zum Speichern.', 422);
            return;
        }

        $updated = 0;
        foreach ($items as $item) {
            $key = $item['feature_key'] ?? '';
            if (empty($key)) continue;

            $credits = max(0, (int) ($item['credits_required'] ?? 0));
            $active  = !empty($item['active']) ? 1 : 0;

            // min_credits = credits_required → Admin kann nie billiger machen
            $this->db->execute(
                "UPDATE credit_costs
                 SET credits_required = ?, min_credits = ?, active = ?, updated_at = NOW()
                 WHERE feature_key = ?",
                [$credits, $credits, $active, $key]
            );

            // Falls Admins ein Override haben das jetzt unter dem neuen Minimum liegt → korrigieren
            $this->db->execute(
                "UPDATE webapp_credit_costs
                 SET credits_override = ?, min_credits = ?, margin_pct = ROUND((? * 0.09 - api_cost_eur) / (? * 0.09) * 100, 1)
                 WHERE feature_key = ? AND credits_override < ?",
                [$credits, $credits, $credits, $credits, $key, $credits]
            );

            $updated++;
        }

        Response::success(['message' => "{$updated} Features aktualisiert.", 'updated' => $updated]);
    }

    /**
     * POST /superadmin/credit-costs — Neues Feature
     */
    public function create(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $key      = trim($data['feature_key'] ?? '');
        $category = trim($data['category'] ?? 'other');
        $credits  = max(1, (int) ($data['credits_required'] ?? 1));
        $apiCost  = max(0, (float) ($data['api_cost_eur'] ?? 0));
        $desc     = trim($data['description'] ?? '');
        $providers = trim($data['api_providers'] ?? '');
        $active   = !empty($data['active']) ? 1 : 0;

        if (empty($key)) {
            Response::error('Feature-Key erforderlich.', 422);
            return;
        }

        $existing = $this->db->query(
            "SELECT feature_key FROM credit_costs WHERE feature_key = ?", [$key]
        );
        if (!empty($existing)) {
            Response::error('Feature-Key existiert bereits.', 409);
            return;
        }

        // min_credits = credits_required
        $this->db->execute(
            "INSERT INTO credit_costs (feature_key, category, credits_required, api_cost_eur, min_credits, description, api_providers, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [$key, $category, $credits, $apiCost, $credits, $desc, $providers, $active]
        );

        Response::success(['message' => "Feature '{$key}' angelegt.", 'feature_key' => $key], 201);
    }
}

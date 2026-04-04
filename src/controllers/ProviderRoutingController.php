<?php
/**
 * glulando.de — Provider Routing Controller v1.1
 * v1.1: FIX ON DUPLICATE KEY UPDATE aktualisiert jetzt alle Felder
 * GET  /superadmin/provider-routing          → Alle Routen + Provider + Kosten
 * PATCH /superadmin/provider-routing         → Routing-Regel aktualisieren
 * POST /superadmin/provider-routing          → Neue Routing-Regel
 * DELETE /superadmin/provider-routing/{id}   → Regel löschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ProviderRoutingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /superadmin/provider-routing */
    public function index(array $params = []): void
    {
        $routes = $this->db->query(
            "SELECT id, function_key, region, priority, provider_slug, model,
                    cost_per_1k_input, cost_per_1k_output, max_tokens, active, notes
             FROM provider_routing ORDER BY function_key, region, priority"
        );

        $providers = $this->db->query(
            "SELECT id, slug, name, category, logo_emoji, base_url, active
             FROM api_providers WHERE category = 'text' AND active = 1
             ORDER BY sort_order"
        );

        $costs = $this->db->query(
            "SELECT provider, action_key, description, cost_eur, cost_unit, notes
             FROM api_provider_costs WHERE provider IN (
                SELECT slug FROM api_providers WHERE category = 'text'
             ) ORDER BY cost_eur ASC"
        );

        $mapped = array_map(fn($r) => [
            'id'            => (int) $r->id,
            'function_key'  => $r->function_key,
            'region'        => $r->region,
            'priority'      => (int) $r->priority,
            'provider_slug' => $r->provider_slug,
            'model'         => $r->model,
            'cost_input'    => (float) $r->cost_per_1k_input,
            'cost_output'   => (float) $r->cost_per_1k_output,
            'max_tokens'    => (int) $r->max_tokens,
            'active'        => (bool) $r->active,
            'notes'         => $r->notes,
        ], $routes);

        Response::success([
            'routes'    => $mapped,
            'providers' => $providers,
            'costs'     => $costs,
        ]);
    }

    /** PATCH /superadmin/provider-routing */
    public function update(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int) ($data['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $fields = [];
        $vals   = [];
        $allowed = [
            'provider_slug'     => 's',
            'model'             => 's',
            'cost_per_1k_input' => 'f',
            'cost_per_1k_output'=> 'f',
            'max_tokens'        => 'i',
            'active'            => 'i',
            'priority'          => 'i',
            'region'            => 's',
            'notes'             => 's',
        ];

        foreach ($allowed as $col => $type) {
            if (!array_key_exists($col, $data)) continue;
            $fields[] = "{$col} = ?";
            $vals[]   = match($type) {
                'i' => (int) $data[$col],
                'f' => (float) $data[$col],
                default => trim((string) $data[$col]),
            };
        }

        if (empty($fields)) { Response::error('Keine Felder.', 422); return; }
        $vals[] = $id;

        $this->db->execute(
            "UPDATE provider_routing SET " . implode(', ', $fields) . " WHERE id = ?",
            $vals
        );

        Response::success(['message' => 'Routing aktualisiert.']);
    }

    /** POST /superadmin/provider-routing */
    public function create(array $params = []): void
    {
        $d = json_decode(file_get_contents('php://input'), true);
        $fk   = trim($d['function_key'] ?? '');
        $prov = trim($d['provider_slug'] ?? '');
        $mod  = trim($d['model'] ?? '');

        if (!$fk || !$prov || !$mod) {
            Response::error('function_key, provider_slug und model erforderlich.', 422);
            return;
        }

        $region   = $d['region'] ?? 'global';
        $priority = (int) ($d['priority'] ?? 1);
        $costIn   = (float) ($d['cost_per_1k_input'] ?? 0);
        $costOut  = (float) ($d['cost_per_1k_output'] ?? 0);
        $maxTok   = (int) ($d['max_tokens'] ?? 4096);
        $notes    = trim($d['notes'] ?? '');

        $this->db->execute(
            "INSERT INTO provider_routing
             (function_key, region, priority, provider_slug, model,
              cost_per_1k_input, cost_per_1k_output, max_tokens, active, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
             ON DUPLICATE KEY UPDATE
              provider_slug     = VALUES(provider_slug),
              model             = VALUES(model),
              cost_per_1k_input = VALUES(cost_per_1k_input),
              cost_per_1k_output= VALUES(cost_per_1k_output),
              max_tokens        = VALUES(max_tokens),
              notes             = VALUES(notes)",
            [$fk, $region, $priority, $prov, $mod, $costIn, $costOut, $maxTok, $notes]
        );

        Response::success(['message' => 'Routing-Regel erstellt.'], 201);
    }

    /** DELETE /superadmin/provider-routing/{id} */
    public function delete(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $this->db->execute("DELETE FROM provider_routing WHERE id = ?", [$id]);
        Response::success(['message' => 'Routing-Regel gelöscht.']);
    }
}

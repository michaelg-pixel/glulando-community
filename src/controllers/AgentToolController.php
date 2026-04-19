<?php
/**
 * glulando.de — Agent Tool Controller v2.3
 * v2.3: loadAgentAddons laedt direkt aus platform_features (inkl. Future-Features
 *       fuer Launch-Preview). Ignoriert den Future-Filter von getAdminFeatureView.
 * v2.2: overview() trennt platform_tools / user_tools, liefert addons (sales_agent)
 * v2.1: FIX — $GLOBALS['webapp_id'] statt $user->webapp_id
 * v2.0: KI-Analyse, Tool-CRUD, Prompt-Preview + Overview.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ApiAnalyzerService;
use Glulando\Services\AgentSystemPromptBuilder;

class AgentToolController
{
    /** Welche platform_features werden im Agent-Tools Tab als Add-On angezeigt */
    private const AGENT_ADDON_KEYS = ['sales_agent'];

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /admin/integrations/{id}/analyze */
    public function analyze(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $integrationId = (int)($params['id'] ?? 0);
        if (!$integrationId) { Response::error('Integration-ID fehlt.', 400); return; }

        $integration = $this->db->queryOne(
            "SELECT id FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?",
            [$integrationId, $webappId]
        );
        if (!$integration) { Response::error('Integration nicht gefunden.', 404); return; }

        $analyzer = new ApiAnalyzerService();
        $result = $analyzer->analyzeProvider($webappId, $integrationId);
        if (!$result['success']) {
            Response::error($result['error'] ?? 'Analyse fehlgeschlagen.', 500);
            return;
        }
        Response::success($result);
    }

    /** GET /admin/integrations/{id}/tools */
    public function tools(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $integrationId = (int)($params['id'] ?? 0);
        $tools = $this->db->query(
            "SELECT id, tool_name, tool_description, trigger_condition,
                    credits_per_use, agent_types, active, created_at, updated_at
             FROM agent_tools
             WHERE webapp_id = ? AND integration_id = ?
             ORDER BY tool_name",
            [$webappId, $integrationId]
        );
        Response::success(['tools' => $tools]);
    }

    /**
     * GET /admin/tools/overview
     * Liefert drei getrennte Listen fuer saubere UI-Gruppierung:
     *  - platform_tools : readonly, werden zentral von Glulando bereitgestellt
     *  - user_tools     : vom Admin selbst via API-Key angelegt (editierbar)
     *  - addons         : zukaufbare Agent-Erweiterungen (z.B. KI-Verkaufsagent)
     * Rueckwaertskompatibel: `tools` enthaelt alle (platform + user) wie bisher.
     */
    public function overview(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $rows = $this->db->query(
            "SELECT at.id, at.tool_name, at.tool_description, at.trigger_condition,
                    at.credits_per_use, at.agent_types, at.active, at.provider_name,
                    COALESCE(ap.name, wi.custom_name, at.provider_name) as display_name,
                    COALESCE(ap.logo_emoji, '🔌') as logo
             FROM agent_tools at
             LEFT JOIN webapp_api_integrations wi ON wi.id = at.integration_id
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE at.webapp_id = ?
             ORDER BY at.active DESC, at.provider_name, at.tool_name",
            [$webappId]
        );

        $tools = $platformTools = $userTools = [];
        $agentStats = [];
        $total = count($rows);
        $active = 0;

        foreach ($rows as $r) {
            $types = array_filter(explode(',', $r->agent_types ?: ''));
            if ($r->active) {
                $active++;
                foreach ($types as $t) {
                    $agentStats[$t] = ($agentStats[$t] ?? 0) + 1;
                }
            }
            $isPlatform = ($r->provider_name === 'glulando_platform');
            $item = [
                'id'              => (int)$r->id,
                'tool_name'       => $r->tool_name,
                'description'     => $r->tool_description,
                'trigger'         => $r->trigger_condition,
                'credits_per_use' => (int)$r->credits_per_use,
                'agent_types'     => $types,
                'active'          => (bool)$r->active,
                'provider'        => $r->display_name,
                'logo'            => $r->logo,
                'is_platform'     => $isPlatform,
            ];
            $tools[] = $item;
            if ($isPlatform) $platformTools[] = $item;
            else             $userTools[] = $item;
        }

        $addons = $this->loadAgentAddons($webappId);

        Response::success([
            'tools'          => $tools,          // legacy — alles zusammen
            'platform_tools' => $platformTools,  // readonly, glulando-core
            'user_tools'     => $userTools,      // editierbar (eigene API-Keys)
            'addons'         => $addons,         // zukaufbar via Digistore
            'total'          => $total,
            'active'         => $active,
            'agent_stats'    => $agentStats,
        ]);
    }

    /**
     * Agent-Add-Ons aus platform_features laden — inkl. Future-Features.
     * Anders als FeatureService::getAdminFeatureView blenden wir zukuenftige
     * Features NICHT aus — der Admin soll sie als Launch-Preview sehen
     * und weiss wann sie verfuegbar werden.
     *
     * Status-Logik fuer das Frontend:
     *  - enabled=1       -> "Freigeschaltet"
     *  - is_future=1     -> "Verfuegbar ab <available_from>" (noch kein Checkout)
     *  - sonst           -> "Freischalten <Preis>" (Digistore-Checkout aktiv)
     */
    private function loadAgentAddons(int $webappId): array
    {
        if (empty(self::AGENT_ADDON_KEYS)) return [];

        $placeholders = implode(',', array_fill(0, count(self::AGENT_ADDON_KEYS), '?'));
        $params = array_merge([$webappId], self::AGENT_ADDON_KEYS);

        $rows = $this->db->query(
            "SELECT pf.feature_key, pf.label, pf.icon,
                    pf.price_eur, pf.digistore_product_id,
                    pf.available_from, pf.launch_cohort,
                    COALESCE(ff.enabled, 0) AS enabled
             FROM platform_features pf
             LEFT JOIN feature_flags ff
                    ON ff.webapp_id = ? AND ff.feature = pf.feature_key
             WHERE pf.feature_key IN ({$placeholders})
             ORDER BY pf.sort_order ASC",
            $params
        );

        $today = date('Y-m-d');
        $out = [];

        foreach ($rows as $r) {
            $availFrom = $r->available_from ? substr((string)$r->available_from, 0, 10) : null;
            $isFuture  = $availFrom && $availFrom > $today;
            $enabled   = (int)$r->enabled === 1;

            // Checkout-URL nur wenn nicht-future, nicht-enabled und Produkt hinterlegt
            $checkoutUrl = null;
            if (!$enabled && !$isFuture && $r->digistore_product_id) {
                $checkoutUrl = "https://www.digistore24.com/product/{$r->digistore_product_id}";
            }

            $out[] = [
                'feature_key'    => $r->feature_key,
                'label'          => $r->label,
                'icon'           => $r->icon ?: '🛒',
                'enabled'        => $enabled,
                'is_future'      => $isFuture,
                'available_from' => $availFrom,
                'launch_cohort'  => $r->launch_cohort,
                'price_eur'      => $r->price_eur,
                'checkout_url'   => $checkoutUrl,
                'description'    => $this->getAddonDescription($r->feature_key),
                'tools_preview'  => $this->getAddonToolsPreview($r->feature_key),
            ];
        }

        return $out;
    }

    private function getAddonDescription(string $key): string
    {
        return match ($key) {
            'sales_agent' => 'Dein KI-Verkaufsagent pitcht Kurse & Coachings automatisch im Community-Chat, '
                          . 'erkennt Kaufsignale, erstellt Checkout-Links und behandelt Einwaende wie ein erfahrener Closer.',
            default       => '',
        };
    }

    private function getAddonToolsPreview(string $key): array
    {
        return match ($key) {
            'sales_agent' => [
                ['name' => 'sales_present_offer',     'desc' => 'Produkt / Kurs / Coaching im Chat pitchen'],
                ['name' => 'sales_create_checkout',   'desc' => 'Stripe- oder Digistore-Checkout-Link generieren'],
                ['name' => 'sales_handle_objection',  'desc' => 'Einwaende behandeln (Preis, Zeit, Zweifel)'],
                ['name' => 'sales_schedule_call',     'desc' => 'Discovery-Call buchen via SmartBooking'],
                ['name' => 'sales_followup_sequence', 'desc' => 'Follow-up-Mails bei Nichtkauf triggern'],
                ['name' => 'sales_trigger_upsell',    'desc' => 'Nach dem Kauf: Upsell anbieten'],
                ['name' => 'sales_track_funnel',      'desc' => 'Conversion-Tracking in SmartCRM'],
            ],
            default => [],
        };
    }

    /** PATCH /admin/tools/{id} */
    public function updateTool(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $toolId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?? [];

        $tool = $this->db->queryOne(
            "SELECT id, provider_name FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        if ($tool->provider_name === 'glulando_platform') {
            Response::error('Plattform-Tools koennen nicht geaendert werden.', 403);
            return;
        }

        $updates = []; $values = [];
        if (isset($input['active'])) {
            $updates[] = 'active = ?'; $values[] = $input['active'] ? 1 : 0;
        }
        if (isset($input['credits_per_use']) && (int)$input['credits_per_use'] >= 0) {
            $updates[] = 'credits_per_use = ?'; $values[] = (int)$input['credits_per_use'];
        }
        if (isset($input['agent_types']) && is_string($input['agent_types'])) {
            $updates[] = 'agent_types = ?'; $values[] = $input['agent_types'];
        }
        if (empty($updates)) { Response::error('Keine Änderungen.', 400); return; }

        $values[] = $toolId;
        $this->db->execute(
            "UPDATE agent_tools SET " . implode(', ', $updates) . ", updated_at = NOW() WHERE id = ?",
            $values
        );
        Response::success(['message' => 'Tool aktualisiert.']);
    }

    /** DELETE /admin/tools/{id} */
    public function deleteTool(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $toolId = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT provider_name FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }
        if ($tool->provider_name === 'glulando_platform') {
            Response::error('Plattform-Tools koennen nicht geloescht werden.', 403);
            return;
        }

        $deleted = $this->db->execute(
            "DELETE FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );
        Response::success(['message' => 'Tool gelöscht.', 'deleted' => $deleted > 0]);
    }

    /** GET /admin/agent-prompt-preview/{agentType} */
    public function promptPreview(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $agentType = $params['agentType'] ?? 'coach';

        $allowed = ['coach', 'content', 'sales', 'support', 'navigator'];
        if (!in_array($agentType, $allowed)) {
            Response::error('Unbekannter Agent-Typ.', 400);
            return;
        }

        $builder = new AgentSystemPromptBuilder();
        $prompt = $builder->build($webappId, $agentType);
        $toolDefs = $builder->getToolDefinitions($webappId, $agentType);

        Response::success([
            'agent_type'       => $agentType,
            'system_prompt'    => $prompt,
            'prompt_length'    => mb_strlen($prompt),
            'tool_definitions' => $toolDefs,
            'tools_count'      => count($toolDefs),
        ]);
    }
}

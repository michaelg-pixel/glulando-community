<?php
/**
 * glulando.de — Agent Tool Controller
 * Endpoints für KI-Analyse, Tool-Management und Prompt-Preview.
 */

namespace Glulando\Controllers;

use Glulando\Core\{Database, Response};
use Glulando\Services\{ApiAnalyzerService, AgentSystemPromptBuilder};

class AgentToolController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /admin/integrations/{id}/analyze
     * KI analysiert Provider und generiert Tool-Definitionen.
     */
    public function analyze(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $integrationId = (int)$params['id'];

        // Prüfen ob Integration zu dieser WebApp gehört
        $integration = $this->db->queryOne(
            "SELECT id FROM webapp_api_integrations WHERE id = ? AND webapp_id = ?",
            [$integrationId, $webappId]
        );

        if (!$integration) {
            Response::error('Integration nicht gefunden.', 404);
            return;
        }

        $analyzer = new ApiAnalyzerService();
        $result = $analyzer->analyzeProvider($webappId, $integrationId);

        if (!$result['success']) {
            Response::error($result['error'] ?? 'Analyse fehlgeschlagen.', 500);
            return;
        }

        Response::success($result, 'KI-Analyse abgeschlossen.');
    }

    /**
     * GET /admin/integrations/{id}/tools
     * Generierte Tools für eine Integration anzeigen.
     */
    public function tools(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $integrationId = (int)$params['id'];

        $tools = $this->db->query(
            "SELECT at.*, ap.name as provider_name_display
             FROM agent_tools at
             LEFT JOIN webapp_api_integrations wi ON wi.id = at.integration_id
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE at.integration_id = ? AND at.webapp_id = ?
             ORDER BY at.tool_name",
            [$integrationId, $webappId]
        );

        $formatted = array_map(function($t) {
            return [
                'id'                => $t->id,
                'tool_name'         => $t->tool_name,
                'description'       => $t->tool_description,
                'trigger_condition' => $t->trigger_condition,
                'agent_types'       => explode(',', $t->agent_types ?? ''),
                'credits_per_use'   => $t->credits_per_use,
                'active'            => (bool)$t->active,
                'prompt_extension'  => $t->prompt_extension,
                'definition'        => json_decode($t->tool_definition, true),
                'updated_at'        => $t->updated_at,
            ];
        }, $tools);

        Response::success(['tools' => $formatted, 'count' => count($formatted)]);
    }

    /**
     * PATCH /admin/tools/{id}
     * Tool aktivieren/deaktivieren, Credits anpassen.
     */
    public function updateTool(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $toolId = (int)$params['id'];
        $input = json_decode(file_get_contents('php://input'), true) ?? [];

        // Tool muss zu dieser WebApp gehören
        $tool = $this->db->queryOne(
            "SELECT id FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );

        if (!$tool) {
            Response::error('Tool nicht gefunden.', 404);
            return;
        }

        $updates = [];
        $values = [];

        if (isset($input['active'])) {
            $updates[] = 'active = ?';
            $values[] = $input['active'] ? 1 : 0;
        }

        if (isset($input['credits_per_use']) && is_numeric($input['credits_per_use'])) {
            $credits = max(0, (int)$input['credits_per_use']);
            $updates[] = 'credits_per_use = ?';
            $values[] = $credits;
        }

        if (isset($input['agent_types']) && is_array($input['agent_types'])) {
            $valid = array_intersect($input['agent_types'], ['coach','content','sales','support','navigator']);
            $updates[] = 'agent_types = ?';
            $values[] = implode(',', $valid);
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen.', 400);
            return;
        }

        $values[] = $toolId;
        $this->db->execute(
            "UPDATE agent_tools SET " . implode(', ', $updates) . ", updated_at = NOW() WHERE id = ?",
            $values
        );

        Response::success(null, 'Tool aktualisiert.');
    }

    /**
     * DELETE /admin/tools/{id}
     * Tool löschen.
     */
    public function deleteTool(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $toolId = (int)$params['id'];

        $deleted = $this->db->execute(
            "DELETE FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );

        Response::success(null, 'Tool gelöscht.');
    }

    /**
     * GET /admin/agent-prompt-preview/:agentType
     * Zeigt den aktuellen System-Prompt für einen Agent-Typ.
     */
    public function promptPreview(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $agentType = $params['agentType'] ?? 'coach';

        $valid = ['coach','content','sales','support','navigator'];
        if (!in_array($agentType, $valid)) {
            Response::error('Ungültiger Agent-Typ.', 400);
            return;
        }

        $builder = new AgentSystemPromptBuilder();
        $prompt = $builder->build($webappId, $agentType);
        $toolDefs = $builder->getToolDefinitions($webappId, $agentType);

        // Statistiken
        $toolCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_tools
             WHERE webapp_id = ? AND active = 1 AND FIND_IN_SET(?, agent_types) > 0",
            [$webappId, $agentType]
        );

        Response::success([
            'agent_type'       => $agentType,
            'system_prompt'    => $prompt,
            'prompt_length'    => mb_strlen($prompt),
            'tool_definitions' => $toolDefs,
            'tools_count'      => (int)($toolCount->cnt ?? 0),
        ]);
    }

    /**
     * GET /admin/tools/overview
     * Übersicht aller Tools für diese WebApp.
     */
    public function overview(): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;

        $tools = $this->db->query(
            "SELECT at.*, wi.provider_id, ap.name as catalog_name, ap.logo_emoji
             FROM agent_tools at
             LEFT JOIN webapp_api_integrations wi ON wi.id = at.integration_id
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE at.webapp_id = ?
             ORDER BY at.active DESC, at.provider_name, at.tool_name",
            [$webappId]
        );

        $formatted = array_map(function($t) {
            return [
                'id'              => $t->id,
                'provider'        => $t->provider_name,
                'logo'            => $t->logo_emoji ?? '🔌',
                'tool_name'       => $t->tool_name,
                'description'     => $t->tool_description,
                'trigger'         => $t->trigger_condition,
                'agent_types'     => explode(',', $t->agent_types ?? ''),
                'credits_per_use' => $t->credits_per_use,
                'active'          => (bool)$t->active,
                'updated_at'      => $t->updated_at,
            ];
        }, $tools);

        // Stats pro Agent
        $agentStats = [];
        foreach (['coach','content','sales','support','navigator'] as $at) {
            $cnt = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM agent_tools
                 WHERE webapp_id = ? AND active = 1 AND FIND_IN_SET(?, agent_types) > 0",
                [$webappId, $at]
            );
            $agentStats[$at] = (int)($cnt->c ?? 0);
        }

        Response::success([
            'tools'       => $formatted,
            'total'       => count($formatted),
            'active'      => count(array_filter($formatted, fn($t) => $t['active'])),
            'agent_stats' => $agentStats,
        ]);
    }
}

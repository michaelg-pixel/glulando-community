<?php
/**
 * glulando.de — Agent Tool Controller
 * Endpoints für KI-Analyse, Tool-Management und Prompt-Preview.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ApiAnalyzerService;
use Glulando\Services\AgentSystemPromptBuilder;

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
        $integrationId = (int)($params['id'] ?? 0);

        if (!$integrationId) {
            Response::error('Integration-ID fehlt.', 400);
            return;
        }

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

        Response::success($result);
    }

    /**
     * GET /admin/integrations/{id}/tools
     * Alle generierten Tools für eine Integration.
     */
    public function tools(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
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
     * GET /admin/agent-tools
     * Alle aktiven Tools für diese WebApp.
     */
    public function allTools(): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;

        $tools = $this->db->query(
            "SELECT at.*, wi.provider_id,
                    COALESCE(ap.name, wi.custom_name, at.provider_name) as display_name,
                    COALESCE(ap.logo_emoji, '🔌') as logo
             FROM agent_tools at
             LEFT JOIN webapp_api_integrations wi ON wi.id = at.integration_id
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE at.webapp_id = ?
             ORDER BY at.active DESC, at.provider_name, at.tool_name",
            [$webappId]
        );

        $stats = [
            'total'     => count($tools),
            'active'    => count(array_filter($tools, fn($t) => $t->active)),
            'providers' => count(array_unique(array_map(fn($t) => $t->provider_name, $tools))),
        ];

        Response::success(['tools' => $tools, 'stats' => $stats]);
    }

    /**
     * PATCH /admin/agent-tools/{id}
     */
    public function updateTool(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $toolId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?? [];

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
        if (isset($input['credits_per_use']) && (int)$input['credits_per_use'] >= 0) {
            $updates[] = 'credits_per_use = ?';
            $values[] = (int)$input['credits_per_use'];
        }
        if (isset($input['agent_types']) && is_string($input['agent_types'])) {
            $updates[] = 'agent_types = ?';
            $values[] = $input['agent_types'];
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

        Response::success(['message' => 'Tool aktualisiert.']);
    }

    /**
     * DELETE /admin/agent-tools/{id}
     */
    public function deleteTool(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
        $toolId = (int)($params['id'] ?? 0);

        $deleted = $this->db->execute(
            "DELETE FROM agent_tools WHERE id = ? AND webapp_id = ?",
            [$toolId, $webappId]
        );

        Response::success(['message' => 'Tool gelöscht.', 'deleted' => $deleted > 0]);
    }

    /**
     * GET /admin/agent-prompt-preview/{agentType}
     * System-Prompt Preview mit allen Tools.
     */
    public function promptPreview(array $params): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;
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

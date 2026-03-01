<?php
/**
 * glulando.de — Agent Tool Controller v2
 * KI-Analyse, Tool-CRUD, Prompt-Preview + Overview.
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
     * GET /admin/tools/overview
     * Alle Tools für diese WebApp — Frontend-Format.
     */
    public function overview(): void
    {
        $user = $GLOBALS['auth_user'];
        $webappId = $user->webapp_id;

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

        // Frontend-Format
        $tools = [];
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

            $tools[] = [
                'id'              => (int)$r->id,
                'tool_name'       => $r->tool_name,
                'description'     => $r->tool_description,
                'trigger'         => $r->trigger_condition,
                'credits_per_use' => (int)$r->credits_per_use,
                'agent_types'     => $types,
                'active'          => (bool)$r->active,
                'provider'        => $r->display_name,
                'logo'            => $r->logo,
            ];
        }

        Response::success([
            'tools'       => $tools,
            'total'       => $total,
            'active'      => $active,
            'agent_stats' => $agentStats,
        ]);
    }

    /**
     * PATCH /admin/tools/{id}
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
     * DELETE /admin/tools/{id}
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

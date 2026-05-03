<?php
/**
 * glulando.de — API Analyzer Service v2.0
 * v2.0 (20260503): Komplett umgestellt auf AiService → automatisch Claude-priorisiert.
 *                  Gemini nicht mehr hardcoded. DSGVO-konform.
 *                  Bei Fehler liefert {success:false,error:...} statt Exception.
 * v1.3: Auto-Retry bei Gemini-Overload (deprecated)
 * v1.2: gemini-2.0-flash deprecated -> gemini-2.5-flash
 * v1.1: Tenant-Sharing via IntegrationKeyHelper, bessere Errors
 * v1.0: Initial.
 *
 * KI analysiert API-Provider und generiert automatisch Tool-Definitionen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ApiAnalyzerService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function analyzeProvider(int $webappId, int $integrationId): array
    {
        $integration = $this->db->queryOne(
            "SELECT wi.*, ap.slug, ap.name as provider_name, ap.category, ap.description,
                    ap.docs_url, ap.base_url, ap.auth_type
             FROM webapp_api_integrations wi
             LEFT JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.id = ? AND wi.webapp_id = ?",
            [$integrationId, $webappId]
        );

        if (!$integration) {
            return ['success' => false, 'error' => 'Integration nicht gefunden.'];
        }

        $catalogFunctions = [];
        if ($integration->provider_id) {
            $catalogFunctions = $this->db->query(
                "SELECT * FROM api_provider_functions WHERE provider_id = ? AND active = 1",
                [$integration->provider_id]
            );
        }

        $agentTypes = [];
        if ($integration->provider_id) {
            $mappings = $this->db->query(
                "SELECT agent_type FROM provider_agent_mapping WHERE provider_id = ?",
                [$integration->provider_id]
            );
            $agentTypes = array_map(fn($m) => $m->agent_type, $mappings);
        }
        if (empty($agentTypes)) {
            $agentTypes = ['coach', 'content', 'navigator'];
        }

        $providerName = $integration->provider_name ?? $integration->custom_name ?? 'Unbekannt';
        $category = $integration->category ?? $integration->custom_category ?? 'other';
        $description = $integration->description ?? '';
        $docsUrl = $integration->docs_url ?? '';
        $baseUrl = $integration->base_url ?? $integration->api_endpoint ?? '';

        $catalogInfo = '';
        if (!empty($catalogFunctions)) {
            $catalogInfo = "\n\nBekannte Funktionen aus dem Katalog:\n";
            foreach ($catalogFunctions as $f) {
                $catalogInfo .= "- {$f->name} ({$f->function_key}): {$f->description}\n";
            }
        }

        $prompt = $this->buildAnalysisPrompt($providerName, $category, $description, $baseUrl, $docsUrl, $catalogInfo);

        // v2.0: Generischer LLM-Call via AiService → automatisch Claude-priorisiert
        $result = $this->callLlm($prompt, $webappId);

        if (isset($result['__error'])) {
            return ['success' => false, 'error' => $result['__error']];
        }
        if (!$result || !isset($result['tools']) || !is_array($result['tools'])) {
            return [
                'success' => false,
                'error'   => 'KI-Antwort hatte unerwartetes Format. Bitte erneut versuchen.',
                'raw'     => $result,
            ];
        }

        $savedTools = [];
        foreach ($result['tools'] as $tool) {
            $toolName = $tool['tool_name'] ?? 'unknown_tool';

            $exists = $this->db->queryOne(
                "SELECT id FROM agent_tools WHERE webapp_id = ? AND integration_id = ? AND tool_name = ?",
                [$webappId, $integrationId, $toolName]
            );

            if ($exists) {
                $this->db->execute(
                    "UPDATE agent_tools SET tool_description = ?, trigger_condition = ?,
                     tool_definition = ?, prompt_extension = ?, agent_types = ?,
                     credits_per_use = ?, active = 1, updated_at = NOW()
                     WHERE id = ?",
                    [
                        $tool['description'] ?? '',
                        $tool['trigger_condition'] ?? '',
                        json_encode($tool['definition'] ?? []),
                        $tool['prompt_extension'] ?? '',
                        implode(',', $agentTypes),
                        $tool['credits'] ?? 1,
                        $exists->id,
                    ]
                );
                $savedTools[] = ['id' => $exists->id, 'name' => $toolName, 'action' => 'updated'];
            } else {
                $this->db->insert(
                    "INSERT INTO agent_tools (webapp_id, integration_id, provider_name, tool_name,
                     tool_description, trigger_condition, tool_definition, prompt_extension,
                     agent_types, credits_per_use)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $webappId, $integrationId, $providerName, $toolName,
                        $tool['description'] ?? '',
                        $tool['trigger_condition'] ?? '',
                        json_encode($tool['definition'] ?? []),
                        $tool['prompt_extension'] ?? '',
                        implode(',', $agentTypes),
                        $tool['credits'] ?? 1,
                    ]
                );
                $savedTools[] = ['id' => $this->db->lastInsertId(), 'name' => $toolName, 'action' => 'created'];
            }
        }

        return [
            'success'        => true,
            'provider'       => $providerName,
            'tools_count'    => count($savedTools),
            'tools'          => $savedTools,
            'agent_types'    => $agentTypes,
            'prompt_preview' => $result['system_prompt_addition'] ?? '',
        ];
    }

    private function buildAnalysisPrompt(string $name, string $cat, string $desc, string $baseUrl, string $docsUrl, string $catalogInfo): string
    {
        return <<<PROMPT
Du bist ein API-Integrations-Experte. Analysiere diesen API-Provider und erstelle Tool-Definitionen fuer KI-Agents.

## Provider-Informationen
Name: {$name}
Kategorie: {$cat}
Beschreibung: {$desc}
Base URL: {$baseUrl}
Docs URL: {$docsUrl}
{$catalogInfo}

## Aufgabe
Erstelle fuer jede sinnvolle Funktion dieses Providers:
1. Eine Tool-Definition im Anthropic Tool-Calling Schema
2. Eine Trigger-Bedingung (wann soll der Agent dieses Tool nutzen)
3. Eine System-Prompt Erweiterung
4. Eine Credit-Empfehlung

## Output-Format (NUR JSON, kein Markdown, keine Erklaerung):
{
  "tools": [
    {
      "tool_name": "provider_action_name",
      "description": "Kurze Beschreibung was das Tool macht",
      "trigger_condition": "Nutze dieses Tool wenn der User nach X fragt oder Y benoetigt",
      "credits": 5,
      "prompt_extension": "Du kannst mit {$name} jetzt X erstellen. Biete dies proaktiv an.",
      "definition": {
        "name": "provider_action_name",
        "description": "Beschreibung fuer den Agent",
        "input_schema": {
          "type": "object",
          "properties": {
            "param1": {"type": "string", "description": "Beschreibung"},
            "param2": {"type": "string", "description": "Beschreibung"}
          },
          "required": ["param1"]
        }
      }
    }
  ],
  "system_prompt_addition": "Kompletter Absatz fuer den System-Prompt mit allen neuen Faehigkeiten."
}

Wichtig:
- Maximal 5 Tools pro Provider
- Tool-Namen in snake_case, mit Provider-Prefix
- Trigger-Bedingungen auf Deutsch
- Sei realistisch - nur Funktionen die eine Standard-API wirklich bietet
- Antworte NUR mit gueltigem JSON, kein Markdown, keine Code-Blocks.
PROMPT;
    }

    /**
     * v2.0: Generischer LLM-Call via AiService.
     * Nutzt automatisch den DSGVO-priorisierten Provider-Stack:
     * Claude Haiku 4.5 (Default) -> OpenAI GPT-4o-mini -> Gemini (nur falls Tenant-Key).
     */
    private function callLlm(string $prompt, int $webappId): array
    {
        try {
            $ai = new AiService();

            // Default-Model holen: ist standardmaessig claude-haiku-4-5 (siehe AiService v2.7)
            $model = $ai->resolveModel($webappId, 'content');

            $result = $ai->chat(
                'Du bist ein API-Integrations-Experte. Antworte ausschliesslich mit gueltigem JSON.',
                [['role' => 'user', 'content' => $prompt]],
                $model,
                $webappId,
                0.3,   // niedrige Temperature fuer strukturierte JSON-Antworten
                4000   // max_tokens
            );

            $text = trim($result['content'] ?? '');
            if (empty($text)) {
                return ['__error' => 'KI lieferte leere Antwort. Bitte erneut versuchen.'];
            }

            // Markdown-Code-Blocks entfernen falls vorhanden
            $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
            $text = preg_replace('/\s*```$/', '', $text);
            $text = trim($text);

            $parsed = json_decode($text, true);
            if (!$parsed) {
                error_log('[ApiAnalyzer] JSON parse error: ' . substr($text, 0, 500));
                return ['__error' => 'KI-Antwort war kein gueltiges JSON. Bitte erneut versuchen.'];
            }

            return $parsed;

        } catch (\Throwable $e) {
            error_log('[ApiAnalyzer] LLM call failed: ' . $e->getMessage());
            $msg = $e->getMessage();
            // User-freundliche Fehlermeldung
            if (stripos($msg, 'Kein KI-API-Key') !== false) {
                return ['__error' => 'Kein KI-Key konfiguriert. Bitte Anthropic, OpenAI oder Gemini einrichten.'];
            }
            return ['__error' => 'KI-Analyse fehlgeschlagen: ' . substr($msg, 0, 200)];
        }
    }
}

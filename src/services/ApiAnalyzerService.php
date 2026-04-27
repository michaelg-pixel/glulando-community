<?php
/**
 * glulando.de — API Analyzer Service v1.1
 * v1.1 (FIX 27.04.2026):
 *   - getGeminiKey() nutzt jetzt IntegrationKeyHelper -> respektiert Tenant-Sharing
 *   - Bessere Error-Messages (HTTP-Status, Body-Snippet) statt generisches "Analyse fehlgeschlagen"
 *   - Robusterer JSON-Parser fuer Edge Cases
 * v1.0: Initial.
 *
 * KI analysiert API-Provider und generiert automatisch Tool-Definitionen.
 * Nutzt Gemini Flash als kosteneffizienten Default.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\IntegrationKeyHelper;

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
                $catalogInfo .= "- {$f->name} ({$f->function_key}): {$f->description} — €{$f->cost_eur}/{$f->cost_unit} → {$f->credits_suggested} Credits\n";
            }
        }

        $prompt = $this->buildAnalysisPrompt($providerName, $category, $description, $baseUrl, $docsUrl, $catalogInfo);

        // FIX v1.1: gibt jetzt detaillierte Errors statt nur null zurueck
        $result = $this->callGemini($prompt, $webappId);

        if (isset($result['__error'])) {
            return ['success' => false, 'error' => $result['__error']];
        }
        if (!$result || !isset($result['tools']) || !is_array($result['tools'])) {
            return [
                'success' => false,
                'error' => 'KI-Antwort hatte unerwartetes Format. Bitte erneut versuchen.',
                'raw' => $result,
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
            'success'       => true,
            'provider'      => $providerName,
            'tools_count'   => count($savedTools),
            'tools'         => $savedTools,
            'agent_types'   => $agentTypes,
            'prompt_preview' => $result['system_prompt_addition'] ?? '',
        ];
    }

    private function buildAnalysisPrompt(string $name, string $cat, string $desc, string $baseUrl, string $docsUrl, string $catalogInfo): string
    {
        return <<<PROMPT
Du bist ein API-Integrations-Experte. Analysiere diesen API-Provider und erstelle Tool-Definitionen für KI-Agents.

## Provider-Informationen
Name: {$name}
Kategorie: {$cat}
Beschreibung: {$desc}
Base URL: {$baseUrl}
Docs URL: {$docsUrl}
{$catalogInfo}

## Aufgabe
Erstelle für jede sinnvolle Funktion dieses Providers:
1. Eine Tool-Definition im Anthropic Tool-Calling Schema
2. Eine Trigger-Bedingung (wann soll der Agent dieses Tool nutzen)
3. Eine System-Prompt Erweiterung
4. Eine Credit-Empfehlung

## Output-Format (NUR JSON, kein Markdown):
{
  "tools": [
    {
      "tool_name": "provider_action_name",
      "description": "Kurze Beschreibung was das Tool macht",
      "trigger_condition": "Nutze dieses Tool wenn der User nach X fragt oder Y benötigt",
      "credits": 5,
      "prompt_extension": "Du kannst mit {name} jetzt X erstellen. Biete dies proaktiv an.",
      "definition": {
        "name": "provider_action_name",
        "description": "Beschreibung für den Agent",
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
  "system_prompt_addition": "Kompletter Absatz für den System-Prompt mit allen neuen Fähigkeiten."
}

Wichtig:
- Maximal 5 Tools pro Provider
- Tool-Namen in snake_case, mit Provider-Prefix (z.B. heygen_create_avatar_video)
- Credit-Empfehlungen basierend auf den API-Kosten (1 Credit ≈ €0.09)
- Trigger-Bedingungen auf Deutsch
- Sei realistisch — nur Funktionen die eine Standard-API wirklich bietet
PROMPT;
    }

    /**
     * FIX v1.1: gibt bei Fehler ['__error' => '...'] zurueck statt null,
     * damit Caller eine sinnvolle Meldung an den User weitergeben kann.
     */
    private function callGemini(string $prompt, int $webappId): ?array
    {
        $apiKey = $this->getGeminiKey($webappId);
        if (!$apiKey) {
            return ['__error' => 'Kein Gemini API-Key verfuegbar. Bitte unter Integrationen einrichten oder Tenant-Sharing aktivieren.'];
        }

        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";

        $payload = [
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'temperature' => 0.3,
                'maxOutputTokens' => 4000,
                'responseMimeType' => 'application/json',
            ],
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);
        $response = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            error_log("Gemini cURL error: {$curlErr}");
            return ['__error' => "Netzwerk-Fehler: {$curlErr}"];
        }

        if ($code !== 200) {
            $errorMsg = $this->extractGeminiError($response);
            error_log("Gemini API error: HTTP {$code} — " . substr((string)$response, 0, 500));
            return ['__error' => "Gemini HTTP {$code}: {$errorMsg}"];
        }

        $data = json_decode($response, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

        if (empty($text)) {
            $finishReason = $data['candidates'][0]['finishReason'] ?? 'unknown';
            return ['__error' => "Gemini lieferte leere Antwort (finishReason: {$finishReason}). Vielleicht Quota erreicht?"];
        }

        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $parsed = json_decode($text, true);
        if (!$parsed) {
            error_log("Gemini JSON parse error: " . substr($text, 0, 500));
            return ['__error' => 'Gemini-Antwort war kein gueltiges JSON. Bitte erneut versuchen.'];
        }

        return $parsed;
    }

    /**
     * Extrahiert die Gemini-Fehler-Message aus der Response (statt rohen Body).
     */
    private function extractGeminiError(?string $response): string
    {
        if (!$response) return 'keine Antwort';
        $data = json_decode($response, true);
        return $data['error']['message']
            ?? $data['error']['status']
            ?? substr($response, 0, 200);
    }

    /**
     * FIX v1.1: nutzt jetzt IntegrationKeyHelper -> respektiert Tenant-Sharing.
     * Reihenfolge: WebApp own > Tenant shared > .env (alles im Helper).
     * Legacy webapp_api_configs Fallback bleibt fuer Abwaertskompatibilitaet.
     */
    private function getGeminiKey(int $webappId): ?string
    {
        $key = IntegrationKeyHelper::getKeySafe('gemini', $webappId);
        if ($key) return $key;

        // Legacy-Fallback (alte webapp_api_configs Tabelle)
        $legacy = $this->db->queryOne(
            "SELECT gemini_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );
        if ($legacy && !empty($legacy->gemini_api_key)) {
            return $legacy->gemini_api_key;
        }

        return null;
    }
}

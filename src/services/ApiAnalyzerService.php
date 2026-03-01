<?php
/**
 * glulando.de — API Analyzer Service
 * KI analysiert API-Provider und generiert automatisch:
 *   - Tool-Definitionen (Anthropic Schema)
 *   - System-Prompt Erweiterungen
 *   - Credit-Empfehlungen
 *   - Trigger-Bedingungen
 *
 * Nutzt Gemini Flash als kosteneffizienten Default.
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

    /**
     * Analysiert einen Provider und generiert Tool-Definitionen.
     * Kann mit oder ohne API-Docs URL arbeiten.
     */
    public function analyzeProvider(int $webappId, int $integrationId): array
    {
        // Integration + Provider laden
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

        // Vorhandene Funktionen aus dem Katalog laden
        $catalogFunctions = [];
        if ($integration->provider_id) {
            $catalogFunctions = $this->db->query(
                "SELECT * FROM api_provider_functions WHERE provider_id = ? AND active = 1",
                [$integration->provider_id]
            );
        }

        // Agent-Mapping laden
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

        // KI-Prompt bauen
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

        // Gemini Flash API Call
        $result = $this->callGemini($prompt, $webappId);

        if (!$result || !isset($result['tools'])) {
            return ['success' => false, 'error' => 'KI-Analyse fehlgeschlagen.', 'raw' => $result];
        }

        // Tools in DB speichern
        $savedTools = [];
        foreach ($result['tools'] as $tool) {
            $toolName = $tool['tool_name'] ?? 'unknown_tool';

            // Duplikat prüfen
            $exists = $this->db->queryOne(
                "SELECT id FROM agent_tools WHERE webapp_id = ? AND integration_id = ? AND tool_name = ?",
                [$webappId, $integrationId, $toolName]
            );

            if ($exists) {
                // Update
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
                // Insert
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

    /**
     * Baut den Analyse-Prompt für Gemini.
     */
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
     * Gemini Flash API Call.
     */
    private function callGemini(string $prompt, int $webappId): ?array
    {
        // API-Key: erst WebApp-Key, dann Platform-Key
        $apiKey = $this->getGeminiKey($webappId);
        if (!$apiKey) {
            return null;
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
        curl_close($ch);

        if ($code !== 200) {
            error_log("Gemini API error: HTTP {$code} — " . substr($response, 0, 500));
            return null;
        }

        $data = json_decode($response, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

        // JSON parsen
        $text = trim($text);
        // Markdown-Fences entfernen falls vorhanden
        $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = preg_replace('/\s*```$/', '', $text);

        $parsed = json_decode($text, true);
        if (!$parsed) {
            error_log("Gemini JSON parse error: " . substr($text, 0, 500));
            return null;
        }

        return $parsed;
    }

    /**
     * Gemini API-Key ermitteln (WebApp → Platform).
     */
    private function getGeminiKey(int $webappId): ?string
    {
        // Erst WebApp-Key (verschlüsselt in webapp_api_integrations)
        $integration = $this->db->queryOne(
            "SELECT wi.api_key_enc FROM webapp_api_integrations wi
             JOIN api_providers ap ON ap.id = wi.provider_id
             WHERE wi.webapp_id = ? AND ap.slug = 'gemini' AND wi.active = 1",
            [$webappId]
        );

        if ($integration && $integration->api_key_enc) {
            $enc = EncryptionService::getInstance();
            $key = $enc->decryptSafe($integration->api_key_enc);
            if ($key) return $key;
        }

        // Fallback: webapp_api_configs (legacy)
        $legacy = $this->db->queryOne(
            "SELECT gemini_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );
        if ($legacy && $legacy->gemini_api_key) {
            return $legacy->gemini_api_key;
        }

        // Fallback: .env
        return $_ENV['GEMINI_API_KEY'] ?? getenv('GEMINI_API_KEY') ?: null;
    }
}

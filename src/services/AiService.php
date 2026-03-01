<?php
/**
 * glulando.de — AI Service v3
 * FIX 01.03.2026:
 * - Per-WebApp API-Keys: webapp_api_configs → Fallback .env
 * - OpenAI Provider hinzugefügt (gpt-4o, gpt-4o-mini)
 * - Temperatur + MaxTokens aus webapp_ai_settings
 * - Provider-agnostisch: Admin wählt Provider, Service routet
 *
 * UPDATE 01.03.2026 #16:
 * - AES-256-GCM Entschlüsselung: API-Keys werden aus DB entschlüsselt
 * - EncryptionService Integration mit Klartext-Fallback
 *
 * Priorität API-Keys:
 *   1. webapp_api_configs (Admin hat eigenen Key eingetragen) → entschlüsseln
 *   2. .env (Plattform-Key als Fallback)
 *   3. Exception wenn beides fehlt
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiService
{
    private Database $db;
    private string $defaultModel;

    // Provider → Modell-Mapping
    private array $models = [
        // Gemini
        'gemini-2.0-flash' => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent'],
        'gemini-1.5-flash' => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent'],
        'gemini-1.5-pro'   => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-pro:generateContent'],
        // Claude
        'claude-sonnet-4'  => ['provider' => 'anthropic', 'url' => 'https://api.anthropic.com/v1/messages'],
        'claude-haiku'     => ['provider' => 'anthropic', 'url' => 'https://api.anthropic.com/v1/messages', 'model_id' => 'claude-haiku-4-5-20251001'],
        // OpenAI
        'gpt-4o'           => ['provider' => 'openai', 'url' => 'https://api.openai.com/v1/chat/completions', 'model_id' => 'gpt-4o'],
        'gpt-4o-mini'      => ['provider' => 'openai', 'url' => 'https://api.openai.com/v1/chat/completions', 'model_id' => 'gpt-4o-mini'],
    ];

    // Provider-Name → Modell-Key Mapping (für Admin-Settings)
    private array $providerDefaults = [
        'gemini'    => 'gemini-2.0-flash',
        'anthropic' => 'claude-sonnet-4',
        'claude'    => 'claude-sonnet-4',
        'openai'    => 'gpt-4o',
        'gpt'       => 'gpt-4o',
    ];

    // Provider → API-Key Feld in webapp_api_configs
    private array $providerKeyField = [
        'gemini'    => 'gemini_api_key',
        'anthropic' => 'claude_api_key',
        'openai'    => 'openai_api_key',
    ];

    // Provider → .env Variable
    private array $providerEnvKey = [
        'gemini'    => 'GEMINI_API_KEY',
        'anthropic' => 'CLAUDE_API_KEY',
        'openai'    => 'OPENAI_API_KEY',
    ];

    // Cache für webapp_api_configs (pro Request)
    private array $apiConfigCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->defaultModel = 'gemini-2.0-flash';
    }

    // ═══════════════════════════════════════════════════════════
    // HAUPT-METHODE: Chat mit Provider-Routing
    // ═══════════════════════════════════════════════════════════

    public function chat(
        string $systemPrompt,
        array $messages,
        string $model = '',
        ?int $webappId = null,
        float $temperature = 0.7,
        int $maxTokens = 2048
    ): array {
        $model = $model ?: $this->defaultModel;

        if (isset($this->providerDefaults[$model])) {
            $model = $this->providerDefaults[$model];
        }

        if (!isset($this->models[$model])) {
            throw new \RuntimeException("Unbekanntes AI-Model: {$model}");
        }

        $config = $this->models[$model];
        $provider = $config['provider'];

        $apiKey = $this->resolveApiKey($provider, $webappId);

        return match ($provider) {
            'gemini'    => $this->callGemini($config['url'], $systemPrompt, $messages, $apiKey, $temperature, $maxTokens),
            'anthropic' => $this->callAnthropic($systemPrompt, $messages, $model, $config, $apiKey, $temperature, $maxTokens),
            'openai'    => $this->callOpenAI($systemPrompt, $messages, $config, $apiKey, $temperature, $maxTokens),
            default     => throw new \RuntimeException("Provider nicht implementiert: {$provider}"),
        };
    }

    // ═══════════════════════════════════════════════════════════
    // API-KEY AUFLÖSUNG: WebApp (entschlüsselt) → .env → Exception
    // ═══════════════════════════════════════════════════════════

    private function resolveApiKey(string $provider, ?int $webappId): string
    {
        // 1. Per-WebApp Key versuchen (mit Entschlüsselung)
        if ($webappId) {
            $webappKey = $this->getWebappApiKey($webappId, $provider);
            if ($webappKey) {
                return $webappKey;
            }
        }

        // 2. Plattform-Key aus .env
        $envVarName = $this->providerEnvKey[$provider] ?? null;
        if ($envVarName) {
            $envKey = getenv($envVarName);
            if ($envKey) {
                return $envKey;
            }
        }

        throw new \RuntimeException(
            "Kein API-Key für Provider '{$provider}' konfiguriert. " .
            ($webappId ? "Bitte unter Admin → Einstellungen → API-Keys eintragen." : "Bitte .env prüfen.")
        );
    }

    /**
     * API-Key aus webapp_api_configs laden, ENTSCHLÜSSELN und cachen.
     */
    private function getWebappApiKey(int $webappId, string $provider): ?string
    {
        if (!isset($this->apiConfigCache[$webappId])) {
            $config = $this->db->queryOne(
                "SELECT * FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
            $this->apiConfigCache[$webappId] = $config;
        }

        $config = $this->apiConfigCache[$webappId];
        if (!$config) return null;

        $field = $this->providerKeyField[$provider] ?? null;
        if (!$field) return null;

        $encryptedValue = $config->$field ?? null;
        if (empty($encryptedValue)) return null;

        // AES-256-GCM Entschlüsselung (mit Klartext-Fallback)
        try {
            $enc = EncryptionService::getInstance();
            $decrypted = $enc->decryptSafe($encryptedValue);
            return !empty($decrypted) ? $decrypted : null;
        } catch (\RuntimeException $e) {
            // ENCRYPTION_KEY nicht gesetzt → Klartext-Fallback
            error_log("AiService: Encryption nicht verfügbar, nutze Klartext-Fallback: " . $e->getMessage());
            return $encryptedValue;
        }
    }

    // ═══════════════════════════════════════════════════════════
    // MODELL-AUFLÖSUNG: Admin-Settings → Modell-Key
    // ═══════════════════════════════════════════════════════════

    public function resolveModel(int $webappId, string $purpose = 'coaching'): string
    {
        $settings = $this->getWebappAiSettings($webappId);

        if ($settings) {
            $modelField = "model_{$purpose}";
            if (!empty($settings->$modelField) && isset($this->models[$settings->$modelField])) {
                return $settings->$modelField;
            }

            $providerField = "provider_{$purpose}";
            if (!empty($settings->$providerField)) {
                $providerName = strtolower($settings->$providerField);
                if (isset($this->providerDefaults[$providerName])) {
                    return $this->providerDefaults[$providerName];
                }
            }
        }

        return $this->defaultModel;
    }

    public function getWebappAiSettings(int $webappId): ?object
    {
        static $cache = [];
        if (!isset($cache[$webappId])) {
            $cache[$webappId] = $this->db->queryOne(
                "SELECT * FROM webapp_ai_settings WHERE webapp_id = ?",
                [$webappId]
            );
        }
        return $cache[$webappId];
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER: GEMINI
    // ═══════════════════════════════════════════════════════════

    private function callGemini(string $url, string $systemPrompt, array $messages, string $apiKey, float $temperature, int $maxTokens): array
    {
        $contents = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $contents[] = [
                'role'  => $msg['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents'          => $contents,
            'generationConfig'  => [
                'temperature'     => $temperature,
                'maxOutputTokens' => $maxTokens,
                'topP'            => 0.9,
            ],
        ];

        $response = $this->httpPost(
            "{$url}?key={$apiKey}",
            $payload,
            ['Content-Type: application/json']
        );

        if (!$response || !isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            $error = $response['error']['message'] ?? 'Unbekannter Gemini-Fehler';
            throw new \RuntimeException("Gemini API Fehler: {$error}");
        }

        $text = $response['candidates'][0]['content']['parts'][0]['text'];
        $tokens = ($response['usageMetadata']['promptTokenCount'] ?? 0)
                + ($response['usageMetadata']['candidatesTokenCount'] ?? 0);

        return ['content' => $text, 'tokens_used' => $tokens, 'model' => 'gemini-2.0-flash'];
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER: ANTHROPIC (Claude)
    // ═══════════════════════════════════════════════════════════

    private function callAnthropic(string $systemPrompt, array $messages, string $modelKey, array $config, string $apiKey, float $temperature, int $maxTokens): array
    {
        $anthropicMessages = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $anthropicMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }

        $modelId = $config['model_id'] ?? 'claude-sonnet-4-20250514';

        $payload = [
            'model'       => $modelId,
            'max_tokens'  => $maxTokens,
            'system'      => $systemPrompt,
            'messages'    => $anthropicMessages,
            'temperature' => $temperature,
        ];

        $response = $this->httpPost(
            'https://api.anthropic.com/v1/messages',
            $payload,
            [
                'Content-Type: application/json',
                "x-api-key: {$apiKey}",
                'anthropic-version: 2023-06-01',
            ]
        );

        if (!$response || !isset($response['content'][0]['text'])) {
            $error = $response['error']['message'] ?? 'Unbekannter Claude-Fehler';
            throw new \RuntimeException("Claude API Fehler: {$error}");
        }

        $tokens = ($response['usage']['input_tokens'] ?? 0)
                + ($response['usage']['output_tokens'] ?? 0);

        return ['content' => $response['content'][0]['text'], 'tokens_used' => $tokens, 'model' => $modelKey];
    }

    // ═══════════════════════════════════════════════════════════
    // PROVIDER: OPENAI (GPT-4o, GPT-4o-mini)
    // ═══════════════════════════════════════════════════════════

    private function callOpenAI(string $systemPrompt, array $messages, array $config, string $apiKey, float $temperature, int $maxTokens): array
    {
        $modelId = $config['model_id'] ?? 'gpt-4o';

        $openaiMessages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $openaiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }

        $payload = [
            'model'       => $modelId,
            'messages'    => $openaiMessages,
            'temperature' => $temperature,
            'max_tokens'  => $maxTokens,
        ];

        $response = $this->httpPost(
            $config['url'],
            $payload,
            [
                'Content-Type: application/json',
                "Authorization: Bearer {$apiKey}",
            ]
        );

        if (!$response || !isset($response['choices'][0]['message']['content'])) {
            $error = $response['error']['message'] ?? 'Unbekannter OpenAI-Fehler';
            throw new \RuntimeException("OpenAI API Fehler: {$error}");
        }

        $tokens = ($response['usage']['prompt_tokens'] ?? 0)
                + ($response['usage']['completion_tokens'] ?? 0);

        return [
            'content'     => $response['choices'][0]['message']['content'],
            'tokens_used' => $tokens,
            'model'       => $modelId,
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // AGENT & CHAT HELPERS
    // ═══════════════════════════════════════════════════════════

    public function getAgent(string $agentKey, int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM ai_agents WHERE agent_key = ? AND (webapp_id = ? OR webapp_id IS NULL) AND active = 1 LIMIT 1",
            [$agentKey, $webappId]
        );
    }

    public function saveMessage(int $webappId, int $userId, string $agentKey, string $role, string $content, int $tokensUsed = 0, string $model = ''): int
    {
        return $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, tokens_used, model, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webappId, $userId, $agentKey, $role, $content, $tokensUsed, $model ?: $this->defaultModel]
        );
    }

    public function getChatHistory(int $webappId, int $userId, string $agentKey, int $limit = 20): array
    {
        $rows = $this->db->query(
            "SELECT role, content FROM chat_messages
             WHERE webapp_id = ? AND user_id = ? AND agent_key = ?
             ORDER BY created_at ASC
             LIMIT ?",
            [$webappId, $userId, $agentKey, $limit]
        );

        return array_map(fn($r) => ['role' => $r->role, 'content' => $r->content], $rows);
    }

    public function getAvailableModels(int $webappId): array
    {
        $available = [];

        foreach ($this->models as $modelKey => $config) {
            $provider = $config['provider'];
            try {
                $this->resolveApiKey($provider, $webappId);
                $available[] = [
                    'key'      => $modelKey,
                    'provider' => $provider,
                    'label'    => $this->getModelLabel($modelKey),
                ];
            } catch (\RuntimeException $e) {
                // Key nicht verfügbar
            }
        }

        return $available;
    }

    private function getModelLabel(string $modelKey): string
    {
        return match ($modelKey) {
            'gemini-2.0-flash' => 'Gemini 2.0 Flash (schnell & günstig)',
            'gemini-1.5-flash' => 'Gemini 1.5 Flash',
            'gemini-1.5-pro'   => 'Gemini 1.5 Pro (beste Qualität)',
            'claude-sonnet-4'  => 'Claude Sonnet 4 (Premium)',
            'claude-haiku'     => 'Claude Haiku (schnell)',
            'gpt-4o'           => 'GPT-4o (Premium)',
            'gpt-4o-mini'      => 'GPT-4o Mini (günstig)',
            default            => $modelKey,
        };
    }

    // ═══════════════════════════════════════════════════════════
    // HTTP HELPER
    // ═══════════════════════════════════════════════════════════

    private function httpPost(string $url, array $data, array $headers = []): ?array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("AiService cURL Error: {$error}");
            throw new \RuntimeException("AI API Verbindungsfehler: {$error}");
        }

        $decoded = json_decode($body, true);

        if ($httpCode >= 400) {
            $msg = $decoded['error']['message'] ?? $decoded['error'] ?? "HTTP {$httpCode}";
            error_log("AiService HTTP {$httpCode}: {$msg}");
            throw new \RuntimeException("AI API Fehler ({$httpCode}): {$msg}");
        }

        return $decoded;
    }
}

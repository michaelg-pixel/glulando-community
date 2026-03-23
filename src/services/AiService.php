<?php
/**
 * glulando.de — AI Service v3.3
 * v3.3 FIX: claude-sonnet-4 model_id → claude-sonnet-4-6 (Bug 1+3)
 * UPDATE 06.03.2026: Auto-Fallback über alle verfügbaren Provider
 *   Gemini 429? → OpenAI → Claude → Fehler
 * UPDATE 06.03.2026: 3-Stufen Key-Auflösung
 *   1. webapp_api_configs → 2. webapp_api_integrations → 3. .env
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiService
{
    private Database $db;
    private string $defaultModel;

    private array $models = [
        'gemini-2.0-flash' => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent'],
        'gemini-1.5-flash' => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent'],
        'gemini-1.5-pro'   => ['provider' => 'gemini', 'url' => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-pro:generateContent'],
        'claude-sonnet-4'  => ['provider' => 'anthropic', 'url' => 'https://api.anthropic.com/v1/messages', 'model_id' => 'claude-sonnet-4-6'],
        'claude-haiku'     => ['provider' => 'anthropic', 'url' => 'https://api.anthropic.com/v1/messages', 'model_id' => 'claude-haiku-4-5-20251001'],
        'gpt-4o'           => ['provider' => 'openai', 'url' => 'https://api.openai.com/v1/chat/completions', 'model_id' => 'gpt-4o'],
        'gpt-4o-mini'      => ['provider' => 'openai', 'url' => 'https://api.openai.com/v1/chat/completions', 'model_id' => 'gpt-4o-mini'],
    ];

    /** Fallback-Reihenfolge: günstig → teuer */
    private array $fallbackOrder = ['gemini-2.0-flash', 'gpt-4o-mini', 'claude-haiku', 'gpt-4o', 'claude-sonnet-4'];

    private array $providerDefaults = [
        'gemini'    => 'gemini-2.0-flash',
        'anthropic' => 'claude-sonnet-4',
        'claude'    => 'claude-sonnet-4',
        'openai'    => 'gpt-4o',
        'gpt'       => 'gpt-4o',
    ];

    private array $providerKeyField = [
        'gemini'    => 'gemini_api_key',
        'anthropic' => 'claude_api_key',
        'openai'    => 'openai_api_key',
    ];

    private array $providerEnvKey = [
        'gemini'    => 'GEMINI_API_KEY',
        'anthropic' => 'CLAUDE_API_KEY',
        'openai'    => 'OPENAI_API_KEY',
    ];

    private array $apiConfigCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->defaultModel = 'gemini-2.0-flash';
    }

    // ─── Chat mit Auto-Fallback ──────────────────────────────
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

        // Fallback-Kette bauen: angefragtes Modell zuerst, dann Rest
        $tryModels = [$model];
        foreach ($this->fallbackOrder as $fb) {
            if ($fb !== $model && !in_array($fb, $tryModels)) {
                $tryModels[] = $fb;
            }
        }

        $lastError = null;
        foreach ($tryModels as $tryModel) {
            if (!isset($this->models[$tryModel])) continue;

            $config   = $this->models[$tryModel];
            $provider = $config['provider'];

            // Key verfügbar?
            try {
                $apiKey = $this->resolveApiKey($provider, $webappId);
            } catch (\RuntimeException $e) {
                $lastError = $e;
                continue; // kein Key → nächsten Provider
            }

            // API aufrufen
            try {
                $result = match ($provider) {
                    'gemini'    => $this->callGemini($config['url'], $systemPrompt, $messages, $apiKey, $temperature, $maxTokens),
                    'anthropic' => $this->callAnthropic($systemPrompt, $messages, $tryModel, $config, $apiKey, $temperature, $maxTokens),
                    'openai'    => $this->callOpenAI($systemPrompt, $messages, $config, $apiKey, $temperature, $maxTokens),
                    default     => throw new \RuntimeException("Provider nicht implementiert: {$provider}"),
                };

                if ($tryModel !== $model) {
                    error_log("AiService Fallback: {$model} → {$tryModel} (Erfolg)");
                }
                return $result;

            } catch (\RuntimeException $e) {
                error_log("AiService {$tryModel} fehlgeschlagen: " . $e->getMessage());
                $lastError = $e;
                continue; // nächsten Provider versuchen
            }
        }

        // Alle Provider fehlgeschlagen
        throw $lastError ?? new \RuntimeException('Kein AI-Provider verfügbar. Bitte API-Keys prüfen.');
    }

    // ─── API-Key Auflösung: 3 Stufen ────────────────────────
    private function resolveApiKey(string $provider, ?int $webappId): string
    {
        if ($webappId) {
            $key = $this->getWebappApiKey($webappId, $provider);
            if ($key) return $key;

            $key = $this->getIntegrationApiKey($webappId, $provider);
            if ($key) return $key;
        }

        $envVar = $this->providerEnvKey[$provider] ?? null;
        if ($envVar && $envKey = getenv($envVar)) return $envKey;

        throw new \RuntimeException("Kein API-Key für Provider '{$provider}'.");
    }

    private function getWebappApiKey(int $webappId, string $provider): ?string
    {
        if (!isset($this->apiConfigCache[$webappId])) {
            $this->apiConfigCache[$webappId] = $this->db->queryOne(
                "SELECT * FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
        }
        $config = $this->apiConfigCache[$webappId];
        if (!$config) return null;

        $field = $this->providerKeyField[$provider] ?? null;
        if (!$field) return null;

        $val = $config->$field ?? null;
        if (empty($val)) return null;
        return $this->decryptKey($val);
    }

    private function getIntegrationApiKey(int $webappId, string $provider): ?string
    {
        $slugMap = ['gemini' => 'gemini', 'anthropic' => 'anthropic', 'openai' => 'openai'];
        $slug = $slugMap[$provider] ?? null;
        if (!$slug) return null;

        $row = $this->db->queryOne(
            "SELECT wai.api_key_enc FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1 LIMIT 1",
            [$webappId, $slug]
        );
        if (!$row || empty($row->api_key_enc)) return null;
        return $this->decryptKey($row->api_key_enc);
    }

    private function decryptKey(string $encrypted): ?string
    {
        try {
            $enc = EncryptionService::getInstance();
            $decrypted = $enc->decryptSafe($encrypted);
            return !empty($decrypted) ? $decrypted : $encrypted;
        } catch (\RuntimeException $e) {
            error_log("AiService decryptKey fallback: " . $e->getMessage());
            return $encrypted;
        }
    }

    // ─── Modell-Auflösung ────────────────────────────────────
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
                $pn = strtolower($settings->$providerField);
                if (isset($this->providerDefaults[$pn])) {
                    return $this->providerDefaults[$pn];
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

    // ─── Gemini ──────────────────────────────────────────────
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
            'generationConfig'  => ['temperature' => $temperature, 'maxOutputTokens' => $maxTokens, 'topP' => 0.9],
        ];
        $response = $this->httpPost("{$url}?key={$apiKey}", $payload, ['Content-Type: application/json']);
        if (!$response || !isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            $error = $response['error']['message'] ?? 'Unbekannter Gemini-Fehler';
            throw new \RuntimeException("Gemini API Fehler: {$error}");
        }
        $text   = $response['candidates'][0]['content']['parts'][0]['text'];
        $tokens = ($response['usageMetadata']['promptTokenCount'] ?? 0) + ($response['usageMetadata']['candidatesTokenCount'] ?? 0);
        return ['content' => $text, 'tokens_used' => $tokens, 'model' => 'gemini-2.0-flash'];
    }

    // ─── Anthropic ───────────────────────────────────────────
    private function callAnthropic(string $systemPrompt, array $messages, string $modelKey, array $config, string $apiKey, float $temperature, int $maxTokens): array
    {
        $anthropicMessages = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $anthropicMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }
        // Bug 1 Fix: model_id aus Config — korrekte Anthropic-Model-IDs
        $modelId = $config['model_id'] ?? 'claude-sonnet-4-6';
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
            ['Content-Type: application/json', "x-api-key: {$apiKey}", 'anthropic-version: 2023-06-01']
        );
        if (!$response || !isset($response['content'][0]['text'])) {
            $error = $response['error']['message'] ?? 'Unbekannter Claude-Fehler';
            throw new \RuntimeException("Claude API Fehler: {$error}");
        }
        $tokens = ($response['usage']['input_tokens'] ?? 0) + ($response['usage']['output_tokens'] ?? 0);
        return ['content' => $response['content'][0]['text'], 'tokens_used' => $tokens, 'model' => $modelKey];
    }

    // ─── OpenAI ──────────────────────────────────────────────
    private function callOpenAI(string $systemPrompt, array $messages, array $config, string $apiKey, float $temperature, int $maxTokens): array
    {
        $modelId = $config['model_id'] ?? 'gpt-4o';
        $openaiMessages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $openaiMessages[] = ['role' => $msg['role'], 'content' => $msg['content']];
        }
        $payload = ['model' => $modelId, 'messages' => $openaiMessages, 'temperature' => $temperature, 'max_tokens' => $maxTokens];
        $response = $this->httpPost(
            $config['url'],
            $payload,
            ['Content-Type: application/json', "Authorization: Bearer {$apiKey}"]
        );
        if (!$response || !isset($response['choices'][0]['message']['content'])) {
            $error = $response['error']['message'] ?? 'Unbekannter OpenAI-Fehler';
            throw new \RuntimeException("OpenAI API Fehler: {$error}");
        }
        $tokens = ($response['usage']['prompt_tokens'] ?? 0) + ($response['usage']['completion_tokens'] ?? 0);
        return ['content' => $response['choices'][0]['message']['content'], 'tokens_used' => $tokens, 'model' => $modelId];
    }

    // ─── Agent & Chat Helpers ────────────────────────────────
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
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, tokens_used, model, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webappId, $userId, $agentKey, $role, $content, $tokensUsed, $model ?: $this->defaultModel]
        );
    }

    public function getChatHistory(int $webappId, int $userId, string $agentKey, int $limit = 20): array
    {
        $rows = $this->db->query(
            "SELECT role, content FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?",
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
                $available[] = ['key' => $modelKey, 'provider' => $provider, 'label' => $this->getModelLabel($modelKey)];
            } catch (\RuntimeException $e) { /* nicht verfügbar */ }
        }
        return $available;
    }

    private function getModelLabel(string $modelKey): string
    {
        return match ($modelKey) {
            'gemini-2.0-flash' => 'Gemini 2.0 Flash (schnell & günstig)',
            'gemini-1.5-flash' => 'Gemini 1.5 Flash',
            'gemini-1.5-pro'   => 'Gemini 1.5 Pro',
            'claude-sonnet-4'  => 'Claude Sonnet 4 (Premium)',
            'claude-haiku'     => 'Claude Haiku (schnell)',
            'gpt-4o'           => 'GPT-4o (Premium)',
            'gpt-4o-mini'      => 'GPT-4o Mini (günstig)',
            default            => $modelKey,
        };
    }

    // ─── HTTP ────────────────────────────────────────────────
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
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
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

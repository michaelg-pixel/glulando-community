<?php
/**
 * glulando.de — AI Service
 * Universeller AI-Provider Service (Gemini, Claude, OpenAI).
 * Block 2+3: Wird für Onboarding und KI-Coach genutzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiService
{
    private Database $db;
    private string $defaultModel;

    // Provider → API-Endpunkt Mapping
    private array $providers = [
        'gemini-2.0-flash' => [
            'provider' => 'gemini',
            'url'      => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent',
        ],
        'gemini-1.5-flash' => [
            'provider' => 'gemini',
            'url'      => 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent',
        ],
        'claude-sonnet-4' => [
            'provider' => 'anthropic',
            'url'      => 'https://api.anthropic.com/v1/messages',
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->defaultModel = 'gemini-2.0-flash';
    }

    /**
     * Chat-Completion mit beliebigem Provider.
     *
     * @param string $systemPrompt  System-Anweisung
     * @param array  $messages      Chat-History [{role, content}, ...]
     * @param string $model         Model-Key (default: gemini-2.0-flash)
     * @return array{content: string, tokens_used: int, model: string}
     */
    public function chat(string $systemPrompt, array $messages, string $model = ''): array
    {
        $model = $model ?: $this->defaultModel;

        if (!isset($this->providers[$model])) {
            throw new \RuntimeException("Unbekanntes AI-Model: {$model}");
        }

        $config = $this->providers[$model];

        return match ($config['provider']) {
            'gemini'    => $this->callGemini($config['url'], $systemPrompt, $messages),
            'anthropic' => $this->callAnthropic($systemPrompt, $messages, $model),
            default     => throw new \RuntimeException("Provider nicht implementiert: {$config['provider']}"),
        };
    }

    /**
     * Gemini API Call
     */
    private function callGemini(string $url, string $systemPrompt, array $messages): array
    {
        $apiKey = getenv('GEMINI_API_KEY');
        if (!$apiKey) {
            throw new \RuntimeException('GEMINI_API_KEY nicht konfiguriert');
        }

        // Gemini-Format: Contents Array
        $contents = [];
        foreach ($messages as $msg) {
            $role = $msg['role'];
            if ($role === 'system') continue; // System messages handled separately
            $contents[] = [
                'role'  => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $msg['content']]],
            ];
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents'         => $contents,
            'generationConfig' => [
                'temperature'     => 0.7,
                'maxOutputTokens' => 2048,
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

        return [
            'content'     => $text,
            'tokens_used' => $tokens,
            'model'       => 'gemini-2.0-flash',
        ];
    }

    /**
     * Anthropic Claude API Call
     */
    private function callAnthropic(string $systemPrompt, array $messages, string $model): array
    {
        $apiKey = getenv('CLAUDE_API_KEY');
        if (!$apiKey) {
            throw new \RuntimeException('CLAUDE_API_KEY nicht konfiguriert');
        }

        // Anthropic-Format
        $anthropicMessages = [];
        foreach ($messages as $msg) {
            if ($msg['role'] === 'system') continue;
            $anthropicMessages[] = [
                'role'    => $msg['role'],
                'content' => $msg['content'],
            ];
        }

        $payload = [
            'model'      => 'claude-sonnet-4-20250514',
            'max_tokens' => 2048,
            'system'     => $systemPrompt,
            'messages'   => $anthropicMessages,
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

        return [
            'content'     => $response['content'][0]['text'],
            'tokens_used' => $tokens,
            'model'       => $model,
        ];
    }

    /**
     * Agent aus DB laden (inkl. System Prompt)
     */
    public function getAgent(string $agentKey, int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM ai_agents WHERE agent_key = ? AND (webapp_id = ? OR webapp_id IS NULL) AND active = 1 LIMIT 1",
            [$agentKey, $webappId]
        );
    }

    /**
     * Chat-Nachricht in DB speichern
     */
    public function saveMessage(int $webappId, int $userId, string $agentKey, string $role, string $content, int $tokensUsed = 0, string $model = ''): int
    {
        return $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, tokens_used, model, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$webappId, $userId, $agentKey, $role, $content, $tokensUsed, $model ?: $this->defaultModel]
        );
    }

    /**
     * Chat-History laden (letzte N Nachrichten)
     */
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

    /**
     * HTTP POST Helper
     */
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

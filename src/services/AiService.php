<?php
/**
 * glulando.de — AiService v2.9
 * v3.0 (2026-11-22): Zeitlimit je Aufruf einstellbar (setTimeout) und
 *       'truncated' im Ergebnis, wenn die Antwort am Token-Limit abbrach.
 *       Lange Texte (KI-Funnel) brauchten mehr als die festen 90 s.
 * v2.9 (2026-06-26): DEFAULT_MODEL von claude-haiku-4-5 auf gpt-4o-mini
 *                  umgestellt. Grund: Calls mit leerem Model-String (z.B.
 *                  WinbackAutomationService, diverse Auto-Runner) fielen auf
 *                  den hartcodierten Claude-Default zurueck. Bei leerem
 *                  Anthropic-Guthaben scheiterte JEDER dieser Calls still
 *                  (Fallback-Chain griff in der Praxis nicht zuverlaessig,
 *                  da viele Aufrufer ohne expliziten Model laufen). gpt-4o-mini
 *                  ist DSGVO-konform (OpenAI Commercial Terms / DPA) und der
 *                  OpenAI-Key ist getestet (success). Tenants mit eigenem
 *                  Model in webapp_ai_settings sind nicht betroffen — der
 *                  Default greift nur, wenn KEIN Model gesetzt/uebergeben ist.
 * v2.8 (2026-05-16): FIX Gemini 2.5 Truncation — thinkingBudget explizit auf 0.
 *                  Gemini 2.5 Flash/Pro hat Thinking standardmaessig aktiv;
 *                  interne Reasoning-Tokens werden vom maxOutputTokens-Budget
 *                  abgezogen → Antwort wurde mid-sentence abgeschnitten
 *                  (z.B. SpaceAutoReplyService bei max_tokens=220).
 *                  Greift nur fuer Modelle die mit "gemini-2.5" beginnen.
 * v2.7 (20260503): Default-Model auf claude-haiku-4-5 statt gemini-2.5-flash-lite
 *                  + Fallback-Chain reordered: Claude/OpenAI vor Gemini
 *                  Grund: Anthropic + OpenAI haben automatischen DPA via Commercial Terms.
 *                  Gemini Free-Tier ist NICHT DSGVO-konform (Training auf Inputs).
 *                  Tenant-eigene Gemini-Keys (Paid Tier) bleiben funktionsfaehig.
 * v2.6: + DeepSeek, Mistral, Groq (alle OpenAI-API-kompatibel)
 *       Generische callOpenAICompatible()-Methode
 * v2.5: Migration gemini-2.0-flash → gemini-2.5-flash-lite
 * v2.4: FIX — claude-sonnet-4-5 Model-String
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiService
{
    private Database $db;
    private int $timeout = 90;

    // Base-URLs fuer OpenAI-kompatible Provider
    private const COMPATIBLE_URLS = [
        'openai'   => 'https://api.openai.com/v1/chat/completions',
        'deepseek' => 'https://api.deepseek.com/v1/chat/completions',
        'mistral'  => 'https://api.mistral.ai/v1/chat/completions',
        'groq'     => 'https://api.groq.com/openai/v1/chat/completions',
    ];

    // v2.9: Default-Model wenn Tenant/Aufrufer nichts gesetzt hat — gpt-4o-mini.
    // DSGVO-konform (OpenAI Commercial Terms). Vorher claude-haiku, was bei
    // leerem Anthropic-Guthaben jeden Default-Call still scheitern liess.
    private const DEFAULT_MODEL = 'gpt-4o-mini';

    /** Zeitlimit in Sekunden fuer jeden Provider-Aufruf (10 bis 300). */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = max(10, min(300, $seconds));
        return $this;
    }

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function resolveModel(int $wid, string $purpose = 'coaching'): string
    {
        $s = $this->getWebappAiSettings($wid);
        $col = 'model_' . $purpose;
        if ($s && !empty($s->$col)) {
            return self::migrateModelString($s->$col);
        }
        if ($s && !empty($s->model_coaching)) {
            return self::migrateModelString($s->model_coaching);
        }
        return self::DEFAULT_MODEL;
    }

    public static function migrateModelString(string $model): string
    {
        $deprecated = [
            'gemini-2.0-flash'      => 'gemini-2.5-flash-lite',
            'gemini-2.0-flash-lite' => 'gemini-2.5-flash-lite',
            'gemini-1.5-flash'      => 'gemini-2.5-flash-lite',
            'gemini-1.5-pro'        => 'gemini-2.5-pro-preview-05-06',
        ];
        return $deprecated[$model] ?? $model;
    }

    public function getWebappAiSettings(int $wid): ?object
    {
        return $this->db->queryOne("SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]);
    }

    public function getAgent(string $agentKey, int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM ai_agents WHERE agent_key = ? AND (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY webapp_id DESC LIMIT 1",
            [$agentKey, $webappId]
        );
    }

    public function getAvailableModels(int $wid): array
    {
        $keys = AiKeyResolver::resolve($wid);
        $models = [];
        // v2.7: Claude zuerst (empfohlen), dann OpenAI, dann Gemini
        if (!empty($keys->claude_api_key)) {
            $models[] = ['id' => 'claude-haiku-4-5-20251001', 'name' => 'Claude Haiku 4.5 (empfohlen)', 'provider' => 'anthropic'];
            $models[] = ['id' => 'claude-sonnet-4-5', 'name' => 'Claude Sonnet 4.5', 'provider' => 'anthropic'];
        }
        if (!empty($keys->openai_api_key)) {
            $models[] = ['id' => 'gpt-4o-mini', 'name' => 'GPT-4o Mini', 'provider' => 'openai'];
            $models[] = ['id' => 'gpt-4o', 'name' => 'GPT-4o', 'provider' => 'openai'];
        }
        if (!empty($keys->gemini_api_key)) {
            $models[] = ['id' => 'gemini-2.5-flash-lite', 'name' => 'Gemini 2.5 Flash-Lite', 'provider' => 'gemini'];
            $models[] = ['id' => 'gemini-2.5-flash', 'name' => 'Gemini 2.5 Flash', 'provider' => 'gemini'];
            $models[] = ['id' => 'gemini-2.5-pro-preview-05-06', 'name' => 'Gemini 2.5 Pro', 'provider' => 'gemini'];
        }
        if (!empty($keys->deepseek_api_key)) {
            $models[] = ['id' => 'deepseek-chat', 'name' => 'DeepSeek Chat (günstig)', 'provider' => 'deepseek'];
            $models[] = ['id' => 'deepseek-reasoner', 'name' => 'DeepSeek Reasoner (stark)', 'provider' => 'deepseek'];
        }
        if (!empty($keys->mistral_api_key)) {
            $models[] = ['id' => 'mistral-small-latest', 'name' => 'Mistral Small', 'provider' => 'mistral'];
            $models[] = ['id' => 'mistral-large-latest', 'name' => 'Mistral Large', 'provider' => 'mistral'];
        }
        if (!empty($keys->groq_api_key)) {
            $models[] = ['id' => 'llama-3.3-70b-versatile', 'name' => 'Llama 3.3 70B (Groq, schnell)', 'provider' => 'groq'];
            $models[] = ['id' => 'llama-3.1-8b-instant', 'name' => 'Llama 3.1 8B (Groq, blitzschnell)', 'provider' => 'groq'];
        }
        return $models;
    }

    public function chat(string $systemPrompt, array $messages, string $model, int $wid, float $temp = 0.7, int $maxTokens = 1500): array
    {
        // v2.9: leerer Model-String -> Default (gpt-4o-mini), damit Aufrufer
        // ohne expliziten Model nicht mehr auf einen evtl. leeren Claude-Key
        // fallen. Tenant-Settings (resolveModel) haben weiterhin Vorrang,
        // sofern der Aufrufer sie nutzt.
        if (trim($model) === '') {
            $model = self::DEFAULT_MODEL;
        }
        $model = self::migrateModelString($model);
        $keys = AiKeyResolver::resolve($wid);
        $chain = $this->buildProviderChain($model, $keys);

        if (empty($chain)) {
            throw new \RuntimeException('Kein KI-API-Key konfiguriert.');
        }

        $lastError = '';
        foreach ($chain as $provider) {
            try {
                return $this->callProvider($provider['type'], $systemPrompt, $messages, $provider['model'], $provider['key'], $temp, $maxTokens);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                error_log("[AiService] {$provider['type']}/{$provider['model']} failed: {$lastError}");
                continue;
            }
        }

        throw new \RuntimeException('Alle KI-Provider fehlgeschlagen. Letzter: ' . $lastError);
    }

    private function buildProviderChain(string $model, object $keys): array
    {
        $chain = [];

        // Primaerer Provider basierend auf Model-Prefix
        if (str_starts_with($model, 'gemini') && !empty($keys->gemini_api_key)) {
            $chain[] = ['type' => 'gemini', 'model' => $model, 'key' => $keys->gemini_api_key];
        } elseif (str_starts_with($model, 'claude') && !empty($keys->claude_api_key)) {
            $chain[] = ['type' => 'claude', 'model' => $model, 'key' => $keys->claude_api_key];
        } elseif (str_starts_with($model, 'deepseek') && !empty($keys->deepseek_api_key)) {
            $chain[] = ['type' => 'deepseek', 'model' => $model, 'key' => $keys->deepseek_api_key];
        } elseif (str_starts_with($model, 'mistral') && !empty($keys->mistral_api_key)) {
            $chain[] = ['type' => 'mistral', 'model' => $model, 'key' => $keys->mistral_api_key];
        } elseif ((str_starts_with($model, 'llama') || str_starts_with($model, 'mixtral')) && !empty($keys->groq_api_key)) {
            $chain[] = ['type' => 'groq', 'model' => $model, 'key' => $keys->groq_api_key];
        } elseif ((str_starts_with($model, 'gpt') || str_starts_with($model, 'o1') || str_starts_with($model, 'o3')) && !empty($keys->openai_api_key)) {
            $chain[] = ['type' => 'openai', 'model' => $model, 'key' => $keys->openai_api_key];
        }

        // v2.7: Fallback-Chain — DSGVO-konforme Provider zuerst
        // Claude/OpenAI haben automatischen DPA via Commercial Terms.
        // Gemini erst danach (nur sicher wenn Tenant Paid-Tier nutzt).
        $usedTypes = array_column($chain, 'type');
        $fallbacks = [
            ['openai',   'gpt-4o-mini',            'openai_api_key'],
            ['claude',   'claude-haiku-4-5-20251001', 'claude_api_key'],
            ['deepseek', 'deepseek-chat',          'deepseek_api_key'],
            ['groq',     'llama-3.1-8b-instant',   'groq_api_key'],
            ['mistral',  'mistral-small-latest',   'mistral_api_key'],
            ['gemini',   'gemini-2.5-flash-lite',  'gemini_api_key'],
        ];
        foreach ($fallbacks as [$type, $fallbackModel, $keyProp]) {
            if (!in_array($type, $usedTypes) && !empty($keys->$keyProp)) {
                $chain[] = ['type' => $type, 'model' => $fallbackModel, 'key' => $keys->$keyProp];
            }
        }

        return $chain;
    }

    private function callProvider(string $type, string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        return match ($type) {
            'gemini' => $this->callGemini($system, $messages, $model, $key, $temp, $max),
            'claude' => $this->callClaude($system, $messages, $model, $key, $temp, $max),
            'openai', 'deepseek', 'mistral', 'groq' =>
                $this->callOpenAICompatible($type, $system, $messages, $model, $key, $temp, $max),
            default  => throw new \RuntimeException("Unbekannter Provider: {$type}"),
        };
    }

    private function callGemini(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] === 'assistant') ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
        }

        // v2.8: Generation-Config inkl. thinkingBudget=0 fuer Gemini 2.5.
        // Gemini 2.5 Flash/Pro hat Thinking standardmaessig aktiv und zieht
        // Reasoning-Tokens vom Output-Budget ab → Truncation mid-sentence.
        $genConfig = ['temperature' => $temp, 'maxOutputTokens' => $max];
        if (str_starts_with($model, 'gemini-2.5')) {
            $genConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'generationConfig' => $genConfig,
        ];
        $url  = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";
        $body = $this->curlPost($url, $payload);
        $data = json_decode($body, true);

        if (empty($data['candidates'][0]['content']['parts'][0]['text'])) {
            throw new \RuntimeException('Gemini: ' . ($data['error']['message'] ?? json_encode($data['candidates'][0]['finishReason'] ?? 'Keine Antwort')));
        }
        $tokens = ($data['usageMetadata']['promptTokenCount'] ?? 0) + ($data['usageMetadata']['candidatesTokenCount'] ?? 0);
        return ['content' => $data['candidates'][0]['content']['parts'][0]['text'], 'model' => $model, 'tokens_used' => $tokens,
                'truncated' => ($data['candidates'][0]['finishReason'] ?? '') === 'MAX_TOKENS'];
    }

    private function callClaude(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $msgs = [];
        foreach ($messages as $m) {
            $msgs[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        $payload = ['model' => $model, 'max_tokens' => $max, 'system' => $system, 'messages' => $msgs, 'temperature' => $temp];
        $body = $this->curlPost('https://api.anthropic.com/v1/messages', $payload, [
            'x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);
        $text = '';
        foreach (($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') $text .= $block['text'];
        }
        if (empty($text)) {
            throw new \RuntimeException('Claude: ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usage']['input_tokens'] ?? 0) + ($data['usage']['output_tokens'] ?? 0);
        return ['content' => $text, 'model' => $data['model'] ?? $model, 'tokens_used' => $tokens,
                'truncated' => ($data['stop_reason'] ?? '') === 'max_tokens'];
    }

    /**
     * Generischer Call fuer OpenAI-API-kompatible Provider:
     * OpenAI, DeepSeek, Mistral, Groq.
     */
    private function callOpenAICompatible(string $type, string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $url = self::COMPATIBLE_URLS[$type] ?? self::COMPATIBLE_URLS['openai'];

        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            $msgs[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        $payload = ['model' => $model, 'messages' => $msgs, 'max_tokens' => $max, 'temperature' => $temp];

        $body = $this->curlPost($url, $payload, [
            'Authorization: Bearer ' . $key, 'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);
        $text = $data['choices'][0]['message']['content'] ?? '';
        if (empty($text)) {
            throw new \RuntimeException(ucfirst($type) . ': ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usage']['prompt_tokens'] ?? 0) + ($data['usage']['completion_tokens'] ?? 0);
        return ['content' => $text, 'model' => $data['model'] ?? $model, 'tokens_used' => $tokens,
                'truncated' => ($data['choices'][0]['finish_reason'] ?? '') === 'length'];
    }

    private function curlPost(string $url, array $payload, array $headers = []): string
    {
        if (empty($headers)) $headers = ['Content-Type: application/json'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        if ($code >= 500) throw new \RuntimeException('API HTTP ' . $code);
        return $body;
    }

    public function getChatHistory(int $webappId, int $userId, string $agentKey, int $limit = 20): array
    {
        $rows = $this->db->query(
            "SELECT role, content FROM chat_messages WHERE webapp_id = ? AND user_id = ? AND agent_key = ? ORDER BY created_at ASC LIMIT ?",
            [$webappId, $userId, $agentKey, $limit]
        );
        return array_map(function($r) {
            $content = $r->content;
            if ($r->role === 'assistant') {
                $content = preg_replace('/\s*##ACTIONS##.*?##ACTIONS##/s', '', $content);
                $content = trim($content);
            }
            return ['role' => $r->role, 'content' => $content];
        }, $rows);
    }

    public function saveMessage(int $wid, int $userId, string $agentKey, string $role, string $content, int $tokens = 0, string $model = ''): void
    {
        $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, tokens_used, model, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $userId, $agentKey, $role, $content, $tokens, $model]
        );
    }
}

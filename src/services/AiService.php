<?php
/**
 * glulando.de — AiService v2.2 (Auto-Fallback + getAgent)
 * v2.2: getAgent() + getAvailableModels() hinzugefuegt
 * v2.1: Automatischer Fallback bei Quota/Rate-Limit-Fehlern
 * Unterstuetzt: Gemini, OpenAI, Anthropic Claude
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function resolveModel(int $wid, string $purpose = 'coaching'): string
    {
        $s = $this->getWebappAiSettings($wid);
        $col = 'model_' . $purpose;
        if ($s && !empty($s->$col)) return $s->$col;
        if ($s && !empty($s->model_coaching)) return $s->model_coaching;
        return 'gemini-2.0-flash';
    }

    public function getWebappAiSettings(int $wid): ?object
    {
        return $this->db->queryOne("SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]);
    }

    /**
     * Agent aus ai_agents laden (webapp-spezifisch hat Vorrang vor global)
     */
    public function getAgent(string $agentKey, int $webappId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM ai_agents WHERE agent_key = ? AND (webapp_id = ? OR webapp_id IS NULL) AND active = 1 ORDER BY webapp_id DESC LIMIT 1",
            [$agentKey, $webappId]
        );
    }

    /**
     * Verfuegbare Modelle basierend auf konfigurierten API-Keys
     */
    public function getAvailableModels(int $wid): array
    {
        $keys = AiKeyResolver::resolve($wid);
        $models = [];
        if (!empty($keys->gemini_api_key)) {
            $models[] = ['id' => 'gemini-2.0-flash', 'name' => 'Gemini 2.0 Flash', 'provider' => 'gemini'];
            $models[] = ['id' => 'gemini-2.5-pro-preview-05-06', 'name' => 'Gemini 2.5 Pro', 'provider' => 'gemini'];
        }
        if (!empty($keys->openai_api_key)) {
            $models[] = ['id' => 'gpt-4o-mini', 'name' => 'GPT-4o Mini', 'provider' => 'openai'];
            $models[] = ['id' => 'gpt-4o', 'name' => 'GPT-4o', 'provider' => 'openai'];
        }
        if (!empty($keys->claude_api_key)) {
            $models[] = ['id' => 'claude-haiku-4-5-20251001', 'name' => 'Claude Haiku 4.5', 'provider' => 'anthropic'];
            $models[] = ['id' => 'claude-sonnet-4', 'name' => 'Claude Sonnet 4', 'provider' => 'anthropic'];
        }
        return $models;
    }

    /* ── Chat mit Auto-Fallback ──────────────────────────────── */

    public function chat(string $systemPrompt, array $messages, string $model, int $wid, float $temp = 0.7, int $maxTokens = 1500): array
    {
        $keys = AiKeyResolver::resolve($wid);

        // Primaerer Provider + Fallback-Kette aufbauen
        $chain = $this->buildProviderChain($model, $keys);

        if (empty($chain)) {
            throw new \RuntimeException('Kein KI-API-Key konfiguriert.');
        }

        $lastError = '';
        foreach ($chain as $provider) {
            try {
                return $this->callProvider($provider['type'], $systemPrompt, $messages, $provider['model'], $provider['key'], $temp, $maxTokens);
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
                // Quota/Rate-Limit -> naechsten Provider versuchen
                if ($this->isRetryableError($lastError)) {
                    error_log("[AiService] {$provider['type']}/{$provider['model']} failed (quota), trying next: {$lastError}");
                    continue;
                }
                // Anderer Fehler -> direkt werfen
                throw $e;
            }
        }

        throw new \RuntimeException('Alle KI-Provider fehlgeschlagen. Letzter Fehler: ' . $lastError);
    }

    private function buildProviderChain(string $model, object $keys): array
    {
        $chain = [];

        // 1. Angefordertes Model
        if (str_starts_with($model, 'gemini') && !empty($keys->gemini_api_key)) {
            $chain[] = ['type' => 'gemini', 'model' => $model, 'key' => $keys->gemini_api_key];
        } elseif (str_starts_with($model, 'claude') && !empty($keys->claude_api_key)) {
            $chain[] = ['type' => 'claude', 'model' => $model, 'key' => $keys->claude_api_key];
        } elseif ((str_starts_with($model, 'gpt') || str_starts_with($model, 'o1') || str_starts_with($model, 'o3')) && !empty($keys->openai_api_key)) {
            $chain[] = ['type' => 'openai', 'model' => $model, 'key' => $keys->openai_api_key];
        }

        // 2. Fallbacks (andere Provider die nicht schon in der Chain sind)
        $usedTypes = array_column($chain, 'type');

        if (!in_array('openai', $usedTypes) && !empty($keys->openai_api_key)) {
            $chain[] = ['type' => 'openai', 'model' => 'gpt-4o-mini', 'key' => $keys->openai_api_key];
        }
        if (!in_array('claude', $usedTypes) && !empty($keys->claude_api_key)) {
            $chain[] = ['type' => 'claude', 'model' => 'claude-haiku-4-5-20251001', 'key' => $keys->claude_api_key];
        }
        if (!in_array('gemini', $usedTypes) && !empty($keys->gemini_api_key)) {
            $chain[] = ['type' => 'gemini', 'model' => 'gemini-2.0-flash', 'key' => $keys->gemini_api_key];
        }

        return $chain;
    }

    private function isRetryableError(string $msg): bool
    {
        $patterns = ['quota', 'rate limit', 'rate_limit', 'exceeded', 'too many requests', '429', 'overloaded', 'capacity'];
        $lower = strtolower($msg);
        foreach ($patterns as $p) {
            if (str_contains($lower, $p)) return true;
        }
        return false;
    }

    private function callProvider(string $type, string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        return match ($type) {
            'gemini' => $this->callGemini($system, $messages, $model, $key, $temp, $max),
            'claude' => $this->callClaude($system, $messages, $model, $key, $temp, $max),
            'openai' => $this->callOpenAI($system, $messages, $model, $key, $temp, $max),
            default  => throw new \RuntimeException("Unbekannter Provider: {$type}"),
        };
    }

    /* ── Gemini ──────────────────────────────────────────────── */

    private function callGemini(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] === 'assistant') ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
        }
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => $contents,
            'generationConfig' => ['temperature' => $temp, 'maxOutputTokens' => $max],
        ];
        $url  = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";
        $body = $this->curlPost($url, $payload);
        $data = json_decode($body, true);

        if (empty($data['candidates'][0]['content']['parts'][0]['text'])) {
            throw new \RuntimeException('Gemini: ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usageMetadata']['promptTokenCount'] ?? 0) + ($data['usageMetadata']['candidatesTokenCount'] ?? 0);
        return ['content' => $data['candidates'][0]['content']['parts'][0]['text'], 'model' => $model, 'tokens_used' => $tokens];
    }

    /* ── Claude ──────────────────────────────────────────────── */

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
        return ['content' => $text, 'model' => $data['model'] ?? $model, 'tokens_used' => $tokens];
    }

    /* ── OpenAI ──────────────────────────────────────────────── */

    private function callOpenAI(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            $msgs[] = ['role' => $m['role'], 'content' => $m['content']];
        }
        $payload = ['model' => $model, 'messages' => $msgs, 'max_tokens' => $max, 'temperature' => $temp];
        $body = $this->curlPost('https://api.openai.com/v1/chat/completions', $payload, [
            'Authorization: Bearer ' . $key, 'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);
        $text = $data['choices'][0]['message']['content'] ?? '';
        if (empty($text)) {
            throw new \RuntimeException('OpenAI: ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usage']['prompt_tokens'] ?? 0) + ($data['usage']['completion_tokens'] ?? 0);
        return ['content' => $text, 'model' => $data['model'] ?? $model, 'tokens_used' => $tokens];
    }

    /* ── cURL ────────────────────────────────────────────────── */

    private function curlPost(string $url, array $payload, array $headers = []): string
    {
        if (empty($headers)) $headers = ['Content-Type: application/json'];
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        if ($code >= 500) throw new \RuntimeException('API HTTP ' . $code);
        return $body;
    }

    /* ── Chat History + Save ─────────────────────────────────── */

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

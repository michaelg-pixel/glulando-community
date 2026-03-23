<?php
/**
 * glulando.de — AiService v2.0 (Rebuild)
 * Unterstuetzt: Gemini, OpenAI, Anthropic Claude
 * Methoden: resolveModel, chat, getChatHistory, saveMessage, getWebappAiSettings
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

    /* ── Model Resolution ────────────────────────────────────── */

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
        return $this->db->queryOne(
            "SELECT * FROM webapp_ai_settings WHERE webapp_id = ?", [$wid]
        );
    }

    /* ── Chat (Router) ───────────────────────────────────────── */

    public function chat(string $systemPrompt, array $messages, string $model, int $wid, float $temp = 0.7, int $maxTokens = 1500): array
    {
        $keys = AiKeyResolver::resolve($wid);

        if (str_starts_with($model, 'gemini') && !empty($keys->gemini_api_key)) {
            return $this->callGemini($systemPrompt, $messages, $model, $keys->gemini_api_key, $temp, $maxTokens);
        }
        if (str_starts_with($model, 'claude') && !empty($keys->claude_api_key)) {
            return $this->callClaude($systemPrompt, $messages, $model, $keys->claude_api_key, $temp, $maxTokens);
        }
        if ((str_starts_with($model, 'gpt') || str_starts_with($model, 'o1') || str_starts_with($model, 'o3')) && !empty($keys->openai_api_key)) {
            return $this->callOpenAI($systemPrompt, $messages, $model, $keys->openai_api_key, $temp, $maxTokens);
        }

        // Fallback: probiere verfuegbare Keys
        if (!empty($keys->gemini_api_key)) return $this->callGemini($systemPrompt, $messages, 'gemini-2.0-flash', $keys->gemini_api_key, $temp, $maxTokens);
        if (!empty($keys->claude_api_key)) return $this->callClaude($systemPrompt, $messages, 'claude-haiku-4-5-20251001', $keys->claude_api_key, $temp, $maxTokens);
        if (!empty($keys->openai_api_key)) return $this->callOpenAI($systemPrompt, $messages, 'gpt-4o-mini', $keys->openai_api_key, $temp, $maxTokens);

        throw new \RuntimeException('Kein KI-API-Key konfiguriert.');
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

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}";
        $body = $this->curlPost($url, $payload);
        $data = json_decode($body, true);

        if (empty($data['candidates'][0]['content']['parts'][0]['text'])) {
            $err = $data['error']['message'] ?? 'Keine Antwort von Gemini';
            throw new \RuntimeException('Gemini: ' . $err);
        }

        $tokens = ($data['usageMetadata']['promptTokenCount'] ?? 0) + ($data['usageMetadata']['candidatesTokenCount'] ?? 0);

        return [
            'content'     => $data['candidates'][0]['content']['parts'][0]['text'],
            'model'       => $model,
            'tokens_used' => $tokens,
        ];
    }

    /* ── Claude (Anthropic) ──────────────────────────────────── */

    private function callClaude(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $msgs = [];
        foreach ($messages as $m) {
            $msgs[] = ['role' => $m['role'], 'content' => $m['content']];
        }

        $payload = [
            'model'      => $model,
            'max_tokens' => $max,
            'system'     => $system,
            'messages'   => $msgs,
            'temperature'=> $temp,
        ];

        $body = $this->curlPost('https://api.anthropic.com/v1/messages', $payload, [
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
            'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);

        $text = '';
        foreach (($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') $text .= $block['text'];
        }
        if (empty($text)) {
            $err = $data['error']['message'] ?? 'Keine Antwort von Claude';
            throw new \RuntimeException('Claude: ' . $err);
        }

        $tokens = ($data['usage']['input_tokens'] ?? 0) + ($data['usage']['output_tokens'] ?? 0);

        return [
            'content'     => $text,
            'model'       => $data['model'] ?? $model,
            'tokens_used' => $tokens,
        ];
    }

    /* ── OpenAI ──────────────────────────────────────────────── */

    private function callOpenAI(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $msgs = [['role' => 'system', 'content' => $system]];
        foreach ($messages as $m) {
            $msgs[] = ['role' => $m['role'], 'content' => $m['content']];
        }

        $payload = [
            'model'       => $model,
            'messages'    => $msgs,
            'max_tokens'  => $max,
            'temperature' => $temp,
        ];

        $body = $this->curlPost('https://api.openai.com/v1/chat/completions', $payload, [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);

        $text = $data['choices'][0]['message']['content'] ?? '';
        if (empty($text)) {
            $err = $data['error']['message'] ?? 'Keine Antwort von OpenAI';
            throw new \RuntimeException('OpenAI: ' . $err);
        }

        $tokens = ($data['usage']['prompt_tokens'] ?? 0) + ($data['usage']['completion_tokens'] ?? 0);

        return [
            'content'     => $text,
            'model'       => $data['model'] ?? $model,
            'tokens_used' => $tokens,
        ];
    }

    /* ── HTTP Helper ─────────────────────────────────────────── */

    private function curlPost(string $url, array $payload, array $headers = []): string
    {
        if (empty($headers)) {
            $headers = ['Content-Type: application/json'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 90,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($body === false) throw new \RuntimeException('cURL: ' . $err);
        if ($code >= 500) throw new \RuntimeException('API HTTP ' . $code);

        return $body;
    }

    /* ── Chat History ────────────────────────────────────────── */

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

    /* ── Save Message ────────────────────────────────────────── */

    public function saveMessage(int $wid, int $userId, string $agentKey, string $role, string $content, int $tokens = 0, string $model = ''): void
    {
        $this->db->insert(
            "INSERT INTO chat_messages (webapp_id, user_id, agent_key, role, content, tokens_used, model, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, $userId, $agentKey, $role, $content, $tokens, $model]
        );
    }
}

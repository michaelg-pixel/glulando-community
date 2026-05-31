<?php
/**
 * Leadtabo — KI-Wrapper (Claude)
 * Path: public/leadtabo/lib/claude.php
 *
 * Schlanker KI-Client mit GLOBALEM API-Key aus .env (kein Tenant-Key-
 * System wie Glulandos AiService). Default: Claude Haiku (günstig),
 * optional Sonnet. Fallback auf Gemini, falls Claude-Key fehlt.
 *
 * .env (einer reicht):
 *   ANTHROPIC_API_KEY=sk-ant-...    (bevorzugt)
 *   CLAUDE_API_KEY=sk-ant-...       (Alias)
 *   GEMINI_API_KEY=...              (Fallback)
 *
 * Nutzung:
 *   require __DIR__ . '/lib/claude.php';
 *   $r = Leadtabo\Ai::chat('System-Prompt', [['role'=>'user','content'=>'Hi']]);
 *   echo $r['content'];   // string
 *
 * Version: 1.0
 */

namespace Leadtabo;

require_once __DIR__ . '/db.php';

if (!class_exists('Leadtabo\\Ai')) {

final class Ai
{
    public const MODEL_FAST  = 'claude-haiku-4-5-20251001';
    public const MODEL_SMART = 'claude-sonnet-4-5';

    private const ANTHROPIC_URL = 'https://api.anthropic.com/v1/messages';
    private const GEMINI_URL     = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** Liest den ersten gesetzten Env-Wert aus einer Liste. */
    private static function env(array $names): ?string
    {
        foreach ($names as $n) {
            $v = getenv($n);
            if ($v !== false && $v !== '') {
                return $v;
            }
        }
        return null;
    }

    public static function hasKey(): bool
    {
        return self::env(['ANTHROPIC_API_KEY', 'CLAUDE_API_KEY', 'GEMINI_API_KEY']) !== null;
    }

    /**
     * Haupt-Methode. Gibt ['content'=>string, 'model'=>string, 'tokens'=>int]
     * zurück oder wirft RuntimeException.
     *
     * @param string $system   System-Prompt
     * @param array  $messages [['role'=>'user'|'assistant','content'=>'...'], ...]
     */
    public static function chat(
        string $system,
        array $messages,
        string $model = self::MODEL_FAST,
        float $temp = 0.6,
        int $maxTokens = 1200
    ): array {
        $claudeKey = self::env(['ANTHROPIC_API_KEY', 'CLAUDE_API_KEY']);
        $geminiKey = self::env(['GEMINI_API_KEY']);

        $lastError = '';

        // 1) Claude (bevorzugt)
        if ($claudeKey) {
            try {
                return self::callClaude($system, $messages, $model, $claudeKey, $temp, $maxTokens);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                error_log('[Leadtabo Ai] Claude failed: ' . $lastError);
            }
        }

        // 2) Gemini-Fallback
        if ($geminiKey) {
            try {
                return self::callGemini($system, $messages, 'gemini-2.5-flash', $geminiKey, $temp, $maxTokens);
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                error_log('[Leadtabo Ai] Gemini failed: ' . $lastError);
            }
        }

        throw new \RuntimeException($claudeKey || $geminiKey
            ? 'KI nicht erreichbar: ' . $lastError
            : 'Kein KI-API-Key in .env konfiguriert.');
    }

    private static function callClaude(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $payload = [
            'model'       => $model,
            'max_tokens'  => $max,
            'system'      => $system,
            'messages'    => array_map(fn($m) => ['role' => $m['role'], 'content' => $m['content']], $messages),
            'temperature' => $temp,
        ];
        $body = self::curlPost(self::ANTHROPIC_URL, $payload, [
            'x-api-key: ' . $key,
            'anthropic-version: 2023-06-01',
            'Content-Type: application/json',
        ]);
        $data = json_decode($body, true);
        $text = '';
        foreach (($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text .= $block['text'];
            }
        }
        if ($text === '') {
            throw new \RuntimeException('Claude: ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usage']['input_tokens'] ?? 0) + ($data['usage']['output_tokens'] ?? 0);
        return ['content' => trim($text), 'model' => $data['model'] ?? $model, 'tokens' => $tokens];
    }

    private static function callGemini(string $system, array $messages, string $model, string $key, float $temp, int $max): array
    {
        $contents = [];
        foreach ($messages as $m) {
            $role = ($m['role'] === 'assistant') ? 'model' : 'user';
            $contents[] = ['role' => $role, 'parts' => [['text' => $m['content']]]];
        }
        $genConfig = ['temperature' => $temp, 'maxOutputTokens' => $max];
        if (str_starts_with($model, 'gemini-2.5')) {
            $genConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents'          => $contents,
            'generationConfig'  => $genConfig,
        ];
        $url = self::GEMINI_URL . $model . ':generateContent?key=' . $key;
        $body = self::curlPost($url, $payload);
        $data = json_decode($body, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if ($text === '') {
            throw new \RuntimeException('Gemini: ' . ($data['error']['message'] ?? 'Keine Antwort'));
        }
        $tokens = ($data['usageMetadata']['promptTokenCount'] ?? 0)
                + ($data['usageMetadata']['candidatesTokenCount'] ?? 0);
        return ['content' => trim($text), 'model' => $model, 'tokens' => $tokens];
    }

    private static function curlPost(string $url, array $payload, array $headers = []): string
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
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) {
            throw new \RuntimeException('cURL: ' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('API HTTP ' . $code . ': ' . substr((string)$body, 0, 200));
        }
        return (string)$body;
    }

    /**
     * Token-Verbrauch pro Tenant protokollieren (für Usage-Tracking/Limits).
     * Best effort — wirft nie.
     */
    public static function logUsage(int $tenantId, int $tokens, string $purpose, string $model): void
    {
        try {
            Db::audit('ai.usage', [
                'tokens'  => $tokens,
                'purpose' => $purpose,
                'model'   => $model,
            ], $tenantId);
        } catch (\Throwable $e) {
            error_log('[Leadtabo Ai] logUsage: ' . $e->getMessage());
        }
    }
}

} // class_exists guard

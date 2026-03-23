<?php
/**
 * glulando.de — Vision Analysis Service v1.0
 * Dual-Provider Bild-Analyse: Gemini -> OpenAI Fallback.
 * Wenn Gemini fehlschlaegt (Quota, Fehler), wird automatisch OpenAI GPT-4o genutzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class VisionAnalysisService
{
    private Database $db;
    private const TIMEOUT = 60;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Bild analysieren — versucht Gemini, dann OpenAI Fallback.
     * @return array{text: string, model: string, tokens: int}
     * @throws \RuntimeException wenn beide Provider fehlschlagen
     */
    public function analyze(int $wid, string $base64, string $mediaType, string $message, string $systemPrompt): array
    {
        $errors = [];

        // 1. Gemini versuchen
        $geminiKey = $this->resolveKey($wid, 'gemini');
        if ($geminiKey) {
            try {
                $result = $this->callGemini($geminiKey, $base64, $mediaType, $message, $systemPrompt);
                if ($result) return $result;
            } catch (\Throwable $e) {
                $errors[] = 'Gemini: ' . $e->getMessage();
                error_log("[Vision] Gemini failed for wid={$wid}: " . $e->getMessage());
            }
        } else {
            $errors[] = 'Gemini: Kein API-Key';
        }

        // 2. OpenAI Fallback
        $openaiKey = $this->resolveKey($wid, 'openai');
        if ($openaiKey) {
            try {
                $result = $this->callOpenAI($openaiKey, $base64, $mediaType, $message, $systemPrompt);
                if ($result) return $result;
            } catch (\Throwable $e) {
                $errors[] = 'OpenAI: ' . $e->getMessage();
                error_log("[Vision] OpenAI failed for wid={$wid}: " . $e->getMessage());
            }
        } else {
            $errors[] = 'OpenAI: Kein API-Key';
        }

        throw new \RuntimeException('Bild-Analyse fehlgeschlagen: ' . implode(' | ', $errors));
    }

    /**
     * Gemini Vision API Call.
     */
    private function callGemini(string $apiKey, string $base64, string $mediaType, string $message, string $systemPrompt): ?array
    {
        $payload = [
            'systemInstruction' => ['parts' => [['text' => $systemPrompt]]],
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['text' => $message],
                    ['inline_data' => ['mime_type' => $mediaType, 'data' => $base64]],
                ],
            ]],
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 1500],
        ];

        $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}";

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
        ]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($httpCode >= 400) {
            $d = json_decode($body, true);
            $errMsg = $d['error']['message'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException($errMsg);
        }

        $decoded = json_decode($body, true);
        $text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!$text) return null;

        $tokens = ($decoded['usageMetadata']['promptTokenCount'] ?? 0)
                + ($decoded['usageMetadata']['candidatesTokenCount'] ?? 0);

        return ['text' => $text, 'model' => 'gemini-2.0-flash', 'tokens' => $tokens];
    }

    /**
     * OpenAI GPT-4o Vision API Call.
     */
    private function callOpenAI(string $apiKey, string $base64, string $mediaType, string $message, string $systemPrompt): ?array
    {
        $payload = [
            'model'      => 'gpt-4o-mini',
            'max_tokens' => 1500,
            'messages'   => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => $message],
                    ['type' => 'image_url', 'image_url' => [
                        'url'    => "data:{$mediaType};base64,{$base64}",
                        'detail' => 'high',
                    ]],
                ]],
            ],
        ];

        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
        ]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($httpCode >= 400) {
            $d = json_decode($body, true);
            $errMsg = $d['error']['message'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException($errMsg);
        }

        $decoded = json_decode($body, true);
        $text    = $decoded['choices'][0]['message']['content'] ?? null;
        if (!$text) return null;

        $tokens = ($decoded['usage']['prompt_tokens'] ?? 0)
                + ($decoded['usage']['completion_tokens'] ?? 0);

        return ['text' => $text, 'model' => 'gpt-4o-mini', 'tokens' => $tokens];
    }

    /**
     * API-Key fuer Provider aus webapp_api_integrations laden.
     */
    private function resolveKey(int $wid, string $providerSlug): ?string
    {
        try {
            $row = $this->db->queryOne(
                "SELECT wai.api_key_enc
                 FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1
                 LIMIT 1",
                [$wid, $providerSlug]
            );
            if ($row && !empty($row->api_key_enc)) {
                return EncryptionService::getInstance()->decryptSafe($row->api_key_enc);
            }
        } catch (\Throwable $e) {
            error_log("[Vision] Key resolve failed for {$providerSlug}: " . $e->getMessage());
        }

        // Fallback: .env
        $envKey = match ($providerSlug) {
            'gemini' => 'GEMINI_API_KEY',
            'openai' => 'OPENAI_API_KEY',
            default  => null,
        };
        return $envKey ? (getenv($envKey) ?: null) : null;
    }
}

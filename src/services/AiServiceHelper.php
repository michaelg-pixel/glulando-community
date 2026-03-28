<?php
/**
 * AiServiceHelper v1.0
 * Statischer Wrapper fuer einfache KI-Aufrufe.
 * Wird von ContentSelfReviewer, ContentPreviewService etc. genutzt.
 */

namespace Glulando\Services;

class AiServiceHelper
{
    /**
     * Einfacher KI-Aufruf mit System + User Prompt.
     * Nutzt AiService intern mit robustem Fallback.
     */
    public static function callRaw(int $webappId, string $system, string $user, float $temp = 0.7, int $maxTokens = 4000): array
    {
        try {
            $ai = new AiService();
            $model = $ai->resolveModel($webappId, 'content');
            $messages = [['role' => 'user', 'content' => $user]];
            $result = $ai->chat($system, $messages, $model, $webappId, $temp, $maxTokens);
            return ['success' => true, 'content' => $result['content'] ?? '', 'model' => $result['model'] ?? $model];
        } catch (\Throwable $e) {
            return ['success' => false, 'content' => '', 'error' => $e->getMessage()];
        }
    }

    /**
     * KI-Aufruf mit JSON-Antwort — parsed automatisch.
     */
    public static function callJson(int $webappId, string $system, string $user, float $temp = 0.7): ?array
    {
        $result = self::callRaw($webappId, $system, $user, $temp, 8000);
        if (!$result['success'] || empty($result['content'])) return null;
        return self::parseJson($result['content']);
    }

    /**
     * Robustes JSON-Parsing (Markdown-Fences entfernen etc.)
     */
    public static function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) {
            $parsed = json_decode($m[0], true);
        }
        return $parsed;
    }
}

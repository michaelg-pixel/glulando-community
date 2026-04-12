<?php
/**
 * glulando.de — Gemini YouTube Helper
 * Zentrale YouTube-Transkription via Gemini mit Model-Fallback.
 * Wird von RagService + VideoExtractorService genutzt.
 *
 * Modell-Reihenfolge: gemini-2.5-flash > gemini-2.0-flash-001 > gemini-1.5-flash
 */

namespace Glulando\Services;

class GeminiYouTubeHelper
{
    /** Modelle in Prioritaetsreihenfolge */
    private const MODELS = [
        'gemini-2.5-flash',
        'gemini-2.0-flash-001',
        'gemini-1.5-flash',
    ];

    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /**
     * YouTube-Video transkribieren via Gemini (mit Model-Fallback)
     * @return string Transkript-Text
     * @throws \RuntimeException bei Fehler
     */
    public static function transcribe(string $youtubeUrl, int $webappId): string
    {
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException('GEMINI_API_KEY fehlt - bitte unter Integrationen konfigurieren');
        }

        $lastError = '';

        foreach (self::MODELS as $model) {
            try {
                $text = self::callGemini($geminiKey, $model, $youtubeUrl);
                if (!empty(trim($text))) {
                    error_log("GeminiYouTubeHelper: Erfolg mit Modell '{$model}' fuer {$youtubeUrl}");
                    return $text;
                }
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
                error_log("GeminiYouTubeHelper: Modell '{$model}' fehlgeschlagen: {$lastError}");

                // Bei 404 (Modell nicht verfuegbar) → naechstes versuchen
                if (str_contains($lastError, '404') || str_contains($lastError, 'not found')) {
                    continue;
                }
                // Bei anderen Fehlern (429 Rate-Limit, 500 Server) → abbrechen
                throw $e;
            }
        }

        throw new \RuntimeException("Alle Gemini-Modelle fehlgeschlagen. Letzter Fehler: {$lastError}");
    }

    /**
     * Einzelner Gemini API-Call mit file_data fuer YouTube
     */
    private static function callGemini(string $apiKey, string $model, string $youtubeUrl): string
    {
        $apiUrl = self::BASE_URL . "{$model}:generateContent?key={$apiKey}";

        // YouTube-URL als file_data (native Verarbeitung)
        $payload = [
            'contents' => [[
                'parts' => [
                    ['text' => "Analysiere dieses YouTube-Video und erstelle ein vollstaendiges Transkript auf Deutsch. Extrahiere ALLES Gesprochene. Strukturiere in Absaetze. Am Ende: 5 Kernaussagen."],
                    ['file_data' => [
                        'file_uri'  => $youtubeUrl,
                        'mime_type' => 'video/mp4',
                    ]],
                ],
            ]],
            'generationConfig' => [
                'temperature'     => 0.1,
                'maxOutputTokens' => 8192,
            ],
        ];

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 180,
        ]);
        $result   = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            throw new \RuntimeException("Gemini cURL ({$model}): {$curlErr}");
        }

        if ($httpCode >= 400) {
            $body = json_decode($result, true);
            $msg  = $body['error']['message'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException("Gemini {$model}: {$msg} (HTTP {$httpCode})");
        }

        $data = json_decode($result, true);
        return $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    }
}

<?php
/**
 * glulando.de — Gemini YouTube Helper
 * Strategy 1: YouTube Captions API (schnell, kostenlos)
 * Strategy 2: Gemini Text-Prompt mit Multi-Model-Fallback + Retry
 *
 * BUGFIX 14.04.2026: file_data + mime_type video/mp4 fuer YouTube-URLs ungueltig
 * BUGFIX 21.04.2026: gemini-1.5-flash abgeschaltet (404), Umstieg auf gemini-2.5-flash.
 * BUGFIX 22.04.2026: Fallback auch bei 503/429/overloaded, nicht nur 404.
 *                    + 1 Retry pro Model mit 2s Backoff bei transient Errors.
 */

namespace Glulando\Services;

class GeminiYouTubeHelper
{
    private const MODELS = [
        'gemini-2.5-flash',
        'gemini-2.5-flash-lite',
        'gemini-flash-latest',
        'gemini-2.0-flash',
    ];

    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

    /** Errors bei denen auf naechstes Modell gewechselt wird */
    private const TRANSIENT_ERRORS = [
        '404', 'not found',
        '429', 'rate limit', 'quota', 'resource_exhausted',
        '500', '502', '503', '504',
        'overloaded', 'unavailable', 'high demand', 'try again',
        'timeout', 'timed out',
    ];

    /**
     * YouTube-Video transkribieren
     * @throws \RuntimeException
     */
    public static function transcribe(string $youtubeUrl, int $webappId): string
    {
        $videoId = self::extractVideoId($youtubeUrl);

        // Strategy 1: YouTube Captions (kostenlos, kein Timeout-Risiko)
        if ($videoId) {
            $captions = self::fetchYouTubeCaptions($videoId);
            if (!empty(trim($captions))) {
                error_log("GeminiYouTubeHelper: Captions via YouTube ({$videoId})");
                return $captions;
            }
        }

        // Strategy 2: Gemini mit Text-Prompt + Multi-Model-Fallback
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException('GEMINI_API_KEY fehlt und YouTube-Captions nicht verfuegbar');
        }

        $lastError = '';
        foreach (self::MODELS as $model) {
            // Je Model bis zu 2 Versuche (1 Retry bei transient Error)
            for ($attempt = 1; $attempt <= 2; $attempt++) {
                try {
                    $text = self::callGemini($geminiKey, $model, $youtubeUrl);
                    if (!empty(trim($text))) {
                        error_log("GeminiYouTubeHelper: Erfolg '{$model}' (Versuch {$attempt})");
                        return $text;
                    }
                } catch (\RuntimeException $e) {
                    $lastError = $e->getMessage();
                    $isTransient = self::isTransientError($lastError);
                    error_log("GeminiYouTubeHelper: '{$model}' V{$attempt} fehl: {$lastError}");

                    if (!$isTransient) {
                        // Permanenter Fehler (z.B. Auth / Validation) → hart abbrechen
                        throw $e;
                    }
                    if ($attempt === 1) {
                        sleep(2); // kurzer Backoff vor Retry
                        continue;
                    }
                    // Nach 2. Versuch → naechstes Modell
                    break;
                }
            }
        }

        throw new \RuntimeException(
            "YouTube-Transkription fehlgeschlagen (alle Modelle ueberlastet). "
            . "Bitte in 1-2 Minuten erneut versuchen. Letzter Fehler: {$lastError}"
        );
    }

    private static function isTransientError(string $msg): bool
    {
        $lower = strtolower($msg);
        foreach (self::TRANSIENT_ERRORS as $needle) {
            if (str_contains($lower, $needle)) return true;
        }
        return false;
    }

    // ─── Strategy 1: YouTube Captions ────────────────────────────────────────

    private static function extractVideoId(string $url): string
    {
        if (preg_match('/(?:v=|youtu\.be\/|embed\/|shorts\/)([a-zA-Z0-9_-]{11})/', $url, $m)) {
            return $m[1];
        }
        return '';
    }

    private static function fetchYouTubeCaptions(string $videoId): string
    {
        $ch = curl_init("https://www.youtube.com/watch?v={$videoId}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => ['Accept-Language: de-DE,de;q=0.9,en;q=0.8'],
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        if (empty($html)) return '';
        if (!preg_match('/"captionTracks":(\[.*?\])/s', $html, $m)) return '';

        $tracks = json_decode($m[1], true);
        if (empty($tracks)) return '';

        $captionUrl = '';
        foreach (['de', 'en'] as $prefLang) {
            foreach ($tracks as $track) {
                if (($track['languageCode'] ?? '') === $prefLang && !empty($track['baseUrl'])) {
                    $captionUrl = $track['baseUrl'];
                    break 2;
                }
            }
        }
        if (empty($captionUrl)) {
            $captionUrl = $tracks[0]['baseUrl'] ?? '';
        }
        if (empty($captionUrl)) return '';

        $ch = curl_init($captionUrl . '&fmt=json3');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_USERAGENT      => 'Mozilla/5.0',
        ]);
        $captionJson = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($captionJson, true);
        if (empty($data['events'])) return '';

        $text = '';
        foreach ($data['events'] as $event) {
            if (empty($event['segs'])) continue;
            foreach ($event['segs'] as $seg) {
                $t = $seg['utf8'] ?? '';
                if ($t === "\n") $t = ' ';
                $text .= $t;
            }
            $text .= ' ';
        }

        $cleaned = trim(preg_replace('/\s+/', ' ', $text));
        return strlen($cleaned) > 100 ? $cleaned : '';
    }

    // ─── Strategy 2: Gemini Text-Prompt ──────────────────────────────────────

    private static function callGemini(string $apiKey, string $model, string $youtubeUrl): string
    {
        $apiUrl = self::BASE_URL . "{$model}:generateContent?key={$apiKey}";

        $payload = [
            'contents' => [[
                'parts' => [[
                    'text' => "Analysiere dieses YouTube-Video und erstelle ein vollstaendiges Transkript auf Deutsch.\nURL: {$youtubeUrl}\n\nExtrahiere ALLES Gesprochene, strukturiere in Absaetze. Am Ende: 5 Kernaussagen.",
                ]],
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
            CURLOPT_TIMEOUT        => 60,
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
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty(trim($text))) {
            throw new \RuntimeException("Gemini {$model}: Leere Antwort");
        }
        return $text;
    }
}

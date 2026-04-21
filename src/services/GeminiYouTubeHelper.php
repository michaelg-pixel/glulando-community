<?php
/**
 * glulando.de — Gemini YouTube Helper
 * Strategy 1: YouTube Captions API (schnell, kostenlos)
 * Strategy 2: Gemini Text-Prompt (kein file_data - war Ursache des 180s-Timeouts)
 *
 * BUGFIX 14.04.2026: file_data + mime_type video/mp4 fuer YouTube-URLs ungueltig
 * BUGFIX 21.04.2026: gemini-1.5-flash ist abgeschaltet (404), gemini-2.0-flash-001
 *                    nur noch Bestandskunden. Umstieg auf gemini-2.5-flash.
 */

namespace Glulando\Services;

class GeminiYouTubeHelper
{
    private const MODELS = [
        'gemini-2.5-flash',
        'gemini-2.5-flash-lite',
        'gemini-flash-latest',
    ];

    private const BASE_URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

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

        // Strategy 2: Gemini mit Text-Prompt
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException('GEMINI_API_KEY fehlt und YouTube-Captions nicht verfuegbar');
        }

        $lastError = '';
        foreach (self::MODELS as $model) {
            try {
                $text = self::callGemini($geminiKey, $model, $youtubeUrl);
                if (!empty(trim($text))) {
                    error_log("GeminiYouTubeHelper: Gemini-Erfolg mit '{$model}'");
                    return $text;
                }
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
                error_log("GeminiYouTubeHelper: '{$model}' fehlgeschlagen: {$lastError}");
                if (str_contains($lastError, '404') || str_contains($lastError, 'not found')) {
                    continue;
                }
                throw $e;
            }
        }

        throw new \RuntimeException("YouTube-Transkription fehlgeschlagen: {$lastError}");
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
        // 1. Video-Seite laden (captionTracks auslesen)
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

        // Bevorzuge: de → de-* → en → erste verfuegbare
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

        // 2. Caption-Daten laden (JSON3-Format)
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

        // 3. Text extrahieren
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

        // WICHTIG: URL als Text-Prompt (nicht als file_data) - verhindert Timeout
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
            CURLOPT_TIMEOUT        => 60,  // 60s reicht - kein Video-Download mehr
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

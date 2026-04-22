<?php
/**
 * glulando.de — Gemini YouTube Helper
 * Strategy 1: YouTube Captions API (schnell, kostenlos, exakt)
 * Strategy 2: Gemini file_data mit YouTube-URL (echte Videoanalyse, langsamer)
 *
 * BUGFIX 14.04.2026: file_data + mime_type video/mp4 fuer YouTube-URLs ungueltig
 * BUGFIX 21.04.2026: gemini-1.5-flash abgeschaltet → gemini-2.5-flash
 * BUGFIX 22.04.2026a: Fallback auch bei 503/429/overloaded + 1 Retry pro Modell
 * BUGFIX 22.04.2026b: KRITISCH - Text-Prompt mit nur URL verursachte Halluzination
 *                     (Gemini kann Video nicht sehen, erfindet Inhalt).
 *                     Zurueck auf file_data/file_uri (ohne mime_type fuer YouTube),
 *                     Timeout auf 300s fuer echte Videoanalyse.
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

        // Strategy 1: YouTube Captions (kostenlos, exakt, kein Halluzinations-Risiko)
        if ($videoId) {
            $captions = self::fetchYouTubeCaptions($videoId);
            if (!empty(trim($captions))) {
                error_log("GeminiYouTubeHelper: Captions via YouTube ({$videoId})");
                return $captions;
            }
            error_log("GeminiYouTubeHelper: Keine Captions fuer {$videoId} → Gemini file_data");
        }

        // Strategy 2: Gemini mit file_data (echte Videoanalyse)
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException('GEMINI_API_KEY fehlt und YouTube-Captions nicht verfuegbar');
        }

        $lastError = '';
        foreach (self::MODELS as $model) {
            try {
                $text = self::callGeminiWithVideo($geminiKey, $model, $youtubeUrl);
                if (!empty(trim($text))) {
                    error_log("GeminiYouTubeHelper: Gemini-Video-Analyse mit '{$model}' erfolgreich");
                    return $text;
                }
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
                $isTransient = self::isTransientError($lastError);
                error_log("GeminiYouTubeHelper: '{$model}' fehl: {$lastError}");

                if (!$isTransient) {
                    throw $e;
                }
                // Bei transient → direkt zum naechsten Modell (kein Retry, da file_data teuer)
                continue;
            }
        }

        throw new \RuntimeException(
            "YouTube-Transkription fehlgeschlagen. Video hat keine Untertitel und alle Gemini-Modelle "
            . "sind aktuell ueberlastet. Bitte in 2-5 Minuten erneut versuchen. Letzter Fehler: {$lastError}"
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

    // ─── Strategy 2: Gemini file_data (echte Videoanalyse) ───────────────────

    private static function callGeminiWithVideo(string $apiKey, string $model, string $youtubeUrl): string
    {
        $apiUrl = self::BASE_URL . "{$model}:generateContent?key={$apiKey}";

        // YouTube-URL normalisieren (Tracking-Parameter wie ?si= entfernen → nur v=)
        $cleanUrl = self::normalizeYouTubeUrl($youtubeUrl);

        // KORREKT: file_data mit file_uri (KEIN mime_type fuer YouTube - wird automatisch erkannt)
        // Die URL-als-Text-Variante verursachte Halluzinationen, weil Gemini das Video
        // gar nicht sehen konnte und stattdessen plausiblen Inhalt erfand.
        $payload = [
            'contents' => [[
                'parts' => [
                    ['file_data' => ['file_uri' => $cleanUrl]],
                    ['text' => "Transkribiere dieses Video vollstaendig auf Deutsch. "
                            . "Extrahiere ALLES Gesprochene wortgetreu, strukturiere in Absaetze. "
                            . "Starte mit dem tatsaechlichen Titel des Videos als Headline. "
                            . "Am Ende: 5 Kernaussagen als Bulletpoints. "
                            . "WICHTIG: Erfinde nichts - nur was wirklich im Video gesagt wird."],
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
            CURLOPT_TIMEOUT        => 300, // 5 Min: Gemini laedt + analysiert das Video
            CURLOPT_CONNECTTIMEOUT => 15,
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

        // Safety: Wenn Gemini blockiert oder leer liefert → als Fehler behandeln
        $finishReason = $data['candidates'][0]['finishReason'] ?? '';
        if (empty(trim($text)) || in_array($finishReason, ['SAFETY', 'RECITATION', 'OTHER'], true)) {
            throw new \RuntimeException("Gemini {$model}: Leere/blockierte Antwort (reason: {$finishReason})");
        }

        return $text;
    }

    private static function normalizeYouTubeUrl(string $url): string
    {
        $videoId = self::extractVideoId($url);
        return $videoId ? "https://www.youtube.com/watch?v={$videoId}" : $url;
    }
}

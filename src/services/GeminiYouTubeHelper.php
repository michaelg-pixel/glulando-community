<?php
/**
 * glulando.de — Gemini YouTube Helper
 * Strategy 1: YouTube Captions API (schnell, kostenlos, exakt)
 * Strategy 2: Gemini file_data mit Halluzinations-Schutz (oEmbed-Validierung)
 *
 * BUGFIX 22.04.2026c: KRITISCH - Gemini halluzinierte Videoinhalte auch bei file_data.
 *                     Neu: oEmbed-API holt ECHTEN Titel+Uploader → Gemini-Output
 *                     wird gegen diese Wahrheit validiert. Bei Mismatch → Fehler
 *                     statt gefaelschtes Transkript im RAG.
 * BUGFIX 19.07.2026:  Lange Videos sprengten 1M-Token-Limit (HTTP 400).
 *                     Neu: video_metadata.fps=0.2 + MEDIA_RESOLUTION_LOW
 *                     (~40 Tokens/Sek statt ~300 → Videos bis ~6h moeglich).
 *                     Opt-out/Token-Limit werfen jetzt hilfreiche Meldung
 *                     mit Manuell-Import-Hinweis.
 * BUGFIX 22.07.2026:  gemini-2.0-flash abgekuendigt ("no longer available").
 *                     Aus MODELS entfernt; aktuelle 2.5er + latest-Alias.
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
    private const TRANSIENT_ERRORS = [
        '429','rate limit','quota','resource_exhausted',
        '500','502','503','504','overloaded','unavailable','high demand',
        'try again','timeout','timed out',
    ];

    /**
     * Gibt ein Objekt zurueck mit: title, uploader, transcript
     * @throws \RuntimeException
     */
    public static function transcribe(string $youtubeUrl, int $webappId): string
    {
        $videoId = self::extractVideoId($youtubeUrl);
        if (!$videoId) {
            throw new \RuntimeException('Ungueltige YouTube-URL (keine Video-ID erkennbar)');
        }

        // ECHTE Video-Meta holen (Titel + Uploader via oEmbed, kein API-Key noetig)
        $meta = self::fetchVideoMeta($videoId);

        // Strategy 1: YouTube Captions
        $captions = self::fetchYouTubeCaptions($videoId);
        if (!empty(trim($captions)) && strlen($captions) >= 200) {
            error_log("GeminiYouTubeHelper: Captions OK ({$videoId}, " . strlen($captions) . " Zeichen)");
            return self::formatOutput($meta, $captions);
        }

        // Strategy 2: Gemini file_data (mit Halluzinations-Schutz)
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) {
            throw new \RuntimeException(self::noCaptionsMessage($meta));
        }

        $lastError = '';
        foreach (self::MODELS as $model) {
            try {
                $text = self::callGeminiWithVideo($geminiKey, $model, $videoId, $meta);
                // HALLUZINATIONS-CHECK gegen echten Titel
                if (self::isHallucination($text, $meta)) {
                    throw new \RuntimeException(
                        "Gemini {$model} hat halluziniert (Titel-Mismatch mit oEmbed)"
                    );
                }
                error_log("GeminiYouTubeHelper: Gemini '{$model}' validiert OK");
                return self::formatOutput($meta, $text);
            } catch (\RuntimeException $e) {
                $lastError = $e->getMessage();
                error_log("GeminiYouTubeHelper: '{$model}' fehl: {$lastError}");
                // Opt-out & Token-Limit: bei allen Modellen identisch → sofort mit Hinweis abbrechen
                if (str_contains($lastError, 'Opt-out-Signal') || self::isTokenLimitError($lastError)) {
                    throw new \RuntimeException(self::noCaptionsMessage($meta) . " ({$lastError})");
                }
                if (!self::isTransientError($lastError) && !str_contains($lastError, 'halluziniert')) {
                    throw $e;
                }
                continue;
            }
        }

        throw new \RuntimeException(self::noCaptionsMessage($meta) . " (Gemini: {$lastError})");
    }

    private static function formatOutput(array $meta, string $body): string
    {
        $header = "Titel: {$meta['title']}\nKanal: {$meta['uploader']}\n\n";
        return $header . trim($body);
    }

    private static function noCaptionsMessage(array $meta): string
    {
        return "Video '{$meta['title']}' konnte nicht automatisch transkribiert werden. "
             . "Bitte Transkript manuell im RAG als 'Text' importieren "
             . "(z.B. via YouTube Studio → Untertitel exportieren, oder "
             . "Audiospur herunterladen + Whisper-Transkription).";
    }

    private static function isTokenLimitError(string $msg): bool
    {
        $lower = strtolower($msg);
        return str_contains($lower, 'exceeds the maximum number of tokens')
            || str_contains($lower, 'input token count exceeds');
    }

    private static function isTransientError(string $msg): bool
    {
        $lower = strtolower($msg);
        foreach (self::TRANSIENT_ERRORS as $needle) {
            if (str_contains($lower, $needle)) return true;
        }
        return false;
    }

    // ─── oEmbed: ECHTER Titel + Uploader ────────────────────────────────────

    private static function fetchVideoMeta(string $videoId): array
    {
        $url = "https://www.youtube.com/oembed?url=https://www.youtube.com/watch?v={$videoId}&format=json";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $json = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http !== 200 || empty($json)) {
            throw new \RuntimeException("Video nicht oeffentlich zugaenglich oder existiert nicht (oEmbed HTTP {$http})");
        }
        $data = json_decode($json, true);
        return [
            'title'    => trim($data['title'] ?? 'Unbekanntes Video'),
            'uploader' => trim($data['author_name'] ?? 'Unbekannter Kanal'),
        ];
    }

    // ─── Halluzinations-Detektor ────────────────────────────────────────────

    private static function isHallucination(string $geminiOutput, array $meta): bool
    {
        if (empty(trim($geminiOutput)) || strlen($geminiOutput) < 100) return true;

        // Normalisiere fuer Fuzzy-Match
        $haystack = mb_strtolower($geminiOutput);
        $realTitle = mb_strtolower($meta['title']);
        $realUploader = mb_strtolower($meta['uploader']);

        // Extrahiere Kernwoerter aus echtem Titel (>=4 Zeichen, keine Stopwords)
        $stopwords = ['der','die','das','und','oder','aber','mit','von','zum','zur','ein','eine','eines','einer','sind','ist','ich','du','wir','sie','es','wie','was','wer','wo','the','and','for','with','that','this','are','you'];
        $titleWords = preg_split('/\s+/', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $realTitle));
        $keywords = [];
        foreach ($titleWords as $w) {
            $w = trim($w);
            if (mb_strlen($w) >= 4 && !in_array($w, $stopwords, true)) $keywords[] = $w;
        }
        if (count($keywords) < 2) return false; // Titel zu generisch, kein verlaesslicher Check moeglich

        // Wie viele Keywords tauchen in Gemini-Output auf?
        $hits = 0;
        foreach ($keywords as $kw) {
            if (str_contains($haystack, $kw)) $hits++;
        }
        $hitRate = $hits / count($keywords);

        // Zusaetzlicher Hint: Uploader-Name sollte erwaehnt werden (wenn nicht generisch)
        $uploaderHit = (mb_strlen($realUploader) >= 5 && str_contains($haystack, $realUploader));

        // Halluzination wenn weniger als 30% der Keywords UND Uploader nicht erwaehnt
        return ($hitRate < 0.3 && !$uploaderHit);
    }

    // ─── YouTube Captions ───────────────────────────────────────────────────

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

        // Bevorzuge de → en → erste verfuegbare (auch auto-generated / asr)
        $captionUrl = '';
        foreach (['de', 'en'] as $prefLang) {
            foreach ($tracks as $track) {
                if (str_starts_with(($track['languageCode'] ?? ''), $prefLang) && !empty($track['baseUrl'])) {
                    $captionUrl = $track['baseUrl'];
                    break 2;
                }
            }
        }
        if (empty($captionUrl)) $captionUrl = $tracks[0]['baseUrl'] ?? '';
        if (empty($captionUrl)) return '';

        $ch = curl_init($captionUrl . '&fmt=json3');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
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
        return trim(preg_replace('/\s+/', ' ', $text));
    }

    // ─── Gemini file_data (nur bei Captions-Fehlschlag) ─────────────────────

    private static function callGeminiWithVideo(string $apiKey, string $model, string $videoId, array $meta): string
    {
        $apiUrl = self::BASE_URL . "{$model}:generateContent?key={$apiKey}";
        $videoUrl = "https://www.youtube.com/watch?v={$videoId}";

        // Prompt enthaelt echten Titel als Grounding - Halluzinationen werden so erkennbar
        $prompt = "Du transkribierst ein YouTube-Video.\n"
                . "Bekannter Titel (Wahrheit): \"{$meta['title']}\"\n"
                . "Bekannter Kanal: \"{$meta['uploader']}\"\n\n"
                . "Aufgabe: Erstelle ein vollstaendiges wortgetreues Transkript auf Deutsch. "
                . "Strukturiere in Absaetze. Am Ende 5 Kernaussagen als Bulletpoints.\n"
                . "WICHTIG: Wenn du das Video nicht analysieren kannst, antworte EXAKT mit 'VIDEO_NICHT_VERFUEGBAR' "
                . "und erfinde NICHTS. Nur tatsaechlich gesagte Inhalte.";

        $payload = [
            'contents' => [[
                'parts' => [
                    [
                        // fps=0.2: Nur 1 Frame alle 5 Sek — Transkription braucht primaer Audio.
                        // Zusammen mit MEDIA_RESOLUTION_LOW: ~40 Tokens/Sek statt ~300
                        // → Videos bis ~6h passen ins 1M-Token-Limit.
                        'file_data'      => ['file_uri' => $videoUrl],
                        'video_metadata' => ['fps' => 0.2],
                    ],
                    ['text' => $prompt],
                ],
            ]],
            'generationConfig' => [
                'temperature'     => 0.1,
                'maxOutputTokens' => 8192,
                'mediaResolution' => 'MEDIA_RESOLUTION_LOW',
            ],
        ];

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 300,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $result   = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($curlErr) throw new \RuntimeException("Gemini cURL ({$model}): {$curlErr}");
        if ($httpCode >= 400) {
            $body = json_decode($result, true);
            $msg  = $body['error']['message'] ?? "HTTP {$httpCode}";
            throw new \RuntimeException("Gemini {$model}: {$msg} (HTTP {$httpCode})");
        }

        $data = json_decode($result, true);
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $finishReason = $data['candidates'][0]['finishReason'] ?? '';

        if (empty(trim($text)) || in_array($finishReason, ['SAFETY','RECITATION','OTHER'], true)) {
            throw new \RuntimeException("Gemini {$model}: Leer/blockiert (reason: {$finishReason})");
        }
        if (str_contains($text, 'VIDEO_NICHT_VERFUEGBAR')) {
            throw new \RuntimeException("Gemini {$model}: Konnte Video nicht analysieren (Opt-out-Signal)");
        }
        return $text;
    }
}

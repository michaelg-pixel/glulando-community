<?php
/**
 * glulando.de — Video Extractor Service
 * Erkennt eingebettete Videos in HTML-Seiten, lädt sie herunter
 * und transkribiert sie für die RAG-Wissensdatenbank.
 *
 * Unterstützt: YouTube, Vimeo, Wistia, Bunny.net, HTML5 <video>
 * Tools: yt-dlp, Whisper (OpenAI API), Gemini (für YouTube)
 */

namespace Glulando\Services;

class VideoExtractorService
{
    private const YT_DLP = '/usr/local/bin/yt-dlp';
    private const FFMPEG = '/usr/bin/ffmpeg';
    private const TEMP_DIR = '/tmp/glulando_video_extract';
    private const MAX_DURATION = 7200; // 2h max

    /**
     * Erkennt eingebettete Video-URLs aus HTML.
     * @return array [['url' => string, 'platform' => string], ...]
     */
    public function detectVideos(string $html, string $pageUrl = ''): array
    {
        $videos = [];
        $seen = [];

        // 1. YouTube (iframe, embed, data-attrs)
        $ytPatterns = [
            '/(?:youtube\.com\/embed|youtube-nocookie\.com\/embed)\/([a-zA-Z0-9_-]{11})/i',
            '/youtube\.com\/watch\?v=([a-zA-Z0-9_-]{11})/i',
            '/youtu\.be\/([a-zA-Z0-9_-]{11})/i',
            '/data-youtube-id=["\']([a-zA-Z0-9_-]{11})/i',
        ];
        foreach ($ytPatterns as $p) {
            if (preg_match_all($p, $html, $m)) {
                foreach ($m[1] as $id) {
                    $url = "https://www.youtube.com/watch?v={$id}";
                    if (!isset($seen[$id])) {
                        $videos[] = ['url' => $url, 'platform' => 'youtube'];
                        $seen[$id] = true;
                    }
                }
            }
        }

        // 2. Vimeo
        if (preg_match_all('/player\.vimeo\.com\/video\/(\d+)/i', $html, $m)) {
            foreach ($m[1] as $id) {
                if (!isset($seen["vimeo_{$id}"])) {
                    $videos[] = ['url' => "https://vimeo.com/{$id}", 'platform' => 'vimeo'];
                    $seen["vimeo_{$id}"] = true;
                }
            }
        }

        // 3. Wistia
        if (preg_match_all('/fast\.wistia\.(?:com|net)\/embed\/(?:iframe|medias)\/([a-z0-9]+)/i', $html, $m)) {
            foreach ($m[1] as $id) {
                if (!isset($seen["wistia_{$id}"])) {
                    $videos[] = ['url' => "https://fast.wistia.com/medias/{$id}", 'platform' => 'wistia'];
                    $seen["wistia_{$id}"] = true;
                }
            }
        }

        // 4. Bunny.net Stream
        if (preg_match_all('/iframe\.mediadelivery\.net\/(?:embed|play)\/(\d+)\/([a-f0-9-]+)/i', $html, $m)) {
            foreach ($m[2] as $i => $videoId) {
                $key = "bunny_{$videoId}";
                if (!isset($seen[$key])) {
                    $videos[] = [
                        'url' => "https://iframe.mediadelivery.net/play/{$m[1][$i]}/{$videoId}",
                        'platform' => 'bunny',
                    ];
                    $seen[$key] = true;
                }
            }
        }

        // 5. HTML5 <video> mit src (mp4/webm)
        if (preg_match_all('/<(?:video|source)[^>]+src=["\']([^"\']+\.(?:mp4|webm|m3u8)[^"\']*)/i', $html, $m)) {
            foreach ($m[1] as $src) {
                $absUrl = $this->resolveUrl($src, $pageUrl);
                $key = md5($absUrl);
                if (!isset($seen[$key])) {
                    $videos[] = ['url' => $absUrl, 'platform' => 'direct'];
                    $seen[$key] = true;
                }
            }
        }

        // 6. Open Graph / Meta video tags
        if (preg_match('/property=["\']og:video["\'][^>]+content=["\']([^"\']+)/i', $html, $m)) {
            $ogUrl = $m[1];
            $key = md5($ogUrl);
            if (!isset($seen[$key]) && filter_var($ogUrl, FILTER_VALIDATE_URL)) {
                $platform = $this->guessPlatform($ogUrl);
                $videos[] = ['url' => $ogUrl, 'platform' => $platform];
                $seen[$key] = true;
            }
        }

        return $videos;
    }

    /**
     * Lädt Audio von Video-URL herunter und transkribiert.
     * YouTube → Gemini (nativ), Andere → yt-dlp + Whisper.
     * @return string Transkript-Text
     */
    public function extractTranscript(string $videoUrl, string $platform, int $webappId): string
    {
        if ($platform === 'youtube') {
            return $this->transcribeWithGemini($videoUrl, $webappId);
        }

        return $this->downloadAndTranscribe($videoUrl, $webappId);
    }

    /**
     * YouTube via Gemini (nativ — kein Download nötig)
     */
    private function transcribeWithGemini(string $url, int $webappId): string
    {
        $geminiKey = IntegrationKeyHelper::getKey('gemini', $webappId);
        if (!$geminiKey) throw new \RuntimeException('GEMINI_API_KEY fehlt');

        $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$geminiKey}";
        $payload = [
            'contents' => [['parts' => [['text' =>
                "Analysiere dieses YouTube-Video und erstelle ein vollständiges Transkript auf Deutsch. " .
                "Extrahiere ALLES Gesprochene. Strukturiere in Absätze. Am Ende: 5 Kernaussagen.\n\n{$url}"
            ]]]],
            'generationConfig' => ['temperature' => 0.1, 'maxOutputTokens' => 8192],
        ];

        $result = $this->curlPost($apiUrl, $payload, 120);
        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (empty(trim($text))) throw new \RuntimeException('Gemini konnte das Video nicht verarbeiten.');
        return $text;
    }

    /**
     * Nicht-YouTube: yt-dlp Audio-Download → Whisper API Transkription
     */
    private function downloadAndTranscribe(string $videoUrl, int $webappId): string
    {
        if (!is_dir(self::TEMP_DIR)) mkdir(self::TEMP_DIR, 0755, true);
        $fileId = md5($videoUrl . time());
        $audioPath = self::TEMP_DIR . "/{$fileId}.mp3";

        try {
            // Audio extrahieren via yt-dlp
            $cmd = sprintf(
                '%s --no-playlist --max-filesize 100M -x --audio-format mp3 --audio-quality 5 ' .
                '--max-downloads 1 -o %s %s 2>&1',
                escapeshellarg(self::YT_DLP),
                escapeshellarg($audioPath),
                escapeshellarg($videoUrl)
            );
            $output = shell_exec($cmd);

            if (!file_exists($audioPath)) {
                // Fallback: ffmpeg direkt bei direct-URLs
                if (filter_var($videoUrl, FILTER_VALIDATE_URL) && preg_match('/\.(mp4|webm|m3u8)/', $videoUrl)) {
                    $cmd2 = sprintf(
                        '%s -i %s -vn -acodec libmp3lame -q:a 5 -t %d %s 2>&1',
                        self::FFMPEG, escapeshellarg($videoUrl), self::MAX_DURATION, escapeshellarg($audioPath)
                    );
                    shell_exec($cmd2);
                }
            }

            if (!file_exists($audioPath) || filesize($audioPath) < 1000) {
                throw new \RuntimeException("Video-Audio konnte nicht extrahiert werden: {$videoUrl}");
            }

            // Auf 25MB begrenzen (Whisper-Limit)
            if (filesize($audioPath) > 25 * 1024 * 1024) {
                $trimmed = self::TEMP_DIR . "/{$fileId}_trim.mp3";
                shell_exec(sprintf(
                    '%s -i %s -t %d -q:a 5 %s 2>&1',
                    self::FFMPEG, escapeshellarg($audioPath), self::MAX_DURATION, escapeshellarg($trimmed)
                ));
                if (file_exists($trimmed)) { unlink($audioPath); rename($trimmed, $audioPath); }
            }

            // Whisper API Transkription
            return $this->transcribeWithWhisper($audioPath, $webappId);

        } finally {
            // Cleanup
            @unlink($audioPath);
            array_map('unlink', glob(self::TEMP_DIR . "/{$fileId}*"));
        }
    }

    /**
     * OpenAI Whisper API
     */
    private function transcribeWithWhisper(string $audioPath, int $webappId): string
    {
        $openaiKey = IntegrationKeyHelper::getKey('openai', $webappId);
        if (!$openaiKey) throw new \RuntimeException('OPENAI_API_KEY fehlt');

        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        $cFile = new \CURLFile($audioPath, 'audio/mpeg', 'audio.mp3');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['file' => $cFile, 'model' => 'whisper-1', 'language' => 'de', 'response_format' => 'text'],
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$openaiKey}"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 300,
        ]);
        $result = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException("Whisper cURL: {$err}");
        if ($code >= 400) throw new \RuntimeException("Whisper HTTP {$code}: {$result}");
        if (empty(trim($result))) throw new \RuntimeException('Whisper: Kein Transkript generiert');

        return trim($result);
    }

    private function resolveUrl(string $src, string $pageUrl): string
    {
        if (preg_match('/^https?:\/\//', $src)) return $src;
        if (str_starts_with($src, '//')) return 'https:' . $src;
        $base = parse_url($pageUrl);
        $scheme = $base['scheme'] ?? 'https';
        $host = $base['host'] ?? '';
        if (str_starts_with($src, '/')) return "{$scheme}://{$host}{$src}";
        $path = dirname($base['path'] ?? '/');
        return "{$scheme}://{$host}{$path}/{$src}";
    }

    private function guessPlatform(string $url): string
    {
        if (str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be')) return 'youtube';
        if (str_contains($url, 'vimeo.com')) return 'vimeo';
        if (str_contains($url, 'wistia.')) return 'wistia';
        if (str_contains($url, 'mediadelivery.net')) return 'bunny';
        return 'direct';
    }

    private function curlPost(string $url, array $payload, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $result = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err) throw new \RuntimeException("cURL Error: {$err}");
        if ($code >= 400) throw new \RuntimeException("HTTP {$code}: " . mb_substr($result, 0, 500));
        return json_decode($result, true) ?: [];
    }
}

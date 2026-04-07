<?php
/**
 * glulando.de — TTS Service v3.3
 * v3.3: + cleanForSpeech() — entfernt Markdown/Sonderzeichen vor TTS
 *        Kein "Sternchen Sternchen", "Bindestrich" mehr in der Ausgabe
 * v3.2: + setMarketLocale()
 * v3.1: getProviderName()
 * v3.0: Provider-Stack bereinigt
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TtsService
{
    private string $provider;
    private string $apiKey;
    private array $config;

    private const AUDIO_DIR = '/home/glulando/htdocs/glulando.de/storage/audio';

    private const MARKET_VOICES_EN = [
        'IN' => ['lang' => 'en-IN', 'voice' => 'en-IN-Standard-B'],
        'US' => ['lang' => 'en-US', 'voice' => 'en-US-Studio-M'],
        'UK' => ['lang' => 'en-GB', 'voice' => 'en-GB-Studio-B'],
        'AU' => ['lang' => 'en-AU', 'voice' => 'en-AU-Standard-B'],
        'NG' => ['lang' => 'en-US', 'voice' => 'en-US-Studio-M'],
        'ZA' => ['lang' => 'en-GB', 'voice' => 'en-GB-Studio-B'],
        'PH' => ['lang' => 'en-US', 'voice' => 'en-US-Studio-M'],
        'AE' => ['lang' => 'en-GB', 'voice' => 'en-GB-Studio-B'],
    ];

    public function __construct(string $provider, string $apiKey, array $config = [])
    {
        $this->provider = $provider;
        $this->apiKey = $apiKey;
        $this->config = $config;
        if (!is_dir(self::AUDIO_DIR)) @mkdir(self::AUDIO_DIR, 0755, true);
    }

    public function setMarketLocale(string $market, string $courseLang): void
    {
        if ($this->provider !== 'google') return;
        if ($courseLang === 'de') {
            $this->config['language'] = 'de-DE';
            $this->config['voice'] = $this->config['voice'] ?? 'de-DE-Studio-B';
            return;
        }
        if (isset(self::MARKET_VOICES_EN[$market])) {
            $mv = self::MARKET_VOICES_EN[$market];
            $this->config['language'] = $mv['lang'];
            $this->config['voice'] = $mv['voice'];
        } else {
            $this->config['language'] = 'en-US';
            $this->config['voice'] = 'en-US-Studio-M';
        }
    }

    public function getProviderName(): string
    {
        return match ($this->provider) {
            'openai' => 'OpenAI TTS', 'google' => 'Google TTS',
            'elevenlabs' => 'ElevenLabs', default => $this->provider,
        };
    }

    public function getProvider(): string { return $this->provider; }

    /**
     * v3.3: Text wird vor Synthese automatisch bereinigt
     */
    public function synthesize(string $text, string $outputFile = ''): array
    {
        $text = self::cleanForSpeech($text);
        if (!$outputFile) $outputFile = self::AUDIO_DIR . '/' . uniqid('tts_') . '.mp3';
        return match ($this->provider) {
            'openai'     => $this->openAiTts($text, $outputFile),
            'google'     => $this->googleTts($text, $outputFile),
            'elevenlabs' => $this->elevenLabs($text, $outputFile),
            default      => ['success' => false, 'error' => "Unbekannter Provider: {$this->provider}"],
        };
    }

    /**
     * v3.3: Entfernt Markdown, Sonderzeichen und alles was nicht gesprochen werden soll.
     * Verhindert "Sternchen Sternchen", "Bindestrich", "Hashtag" in TTS-Ausgabe.
     */
    public static function cleanForSpeech(string $text): string
    {
        // Code-Bloecke komplett entfernen
        $text = preg_replace('/```[\s\S]*?```/', '', $text);
        $text = preg_replace('/`[^`]+`/', '', $text);

        // Markdown Headings: "# Titel" → "Titel"
        $text = preg_replace('/^#{1,6}\s+/m', '', $text);

        // Bold/Italic: **text**, *text*, __text__, _text_ → text
        $text = preg_replace('/\*{1,3}([^*]+)\*{1,3}/', '$1', $text);
        $text = preg_replace('/_{1,3}([^_]+)_{1,3}/', '$1', $text);

        // Uebrige alleinstehende Sternchen/Unterstriche
        $text = str_replace(['**', '__', '*'], '', $text);

        // Bullet Points: "- Text" oder "• Text" → "Text"
        $text = preg_replace('/^[\s]*[-•]\s+/m', '', $text);

        // Nummerierte Listen: "1. Text" → "Text" (aber nicht "z.B. 3.5")
        $text = preg_replace('/^(\s*)\d+\.\s+/m', '$1', $text);

        // "Lektion 1:" Prefix am Zeilenanfang (wird als Slide gezeigt, nicht gesprochen)
        $text = preg_replace('/^(Lektion|Lesson|Kapitel|Chapter|Modul|Module)\s+\d+[\.:]\s*/im', '', $text);

        // Markdown Links: [Text](url) → Text
        $text = preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $text);

        // URLs entfernen
        $text = preg_replace('#https?://\S+#', '', $text);

        // HTML-Tags entfernen
        $text = strip_tags($text);

        // Horizontale Linien: ---, ***, ===
        $text = preg_replace('/^[-*=]{3,}\s*$/m', '', $text);

        // Blockquotes: "> Text" → "Text"
        $text = preg_replace('/^>\s*/m', '', $text);

        // Emojis behalten (TTS ignoriert sie oder spricht beschreibend)
        // Aber spezielle Unicode-Symbole entfernen die stoeren
        $text = str_replace(['→', '←', '↑', '↓', '—', '–', '…'], ['. ', '. ', '. ', '. ', ', ', ', ', '...'], $text);

        // Doppelpunkte nach Nummern normalisieren: "1:" → ""
        $text = preg_replace('/^\d+:\s*/m', '', $text);

        // Mehrfache Leerzeilen → eine Pause (Punkt + Leerzeile)
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        // Mehrfache Leerzeichen
        $text = preg_replace('/[ \t]{2,}/', ' ', $text);

        // Zeilen trimmen
        $lines = array_map('trim', explode("\n", $text));
        $lines = array_filter($lines, fn($l) => $l !== '');
        $text = implode("\n", $lines);

        return trim($text);
    }

    private function openAiTts(string $text, string $outFile): array
    {
        $voice = $this->config['voice'] ?? 'nova';
        $model = $this->config['model'] ?? 'tts-1';
        $chunks = $this->splitText($text, 4000);
        $tempFiles = [];
        foreach ($chunks as $i => $chunk) {
            $payload = ['model' => $model, 'input' => $chunk, 'voice' => $voice,
                'response_format' => 'mp3', 'speed' => (float)($this->config['speed'] ?? 1.0)];
            $result = $this->httpPostBinary('https://api.openai.com/v1/audio/speech', $payload,
                ['Authorization: Bearer ' . $this->apiKey, 'Content-Type: application/json']);
            if (!$result['success']) return $result;
            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_oai_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $result['body']);
            $tempFiles[] = $chunkFile;
        }
        return $this->finalizeChunks($tempFiles, $outFile, 'openai');
    }

    private function googleTts(string $text, string $outFile): array
    {
        $voice = $this->config['voice'] ?? 'de-DE-Studio-B';
        $lang = $this->config['language'] ?? 'de-DE';
        $chunks = $this->splitText($text, 4500);
        $tempFiles = [];
        foreach ($chunks as $i => $chunk) {
            $url = "https://texttospeech.googleapis.com/v1/text:synthesize?key={$this->apiKey}";
            $payload = ['input' => ['text' => $chunk],
                'voice' => ['languageCode' => $lang, 'name' => $voice],
                'audioConfig' => ['audioEncoding' => 'MP3',
                    'speakingRate' => (float)($this->config['speed'] ?? 1.0),
                    'pitch' => (float)($this->config['pitch'] ?? 0.0)]];
            $result = $this->httpPostJson($url, $payload);
            if (!$result['success']) return $result;
            $data = json_decode($result['body'], true);
            $audio = base64_decode($data['audioContent'] ?? '');
            if (empty($audio)) return ['success' => false, 'error' => 'Google TTS: Keine Audio-Daten'];
            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_g_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $audio);
            $tempFiles[] = $chunkFile;
        }
        return $this->finalizeChunks($tempFiles, $outFile, 'google');
    }

    private function elevenLabs(string $text, string $outFile): array
    {
        $voiceId = $this->config['voice_id'] ?? 'EXAVITQu4vr4xnSDxMaL';
        $model = $this->config['model'] ?? 'eleven_multilingual_v2';
        $chunks = $this->splitText($text, 4800);
        $tempFiles = [];
        foreach ($chunks as $i => $chunk) {
            $payload = ['text' => $chunk, 'model_id' => $model,
                'voice_settings' => ['stability' => (float)($this->config['stability'] ?? 0.5),
                    'similarity_boost' => (float)($this->config['similarity'] ?? 0.75)]];
            $result = $this->httpPostBinary(
                "https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}", $payload,
                ['xi-api-key: ' . $this->apiKey, 'Content-Type: application/json', 'Accept: audio/mpeg']);
            if (!$result['success']) return $result;
            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_el_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $result['body']);
            $tempFiles[] = $chunkFile;
        }
        return $this->finalizeChunks($tempFiles, $outFile, 'elevenlabs');
    }

    private function finalizeChunks(array $tempFiles, string $outFile, string $provider): array
    {
        if (count($tempFiles) === 1) { rename($tempFiles[0], $outFile); }
        else { $this->concatAudio($tempFiles, $outFile); foreach ($tempFiles as $f) @unlink($f); }
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $this->getAudioDuration($outFile), 'provider' => $provider];
    }

    private function splitText(string $text, int $maxLen): array
    {
        if (mb_strlen($text) <= $maxLen) return [$text];
        $chunks = []; $sentences = preg_split('/(?<=[.!?])\s+/', $text); $current = '';
        foreach ($sentences as $s) {
            if (mb_strlen($current . ' ' . $s) > $maxLen && $current !== '') {
                $chunks[] = trim($current); $current = $s;
            } else { $current .= ($current ? ' ' : '') . $s; }
        }
        if ($current) $chunks[] = trim($current);
        return $chunks ?: [$text];
    }

    private function concatAudio(array $files, string $outFile): void
    {
        $listFile = self::AUDIO_DIR . '/' . uniqid('concat_') . '.txt';
        $lines = array_map(fn($f) => "file '" . addslashes($f) . "'", $files);
        file_put_contents($listFile, implode("\n", $lines));
        exec("ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($listFile) . " -c copy " . escapeshellarg($outFile) . " 2>&1");
        @unlink($listFile);
    }

    private function getAudioDuration(string $file): int
    {
        $out = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($file) . " 2>/dev/null");
        return (int)round((float)trim($out ?: '0'));
    }

    private function httpPostBinary(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 120]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch); curl_close($ch);
        if ($err) return ['success' => false, 'error' => "cURL: {$err}"];
        if ($code >= 400) {
            $data = json_decode($body, true);
            return ['success' => false, 'error' => ($data['detail']['message'] ?? $data['error']['message'] ?? $data['message'] ?? "HTTP {$code}")];
        }
        return ['success' => true, 'body' => $body];
    }

    private function httpPostJson(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch); curl_close($ch);
        if ($err) return ['success' => false, 'error' => "cURL: {$err}"];
        if ($code >= 400) return ['success' => false, 'error' => "HTTP {$code}: {$body}"];
        return ['success' => true, 'body' => $body];
    }

    public static function create(int $webappId, string $provider): ?self
    {
        $slug = match ($provider) { 'openai' => 'openai_tts', 'google' => 'google_tts', 'elevenlabs' => 'elevenlabs', default => null };
        if (!$slug) return null;
        $key = null;
        try { $key = IntegrationKeyHelper::getKey($slug, $webappId); } catch (\RuntimeException $e) {}
        if (empty($key) && $provider === 'openai') {
            try { $key = IntegrationKeyHelper::getKey('openai', $webappId); } catch (\RuntimeException $e) {}
        }
        if (empty($key) || strlen($key) < 10) return null;
        $config = [];
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT wai.config_json FROM webapp_api_integrations wai JOIN api_providers ap ON ap.id = wai.provider_id WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1", [$webappId, $slug]);
        if ($row && !empty($row->config_json)) $config = json_decode($row->config_json, true) ?: [];
        return new self($provider, $key, $config);
    }

    public static function availableProviders(int $webappId): array
    {
        $providers = [];
        foreach (['openai', 'google', 'elevenlabs'] as $p) { if (self::create($webappId, $p)) $providers[] = $p; }
        return $providers;
    }

    public static function createBestAvailable(int $webappId): ?self
    {
        foreach (['openai', 'google', 'elevenlabs'] as $p) { $svc = self::create($webappId, $p); if ($svc) return $svc; }
        return null;
    }

    public static function cleanup(): int
    {
        $count = 0; $cutoff = time() - 86400;
        foreach (glob(self::AUDIO_DIR . '/tts_*') as $f) { if (filemtime($f) < $cutoff) { @unlink($f); $count++; } }
        return $count;
    }
}

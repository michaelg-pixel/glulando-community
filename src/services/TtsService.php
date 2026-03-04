<?php
/**
 * glulando.de — TTS Service v1.0
 * Text-to-Speech: ElevenLabs + OpenAI TTS + Google TTS
 * 
 * Jeder Provider gibt MP3-Datei zurueck (Pfad auf Server).
 * Factory-Methode: TtsService::create($webappId, $provider)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TtsService
{
    private string $provider;   // 'elevenlabs', 'openai', 'google'
    private string $apiKey;
    private array $config;

    private const AUDIO_DIR = '/home/glulando/htdocs/glulando.de/storage/audio';

    public function __construct(string $provider, string $apiKey, array $config = [])
    {
        $this->provider = $provider;
        $this->apiKey = $apiKey;
        $this->config = $config;
        if (!is_dir(self::AUDIO_DIR)) @mkdir(self::AUDIO_DIR, 0755, true);
    }

    /**
     * Text in Audio umwandeln → gibt Dateipfad zurueck
     */
    public function synthesize(string $text, string $outputFile = ''): array
    {
        if (!$outputFile) {
            $outputFile = self::AUDIO_DIR . '/' . uniqid('tts_') . '.mp3';
        }

        return match ($this->provider) {
            'elevenlabs' => $this->elevenLabs($text, $outputFile),
            'openai'     => $this->openAiTts($text, $outputFile),
            'google'     => $this->googleTts($text, $outputFile),
            default      => ['success' => false, 'error' => "Unbekannter TTS-Provider: {$this->provider}"],
        };
    }

    // ═══════════════════════════════════════════════════════════
    // ELEVENLABS
    // ═══════════════════════════════════════════════════════════

    private function elevenLabs(string $text, string $outFile): array
    {
        $voiceId = $this->config['voice_id'] ?? 'EXAVITQu4vr4xnSDxMaL'; // Default: Bella
        $model = $this->config['model'] ?? 'eleven_multilingual_v2';

        // Lange Texte in Chunks splitten (max 5000 Zeichen pro Call)
        $chunks = $this->splitText($text, 4800);
        $tempFiles = [];

        foreach ($chunks as $i => $chunk) {
            $url = "https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}";
            $payload = [
                'text' => $chunk,
                'model_id' => $model,
                'voice_settings' => [
                    'stability' => (float)($this->config['stability'] ?? 0.5),
                    'similarity_boost' => (float)($this->config['similarity'] ?? 0.75),
                ],
            ];

            $result = $this->httpPostBinary($url, $payload, [
                'xi-api-key: ' . $this->apiKey,
                'Content-Type: application/json',
                'Accept: audio/mpeg',
            ]);

            if (!$result['success']) return $result;

            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_el_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $result['body']);
            $tempFiles[] = $chunkFile;
        }

        // Chunks zusammenfuegen
        if (count($tempFiles) === 1) {
            rename($tempFiles[0], $outFile);
        } else {
            $this->concatAudio($tempFiles, $outFile);
            foreach ($tempFiles as $f) @unlink($f);
        }

        $duration = $this->getAudioDuration($outFile);
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $duration, 'provider' => 'elevenlabs'];
    }

    // ═══════════════════════════════════════════════════════════
    // OPENAI TTS
    // ═══════════════════════════════════════════════════════════

    private function openAiTts(string $text, string $outFile): array
    {
        $voice = $this->config['voice'] ?? 'nova'; // alloy, echo, fable, onyx, nova, shimmer
        $model = $this->config['model'] ?? 'tts-1'; // tts-1 (schnell) oder tts-1-hd

        // OpenAI TTS max 4096 Zeichen pro Call
        $chunks = $this->splitText($text, 4000);
        $tempFiles = [];

        foreach ($chunks as $i => $chunk) {
            $url = 'https://api.openai.com/v1/audio/speech';
            $payload = [
                'model' => $model,
                'input' => $chunk,
                'voice' => $voice,
                'response_format' => 'mp3',
                'speed' => (float)($this->config['speed'] ?? 1.0),
            ];

            $result = $this->httpPostBinary($url, $payload, [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ]);

            if (!$result['success']) return $result;

            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_oai_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $result['body']);
            $tempFiles[] = $chunkFile;
        }

        if (count($tempFiles) === 1) {
            rename($tempFiles[0], $outFile);
        } else {
            $this->concatAudio($tempFiles, $outFile);
            foreach ($tempFiles as $f) @unlink($f);
        }

        $duration = $this->getAudioDuration($outFile);
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $duration, 'provider' => 'openai'];
    }

    // ═══════════════════════════════════════════════════════════
    // GOOGLE TTS (Cloud Text-to-Speech)
    // ═══════════════════════════════════════════════════════════

    private function googleTts(string $text, string $outFile): array
    {
        $voice = $this->config['voice'] ?? 'de-DE-Studio-B'; // Studio = WaveNet-Qualitaet
        $lang = $this->config['language'] ?? 'de-DE';

        // Google TTS max 5000 Bytes pro Call
        $chunks = $this->splitText($text, 4500);
        $tempFiles = [];

        foreach ($chunks as $i => $chunk) {
            $url = "https://texttospeech.googleapis.com/v1/text:synthesize?key={$this->apiKey}";
            $payload = [
                'input' => ['text' => $chunk],
                'voice' => ['languageCode' => $lang, 'name' => $voice],
                'audioConfig' => [
                    'audioEncoding' => 'MP3',
                    'speakingRate' => (float)($this->config['speed'] ?? 1.0),
                    'pitch' => (float)($this->config['pitch'] ?? 0.0),
                ],
            ];

            $result = $this->httpPostJson($url, $payload);
            if (!$result['success']) return $result;

            $data = json_decode($result['body'], true);
            $audio = base64_decode($data['audioContent'] ?? '');
            if (empty($audio)) return ['success' => false, 'error' => 'Google TTS: Keine Audio-Daten'];

            $chunkFile = self::AUDIO_DIR . '/' . uniqid("tts_g_{$i}_") . '.mp3';
            file_put_contents($chunkFile, $audio);
            $tempFiles[] = $chunkFile;
        }

        if (count($tempFiles) === 1) {
            rename($tempFiles[0], $outFile);
        } else {
            $this->concatAudio($tempFiles, $outFile);
            foreach ($tempFiles as $f) @unlink($f);
        }

        $duration = $this->getAudioDuration($outFile);
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $duration, 'provider' => 'google'];
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function splitText(string $text, int $maxLen): array
    {
        if (mb_strlen($text) <= $maxLen) return [$text];
        $chunks = [];
        $sentences = preg_split('/(?<=[.!?])\s+/', $text);
        $current = '';
        foreach ($sentences as $s) {
            if (mb_strlen($current . ' ' . $s) > $maxLen && $current !== '') {
                $chunks[] = trim($current);
                $current = $s;
            } else {
                $current .= ($current ? ' ' : '') . $s;
            }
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
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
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
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($err) return ['success' => false, 'error' => "cURL: {$err}"];
        if ($code >= 400) return ['success' => false, 'error' => "Google TTS HTTP {$code}: {$body}"];
        return ['success' => true, 'body' => $body];
    }

    // ═══════════════════════════════════════════════════════════
    // FACTORY
    // ═══════════════════════════════════════════════════════════

    /**
     * TtsService aus webapp_api_configs erstellen
     */
    public static function create(int $webappId, string $provider): ?self
    {
        $db = Database::getInstance();
        $cfg = $db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);

        $key = match ($provider) {
            'elevenlabs' => $cfg->elevenlabs_api_key ?? null,
            'openai'     => $cfg->openai_api_key ?? null,
            'google'     => $cfg->google_tts_key ?? null,
            default      => null,
        };

        // Fallback: Platform-Level
        if (!$key || strlen($key) < 10) {
            $keyName = match ($provider) {
                'elevenlabs' => 'elevenlabs_api_key',
                'openai'     => 'openai_api_key',
                'google'     => 'google_tts_key',
                default      => '',
            };
            $p = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$keyName]);
            $key = $p->value ?? null;
        }

        if (!$key || strlen($key) < 10) return null;

        $config = [];
        if ($provider === 'elevenlabs' && !empty($cfg->elevenlabs_voice_id)) {
            $config['voice_id'] = $cfg->elevenlabs_voice_id;
        }

        return new self($provider, $key, $config);
    }

    /**
     * Alle verfuegbaren TTS-Provider fuer eine WebApp ermitteln
     */
    public static function availableProviders(int $webappId): array
    {
        $providers = [];
        foreach (['elevenlabs', 'openai', 'google'] as $p) {
            $svc = self::create($webappId, $p);
            if ($svc) $providers[] = $p;
        }
        return $providers;
    }

    /**
     * Aufraeumen: temporaere Audio-Dateien loeschen (aelter als 24h)
     */
    public static function cleanup(): int
    {
        $count = 0;
        $cutoff = time() - 86400;
        foreach (glob(self::AUDIO_DIR . '/tts_*') as $f) {
            if (filemtime($f) < $cutoff) { @unlink($f); $count++; }
        }
        return $count;
    }
}

<?php
/**
 * glulando.de — TTS Service v3.0
 * Text-to-Speech: OpenAI TTS → Google TTS → ElevenLabs
 * 
 * v3.0: Cartesia entfernt (nicht mehr verfuegbar), Provider-Stack bereinigt
 * v2.0: Cartesia Sonic (ENTFERNT)
 * v1.1: Keys via IntegrationKeyHelper
 *
 * Fallback-Reihenfolge: OpenAI → Google → ElevenLabs
 * ElevenLabs nur wenn Admin eigenen API-Key hat
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TtsService
{
    private string $provider;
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

    public function synthesize(string $text, string $outputFile = ''): array
    {
        if (!$outputFile) {
            $outputFile = self::AUDIO_DIR . '/' . uniqid('tts_') . '.mp3';
        }
        return match ($this->provider) {
            'openai'     => $this->openAiTts($text, $outputFile),
            'google'     => $this->googleTts($text, $outputFile),
            'elevenlabs' => $this->elevenLabs($text, $outputFile),
            default      => ['success' => false, 'error' => "Unbekannter TTS-Provider: {$this->provider}"],
        };
    }

    // ═══ OPENAI TTS ═══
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

    // ═══ GOOGLE TTS ═══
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

    // ═══ ELEVENLABS ═══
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

    // ═══ HELPERS ═══

    private function finalizeChunks(array $tempFiles, string $outFile, string $provider): array
    {
        if (count($tempFiles) === 1) {
            rename($tempFiles[0], $outFile);
        } else {
            $this->concatAudio($tempFiles, $outFile);
            foreach ($tempFiles as $f) @unlink($f);
        }
        $duration = $this->getAudioDuration($outFile);
        return ['success' => true, 'file' => $outFile, 'duration_seconds' => $duration, 'provider' => $provider];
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

    // ═══ FACTORY ═══

    public static function create(int $webappId, string $provider): ?self
    {
        $slug = match ($provider) {
            'openai'     => 'openai_tts',
            'google'     => 'google_tts',
            'elevenlabs' => 'elevenlabs',
            default      => null,
        };
        if (!$slug) return null;

        $key = null;
        try { $key = IntegrationKeyHelper::getKey($slug, $webappId); } catch (\RuntimeException $e) {}
        if (empty($key) && $provider === 'openai') {
            try { $key = IntegrationKeyHelper::getKey('openai', $webappId); } catch (\RuntimeException $e) {}
        }
        if (empty($key) || strlen($key) < 10) return null;

        $config = [];
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT wai.config_json FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = ? AND wai.active = 1", [$webappId, $slug]);
        if ($row && !empty($row->config_json)) {
            $config = json_decode($row->config_json, true) ?: [];
        }

        return new self($provider, $key, $config);
    }

    /**
     * Verfuegbare Provider fuer eine WebApp (ohne Cartesia)
     * Reihenfolge: OpenAI → Google → ElevenLabs
     */
    public static function availableProviders(int $webappId): array
    {
        $providers = [];
        foreach (['openai', 'google', 'elevenlabs'] as $p) {
            $svc = self::create($webappId, $p);
            if ($svc) $providers[] = $p;
        }
        return $providers;
    }

    /**
     * Ersten verfuegbaren Provider instanziieren (Fallback-Kette)
     */
    public static function createBestAvailable(int $webappId): ?self
    {
        foreach (['openai', 'google', 'elevenlabs'] as $p) {
            $svc = self::create($webappId, $p);
            if ($svc) return $svc;
        }
        return null;
    }

    public static function cleanup(): int
    {
        $count = 0; $cutoff = time() - 86400;
        foreach (glob(self::AUDIO_DIR . '/tts_*') as $f) {
            if (filemtime($f) < $cutoff) { @unlink($f); $count++; }
        }
        return $count;
    }
}

<?php
/**
 * CoachingVoiceService.php
 * 
 * 1. Voice Clone: Audio-Upload → ElevenLabs API → Voice-ID
 * 2. TTS nach KI-Antwort: Text → Audio → voice_url in coaching_messages
 * 
 * Nutzt den bestehenden TtsService für die Synthese.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingVoiceService
{
    private Database $db;

    private const VOICE_DIR = '/home/glulando/htdocs/glulando.de/storage/audio';
    private const PUBLIC_PATH = '/storage/audio';

    public function __construct()
    {
        $this->db = Database::getInstance();
        if (!is_dir(self::VOICE_DIR)) @mkdir(self::VOICE_DIR, 0755, true);
    }

    // ═══════════════════════════════════════════════════════════
    // 1. VOICE CLONE: Audio → ElevenLabs → Voice-ID
    // ═══════════════════════════════════════════════════════════

    /**
     * Klont eine Stimme bei ElevenLabs aus einer Audiodatei.
     * @return array ['voice_id' => string, 'name' => string]
     */
    public function cloneVoice(int $webappId, string $filePath, string $voiceName): array
    {
        $elKey = $this->getElevenLabsKey($webappId);
        if (!$elKey) throw new \RuntimeException('ElevenLabs API-Key nicht konfiguriert');
        if (!file_exists($filePath)) throw new \RuntimeException('Audiodatei nicht gefunden');

        $mime = mime_content_type($filePath) ?: 'audio/mpeg';

        $ch = curl_init('https://api.elevenlabs.io/v1/voices/add');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_HTTPHEADER => ["xi-api-key: {$elKey}"],
            CURLOPT_POSTFIELDS => [
                'name' => $voiceName ?: 'Coach Voice',
                'description' => 'Glulando Coaching Voice Clone',
                'files' => new \CURLFile($filePath, $mime, basename($filePath)),
            ],
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) throw new \RuntimeException("ElevenLabs cURL: {$error}");
        $data = json_decode($body, true);

        if ($code >= 400 || empty($data['voice_id'])) {
            $msg = $data['detail']['message'] ?? $data['message'] ?? "HTTP {$code}";
            throw new \RuntimeException("Voice Clone fehlgeschlagen: {$msg}");
        }

        // Voice-ID in Config speichern
        $this->db->execute(
            "UPDATE coaching_agent_config SET voice_clone_id = ?, voice_consent_given = 1, voice_consent_date = NOW() WHERE webapp_id = ?",
            [$data['voice_id'], $webappId]
        );

        return ['voice_id' => $data['voice_id'], 'name' => $voiceName];
    }

    // ═══════════════════════════════════════════════════════════
    // 2. TTS: Text → Audio → URL
    // ═══════════════════════════════════════════════════════════

    /**
     * Generiert Voice-Ausgabe f\u00fcr eine KI-Coaching-Nachricht.
     * Speichert voice_url + voice_provider in coaching_messages.
     *
     * @return string|null Audio-URL oder null bei Fehler
     */
    public function generateForMessage(int $messageId, string $text, int $webappId): ?string
    {
        $config = $this->db->queryOne(
            "SELECT voice_enabled, voice_provider, voice_clone_id FROM coaching_agent_config WHERE webapp_id = ?",
            [$webappId]
        );

        if (!$config || !$config->voice_enabled) return null;

        $provider = $config->voice_provider ?: 'elevenlabs';
        $voiceId = $config->voice_clone_id;

        // Ohne Voice-ID kein ElevenLabs Clone m\u00f6glich
        if ($provider === 'elevenlabs' && empty($voiceId)) {
            // Fallback auf OpenAI TTS
            $provider = 'openai_tts';
        }

        try {
            $ttsProvider = match ($provider) {
                'elevenlabs' => 'elevenlabs',
                'openai_tts' => 'openai',
                'google_tts' => 'google',
                default => 'openai',
            };

            $tts = TtsService::create($webappId, $ttsProvider);
            if (!$tts) return null;

            // Bei ElevenLabs: Voice-ID setzen
            if ($ttsProvider === 'elevenlabs' && $voiceId) {
                $tts = new TtsService('elevenlabs', $this->getElevenLabsKey($webappId), [
                    'voice_id' => $voiceId,
                    'model' => 'eleven_multilingual_v2',
                    'stability' => 0.5,
                    'similarity' => 0.75,
                ]);
            }

            $outFile = self::VOICE_DIR . '/coaching_' . $messageId . '_' . uniqid() . '.mp3';
            $result = $tts->synthesize($text, $outFile);

            if (!$result['success'] || !file_exists($outFile)) {
                error_log("CoachingVoice TTS failed: " . ($result['error'] ?? 'unknown'));
                return null;
            }

            $url = (getenv('APP_URL') ?: 'https://glulando.de') . self::PUBLIC_PATH . '/' . basename($outFile);

            // URL in Message speichern
            $this->db->execute(
                "UPDATE coaching_messages SET voice_url = ?, voice_provider = ? WHERE id = ?",
                [$url, $tts->getProviderName(), $messageId]
            );

            return $url;

        } catch (\Throwable $e) {
            error_log("CoachingVoice Error: " . $e->getMessage());
            return null;
        }
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════

    private function getElevenLabsKey(int $webappId): ?string
    {
        try {
            return IntegrationKeyHelper::getKey('elevenlabs', $webappId);
        } catch (\Throwable $e) {
            return getenv('ELEVENLABS_API_KEY') ?: null;
        }
    }
}

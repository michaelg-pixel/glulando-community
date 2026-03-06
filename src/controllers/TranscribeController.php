<?php
/**
 * glulando.de — Transcribe Controller v1.0
 * Transkribiert Videos via yt-dlp + OpenAI Whisper API
 *
 * POST /api/v1/admin/courses/transcribe
 * Body: { video_url }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;

class TranscribeController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function transcribe(array $params): void
    {
        $user = $this->getAuthUser();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $videoUrl = trim($input['video_url'] ?? '');

        if (empty($videoUrl)) {
            Response::error('video_url ist erforderlich.', 422);
        }

        // OpenAI API-Key laden
        $apiKey = $this->getOpenAiKey($user);
        if (!$apiKey) {
            Response::error('Kein OpenAI API-Key konfiguriert. Bitte unter Integrationen eintragen.', 400);
        }

        // 1. Audio extrahieren via yt-dlp
        $tmpDir = sys_get_temp_dir();
        $tmpFile = $tmpDir . '/gl_audio_' . uniqid() . '.mp3';

        $ytdlp = '/usr/local/bin/yt-dlp';
        $cmd = escapeshellcmd($ytdlp) . ' --no-warnings -q '
             . '-x --audio-format mp3 --audio-quality 5 '
             . '--max-filesize 25M '
             . '-o ' . escapeshellarg($tmpFile) . ' '
             . escapeshellarg($videoUrl) . ' 2>&1';

        $output = shell_exec($cmd);
        
        // yt-dlp gibt die Datei manchmal mit .mp3.mp3 aus
        if (!file_exists($tmpFile) && file_exists($tmpFile . '.mp3')) {
            rename($tmpFile . '.mp3', $tmpFile);
        }

        if (!file_exists($tmpFile)) {
            Response::error('Audio konnte nicht extrahiert werden. Prüfe die Video-URL. Details: ' . substr($output ?? '', 0, 200), 400);
        }

        $fileSize = filesize($tmpFile);
        if ($fileSize > 25 * 1024 * 1024) {
            unlink($tmpFile);
            Response::error('Audio zu gross (max 25 MB fuer Whisper).', 400);
        }

        // 2. Whisper API aufrufen
        try {
            $transcript = $this->callWhisper($tmpFile, $apiKey);
        } catch (\Exception $e) {
            if (file_exists($tmpFile)) unlink($tmpFile);
            Response::error('Whisper-Fehler: ' . $e->getMessage(), 502);
            return;
        }

        // Cleanup
        if (file_exists($tmpFile)) unlink($tmpFile);

        if (empty($transcript)) {
            Response::error('Kein Transkript erhalten — Video hat moeglicherweise keinen Ton.', 400);
        }

        Response::success([
            'transcript' => $transcript,
            'length'     => mb_strlen($transcript),
            'audio_size' => $fileSize,
        ], 'Transkript erstellt.');
    }

    private function callWhisper(string $audioPath, string $apiKey): string
    {
        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');

        $postFields = [
            'file'            => new \CURLFile($audioPath, 'audio/mpeg', 'audio.mp3'),
            'model'           => 'whisper-1',
            'language'        => 'de',
            'response_format' => 'text',
        ];

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer $apiKey"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);

        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \RuntimeException("Verbindungsfehler: $error");
        }

        if ($httpCode >= 400) {
            $decoded = json_decode($body, true);
            $msg = $decoded['error']['message'] ?? "HTTP $httpCode";
            throw new \RuntimeException($msg);
        }

        return trim($body);
    }

    private function getOpenAiKey(object $user): ?string
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) return null;

        // webapp_api_integrations (verschluesselt)
        $row = $this->db->queryOne(
            "SELECT wai.api_key_enc FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'openai' AND wai.active = 1 LIMIT 1",
            [$webappId]
        );

        if ($row && !empty($row->api_key_enc)) {
            try {
                $enc = EncryptionService::getInstance();
                $key = $enc->decryptSafe($row->api_key_enc);
                if ($key) return $key;
            } catch (\Exception $e) {
                error_log("TranscribeController decrypt error: " . $e->getMessage());
            }
        }

        // .env Fallback
        $envKey = getenv('OPENAI_API_KEY');
        return $envKey ?: null;
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }
}

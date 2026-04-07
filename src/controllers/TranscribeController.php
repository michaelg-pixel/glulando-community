<?php
/**
 * glulando.de — Transcribe Controller v2.0
 * v2.0: + Save transcript+VTT to course_videos
 *        + RAG ingest after transcription
 *        + Optional video_id param → direkt in DB speichern
 * v1.0: yt-dlp + OpenAI Whisper API
 *
 * POST /api/v1/admin/courses/transcribe
 * Body: { video_url, video_id? }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\EncryptionService;
use Glulando\Services\RagService;

class TranscribeController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function transcribe(array $params): void
    {
        $user    = $this->getAuthUser();
        $input   = json_decode(file_get_contents('php://input'), true) ?: [];
        $videoUrl = trim($input['video_url'] ?? '');
        $videoId  = (int) ($input['video_id'] ?? 0);

        if (empty($videoUrl)) {
            Response::error('video_url ist erforderlich.', 422);
        }

        $apiKey = $this->getOpenAiKey($user);
        if (!$apiKey) {
            Response::error('Kein OpenAI API-Key konfiguriert.', 400);
        }

        // 1. Audio extrahieren via yt-dlp
        $tmpFile = sys_get_temp_dir() . '/gl_audio_' . uniqid() . '.mp3';
        $ytdlp   = '/usr/local/bin/yt-dlp';
        $cmd     = escapeshellcmd($ytdlp)
            . ' --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M'
            . ' -o ' . escapeshellarg($tmpFile)
            . ' ' . escapeshellarg($videoUrl) . ' 2>&1';

        shell_exec($cmd);

        if (!file_exists($tmpFile) && file_exists($tmpFile . '.mp3')) {
            rename($tmpFile . '.mp3', $tmpFile);
        }
        if (!file_exists($tmpFile)) {
            Response::error('Audio konnte nicht extrahiert werden.', 400);
        }
        if (filesize($tmpFile) > 25 * 1024 * 1024) {
            @unlink($tmpFile);
            Response::error('Audio zu gross (max 25 MB).', 400);
        }

        // 2. Whisper — Text + VTT
        try {
            $transcript = $this->callWhisper($tmpFile, $apiKey, 'text');
            $vttContent = $this->callWhisper($tmpFile, $apiKey, 'vtt');
        } catch (\Exception $e) {
            if (file_exists($tmpFile)) @unlink($tmpFile);
            Response::error('Whisper-Fehler: ' . $e->getMessage(), 502);
            return;
        }
        @unlink($tmpFile);

        if (empty(trim($transcript))) {
            Response::error('Kein Transkript — Video hat keinen Ton.', 400);
        }

        // 3. In course_videos speichern (wenn video_id übergeben)
        $vttUrl = null;
        if ($videoId > 0) {
            // VTT-Datei speichern
            $vttUrl = $this->saveVttFile($videoId, $vttContent);

            $this->db->execute(
                "UPDATE course_videos SET transcript = ?, subtitle_vtt_url = ? WHERE id = ?",
                [mb_substr($transcript, 0, 60000), $vttUrl, $videoId]
            );

            // 4. Kurs-Infos für RAG-Titel holen
            $courseRow = $this->db->queryOne(
                "SELECT cv.title as lesson_title, c.title as course_title, c.webapp_id
                 FROM course_videos cv
                 JOIN courses c ON c.id = cv.course_id
                 WHERE cv.id = ?",
                [$videoId]
            );

            // 5. In RAG einpflegen
            if ($courseRow) {
                $ragText  = "[KURS-TRANSKRIPT]\nKurs: {$courseRow->course_title}\nLektion: {$courseRow->lesson_title}\n\n{$transcript}";
                $ragTitle = "Transkript: {$courseRow->course_title} — {$courseRow->lesson_title}";
                try {
                    $rag = new RagService();
                    $rag->ingestText((int) $courseRow->webapp_id, $ragTitle, $ragText);
                } catch (\Exception $e) {
                    error_log("TranscribeController RAG: " . $e->getMessage());
                }
            }
        }

        Response::success([
            'transcript'   => $transcript,
            'vtt_url'      => $vttUrl,
            'length'       => mb_strlen($transcript),
            'saved_to_db'  => $videoId > 0,
        ], 'Transkript erstellt.');
    }

    private function callWhisper(string $audioPath, string $apiKey, string $format): string
    {
        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => [
                'file'            => new \CURLFile($audioPath, 'audio/mpeg', 'audio.mp3'),
                'model'           => 'whisper-1',
                'response_format' => $format,
            ],
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer $apiKey"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 120,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException("Verbindungsfehler: $err");
        if ($code >= 400) {
            $msg = json_decode($body, true)['error']['message'] ?? "HTTP $code";
            throw new \RuntimeException($msg);
        }
        return trim($body);
    }

    private function saveVttFile(int $videoId, string $vttContent): string
    {
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
        $dir     = $docRoot . "/uploads/subtitles/{$videoId}";
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $path = "{$dir}/subtitle.vtt";
        file_put_contents($path, $vttContent);
        return "/uploads/subtitles/{$videoId}/subtitle.vtt";
    }

    private function getOpenAiKey(object $user): ?string
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) return getenv('OPENAI_API_KEY') ?: null;

        $row = $this->db->queryOne(
            "SELECT wai.api_key_enc FROM webapp_api_integrations wai
             JOIN api_providers ap ON ap.id = wai.provider_id
             WHERE wai.webapp_id = ? AND ap.slug = 'openai' AND wai.active = 1 LIMIT 1",
            [$webappId]
        );
        if ($row && !empty($row->api_key_enc)) {
            try {
                $key = EncryptionService::getInstance()->decryptSafe($row->api_key_enc);
                if ($key) return $key;
            } catch (\Exception $e) {}
        }
        return getenv('OPENAI_API_KEY') ?: null;
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

<?php
/**
 * glulando.de — Transcribe Controller v3.0
 * v3.0: Bunny.net URL-Handling — HLS (ffmpeg) primär, Bunny Stream API Fallback
 * v2.0: Save transcript+VTT to course_videos + RAG ingest
 * v1.0: yt-dlp + OpenAI Whisper API
 *
 * POST /api/v1/admin/courses/transcribe
 * Body: { video_url, video_id? }
 *
 * Unterstützte URL-Formate:
 *   - iframe.mediadelivery.net/embed/{libId}/{guid}  (Bunny Embed)
 *   - video.mediadelivery.net/{guid}/...             (Bunny CDN direkt)
 *   - Alle anderen URLs                              (yt-dlp Fallback)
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
            Response::error('Kein OpenAI API-Key konfiguriert. Bitte unter Integrationen eintragen.', 400);
        }

        // 1. Audio-Datei beschaffen (Bunny oder yt-dlp)
        $tmpFile = sys_get_temp_dir() . '/gl_audio_' . uniqid() . '.mp3';
        $error   = null;

        $bunnyInfo = $this->parseBunnyUrl($videoUrl);
        if ($bunnyInfo) {
            [$guid, $libId] = $bunnyInfo;
            $error = $this->extractBunnyAudio($guid, $libId, $tmpFile, $user);
        } else {
            $error = $this->extractViaYtdlp($videoUrl, $tmpFile);
        }

        if ($error || !file_exists($tmpFile)) {
            if (file_exists($tmpFile)) @unlink($tmpFile);
            Response::error($error ?: 'Audio konnte nicht extrahiert werden.', 400);
            return;
        }

        $fileSize = filesize($tmpFile);
        if ($fileSize > 25 * 1024 * 1024) {
            @unlink($tmpFile);
            Response::error('Audio zu gross (max 25 MB für Whisper). Bitte kürzeres Video wählen.', 400);
            return;
        }

        // 2. Whisper — Text + VTT
        try {
            $transcript = $this->callWhisper($tmpFile, $apiKey, 'text');
            $vttContent = $this->callWhisper($tmpFile, $apiKey, 'vtt');
        } catch (\Exception $e) {
            @unlink($tmpFile);
            Response::error('Whisper-Fehler: ' . $e->getMessage(), 502);
            return;
        }
        @unlink($tmpFile);

        if (empty(trim($transcript))) {
            Response::error('Kein Transkript erhalten — Video hat keinen Ton.', 400);
        }

        // 3. In course_videos speichern (wenn video_id übergeben)
        $vttUrl = null;
        if ($videoId > 0) {
            $vttUrl = $this->saveVttFile($videoId, $vttContent);
            $this->db->execute(
                "UPDATE course_videos SET transcript = ?, subtitle_vtt_url = ? WHERE id = ?",
                [mb_substr($transcript, 0, 60000), $vttUrl, $videoId]
            );

            // 4. In RAG einpflegen
            $courseRow = $this->db->queryOne(
                "SELECT cv.title as lesson_title, c.title as course_title, c.webapp_id
                 FROM course_videos cv JOIN courses c ON c.id = cv.course_id WHERE cv.id = ?",
                [$videoId]
            );
            if ($courseRow) {
                try {
                    $rag = new RagService();
                    $ragText  = "[KURS-TRANSKRIPT]\nKurs: {$courseRow->course_title}\nLektion: {$courseRow->lesson_title}\n\n{$transcript}";
                    $rag->ingestText((int) $courseRow->webapp_id,
                        "Transkript: {$courseRow->course_title} — {$courseRow->lesson_title}", $ragText);
                } catch (\Exception $e) {
                    error_log("TranscribeController RAG: " . $e->getMessage());
                }
            }
        }

        Response::success([
            'transcript'  => $transcript,
            'vtt_url'     => $vttUrl,
            'length'      => mb_strlen($transcript),
            'saved_to_db' => $videoId > 0,
            'audio_size'  => $fileSize,
        ], 'Transkript erstellt.');
    }

    // ─── Bunny URL Parser ─────────────────────────────────────────────────────

    /**
     * Erkennt Bunny-URLs und gibt [guid, libraryId] zurück.
     * Unterstützt:
     *   - https://iframe.mediadelivery.net/embed/632700/{guid}
     *   - https://video.mediadelivery.net/{guid}/playlist.m3u8
     *   - https://video.mediadelivery.net/{guid}/play_720p.mp4
     */
    private function parseBunnyUrl(string $url): ?array
    {
        // Embed URL: iframe.mediadelivery.net/embed/{libId}/{guid}
        if (preg_match('~iframe\.mediadelivery\.net/embed/(\d+)/([a-f0-9-]{36})~i', $url, $m)) {
            return [$m[2], $m[1]];
        }
        // CDN URL: video.mediadelivery.net/{guid}/...
        if (preg_match('~video\.mediadelivery\.net/([a-f0-9-]{36})~i', $url, $m)) {
            return [$m[1], null];
        }
        return null;
    }

    // ─── Bunny Audio Extraktion ───────────────────────────────────────────────

    private function extractBunnyAudio(string $guid, ?string $libId, string $tmpFile, object $user): ?string
    {
        // Versuch 1: HLS-Stream via ffmpeg (kein Auth nötig für die meisten Videos)
        $hlsUrl = "https://video.mediadelivery.net/{$guid}/playlist.m3u8";
        $err    = $this->extractViaFfmpeg($hlsUrl, $tmpFile);
        if (!$err && file_exists($tmpFile) && filesize($tmpFile) > 1000) {
            return null; // Erfolg
        }
        if (file_exists($tmpFile)) @unlink($tmpFile);

        // Versuch 2: Direkte MP4-URL via ffmpeg
        $mp4Url = "https://video.mediadelivery.net/{$guid}/play_720p.mp4";
        $err    = $this->extractViaFfmpeg($mp4Url, $tmpFile);
        if (!$err && file_exists($tmpFile) && filesize($tmpFile) > 1000) {
            return null; // Erfolg
        }
        if (file_exists($tmpFile)) @unlink($tmpFile);

        // Versuch 3: Bunny Stream API (benötigt Library API-Key + Library-ID)
        if ($libId) {
            $bunnyKey = $this->getBunnyKey($user);
            if ($bunnyKey) {
                $err = $this->extractViaBunnyApi($guid, $libId, $bunnyKey, $tmpFile);
                if (!$err && file_exists($tmpFile) && filesize($tmpFile) > 1000) {
                    return null; // Erfolg
                }
                if (file_exists($tmpFile)) @unlink($tmpFile);
            }
        }

        return 'Bunny.net Video konnte nicht heruntergeladen werden. Bitte prüfe ob ffmpeg installiert ist und das Video öffentlich zugänglich ist.';
    }

    private function extractViaFfmpeg(string $inputUrl, string $outputMp3): ?string
    {
        $ffmpeg = trim(shell_exec('which ffmpeg') ?: '');
        if (empty($ffmpeg)) return 'ffmpeg nicht installiert (sudo apt install ffmpeg)';

        $cmd = sprintf(
            '%s -y -i %s -vn -acodec libmp3lame -q:a 5 -ar 16000 -ac 1 %s 2>&1',
            escapeshellarg($ffmpeg),
            escapeshellarg($inputUrl),
            escapeshellarg($outputMp3)
        );
        $out = shell_exec($cmd . ' &>/dev/null; echo $?');
        $exit = (int) trim($out ?? '1');
        return $exit === 0 ? null : 'ffmpeg Fehler (Exit ' . $exit . ')';
    }

    private function extractViaBunnyApi(string $guid, string $libId, string $apiKey, string $tmpFile): ?string
    {
        // Bunny Stream API: Video-Info laden
        $infoUrl = "https://video.bunnycdn.com/library/{$libId}/videos/{$guid}";
        $ch = curl_init($infoUrl);
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => ["AccessKey: {$apiKey}", "Accept: application/json"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200) {
            return "Bunny API Fehler: HTTP $code — API-Key prüfen";
        }

        $info = json_decode($body, true);
        // CDN-Hostname aus API-Antwort oder Standard
        $cdnHost = $info['storageZoneName'] ?? null;
        $downloadUrl = $cdnHost
            ? "https://{$cdnHost}.b-cdn.net/{$guid}/play_720p.mp4"
            : "https://video.mediadelivery.net/{$guid}/play_720p.mp4";

        // Video herunterladen und in MP3 konvertieren
        return $this->extractViaFfmpeg($downloadUrl, $tmpFile);
    }

    // ─── yt-dlp Fallback (für Nicht-Bunny-URLs) ───────────────────────────────

    private function extractViaYtdlp(string $videoUrl, string $tmpFile): ?string
    {
        $ytdlp = '/usr/local/bin/yt-dlp';
        if (!file_exists($ytdlp)) $ytdlp = trim(shell_exec('which yt-dlp') ?: '');
        if (empty($ytdlp)) return 'yt-dlp nicht installiert';

        $cmd = escapeshellcmd($ytdlp)
            . ' --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M'
            . ' -o ' . escapeshellarg($tmpFile)
            . ' ' . escapeshellarg($videoUrl) . ' 2>&1';
        shell_exec($cmd);

        // yt-dlp hängt manchmal .mp3.mp3 an
        if (!file_exists($tmpFile) && file_exists($tmpFile . '.mp3')) {
            rename($tmpFile . '.mp3', $tmpFile);
        }
        return file_exists($tmpFile) ? null : 'yt-dlp: Kein Audio extrahiert';
    }

    // ─── Whisper API ──────────────────────────────────────────────────────────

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
            CURLOPT_TIMEOUT        => 180,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) throw new \RuntimeException("Verbindungsfehler: $err");
        if ($code >= 400) {
            throw new \RuntimeException(json_decode($body, true)['error']['message'] ?? "HTTP $code");
        }
        return trim($body);
    }

    // ─── API-Keys ─────────────────────────────────────────────────────────────

    private function getOpenAiKey(object $user): ?string
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $row = $this->db->queryOne(
                "SELECT wai.api_key_enc FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = 'openai' AND wai.active = 1 LIMIT 1",
                [$webappId]
            );
            if ($row && !empty($row->api_key_enc)) {
                try { $k = EncryptionService::getInstance()->decryptSafe($row->api_key_enc); if ($k) return $k; } catch (\Exception $e) {}
            }
        }
        return getenv('OPENAI_API_KEY') ?: null;
    }

    private function getBunnyKey(object $user): ?string
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $row = $this->db->queryOne(
                "SELECT wai.api_key_enc FROM webapp_api_integrations wai
                 JOIN api_providers ap ON ap.id = wai.provider_id
                 WHERE wai.webapp_id = ? AND ap.slug = 'bunny' AND wai.active = 1 LIMIT 1",
                [$webappId]
            );
            if ($row && !empty($row->api_key_enc)) {
                try { $k = EncryptionService::getInstance()->decryptSafe($row->api_key_enc); if ($k) return $k; } catch (\Exception $e) {}
            }
        }
        return getenv('BUNNY_API_KEY') ?: null;
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function saveVttFile(int $videoId, string $vttContent): string
    {
        $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
        $dir     = $docRoot . "/uploads/subtitles/{$videoId}";
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        file_put_contents("{$dir}/subtitle.vtt", $vttContent);
        return "/uploads/subtitles/{$videoId}/subtitle.vtt";
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

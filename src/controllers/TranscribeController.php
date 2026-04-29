<?php
/**
 * glulando.de — Transcribe Controller v3.5
 * v3.5: ffmpeg sendet AccessKey-Header beim vz-CDN Host. Behebt HTTP 401
 *       wenn Bunny Pull Zone nicht anonym durchlässt. iframe.mediadelivery
 *       und video.mediadelivery bleiben header-frei (öffentliche Hosts).
 * v3.4: getBunnyConfig() nutzt IntegrationKeyHelper (Platform-Fallback).
 * v3.3: Library-spezifischer CDN-Hostname aus config_json
 * v3.2: stderr Capture, alle Resolutions aus Bunny API
 * v3.1: Sets rag_ingested=1 after RAG ingest
 * v3.0: Bunny.net URL-Handling
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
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
        $user     = $this->getAuthUser();
        $input    = json_decode(file_get_contents('php://input'), true) ?: [];
        $videoUrl = trim($input['video_url'] ?? '');
        $videoId  = (int) ($input['video_id'] ?? 0);

        if (empty($videoUrl)) {
            Response::error('video_url ist erforderlich.', 422);
        }

        $apiKey = $this->getOpenAiKey($user);
        if (!$apiKey) {
            Response::error('Kein OpenAI API-Key konfiguriert. Bitte unter Integrationen eintragen.', 400);
        }

        $tmpFile   = sys_get_temp_dir() . '/gl_audio_' . uniqid() . '.mp3';
        $error     = null;
        $bunnyInfo = $this->parseBunnyUrl($videoUrl);
        if ($bunnyInfo) {
            [$guid, $libId] = $bunnyInfo;
            $error = $this->extractBunnyAudio($guid, $libId, $tmpFile);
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
            Response::error('Audio zu gross (max 25 MB). Bitte kürzeres Video wählen.', 400);
            return;
        }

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

        $vttUrl      = null;
        $ragIngested = false;

        if ($videoId > 0) {
            $vttUrl = $this->saveVttFile($videoId, $vttContent);
            $this->db->execute(
                "UPDATE course_videos SET transcript = ?, subtitle_vtt_url = ?, rag_ingested = 0 WHERE id = ?",
                [mb_substr($transcript, 0, 60000), $vttUrl, $videoId]
            );
            $courseRow = $this->db->queryOne(
                "SELECT cv.title as lesson_title, c.title as course_title, c.webapp_id
                 FROM course_videos cv JOIN courses c ON c.id = cv.course_id WHERE cv.id = ?",
                [$videoId]
            );
            if ($courseRow) {
                $ragIngested = $this->ingestRag((int) $courseRow->webapp_id, $courseRow->course_title, $courseRow->lesson_title, $transcript);
                if ($ragIngested) $this->db->execute("UPDATE course_videos SET rag_ingested = 1 WHERE id = ?", [$videoId]);
            }
        } else {
            $webappId = $GLOBALS['webapp_id'] ?? null;
            if ($webappId) {
                $lessonLabel = basename(parse_url($videoUrl, PHP_URL_PATH) ?? 'Video');
                $ragIngested = $this->ingestRag((int) $webappId, 'Kurs', $lessonLabel, $transcript);
            }
        }

        Response::success([
            'transcript' => $transcript, 'vtt_url' => $vttUrl, 'length' => mb_strlen($transcript),
            'saved_to_db' => $videoId > 0, 'rag_ingested' => $ragIngested, 'audio_size' => $fileSize,
        ], 'Transkript erstellt.');
    }

    // ─── RAG Ingest ──────────────────────────────────────────────────────────

    private function ingestRag(int $webappId, string $courseTitle, string $lessonTitle, string $transcript): bool
    {
        try {
            $rag   = new RagService();
            $text  = "[KURS-TRANSKRIPT]\nKurs: {$courseTitle}\nLektion: {$lessonTitle}\n\n" . mb_substr($transcript, 0, 60000);
            $title = "Transkript: {$courseTitle} \xe2\x80\x94 {$lessonTitle}";
            $rag->ingestText($webappId, $title, $text);
            return true;
        } catch (\Exception $e) {
            error_log("TranscribeController RAG: " . $e->getMessage());
            return false;
        }
    }

    // ─── Bunny URL Parser ─────────────────────────────────────────────────────

    private function parseBunnyUrl(string $url): ?array
    {
        if (preg_match('~iframe\.mediadelivery\.net/embed/(\d+)/([a-f0-9-]{36})~i', $url, $m)) return [$m[2], $m[1]];
        if (preg_match('~mediadelivery\.net/([a-f0-9-]{36})~i', $url, $m)) return [$m[1], null];
        if (preg_match('~b-cdn\.net/([a-f0-9-]{36})~i', $url, $m)) return [$m[1], null];
        return null;
    }

    // ─── Bunny Audio Extraktion ───────────────────────────────────────────────

    private function extractBunnyAudio(string $guid, ?string $libId, string $tmpFile): ?string
    {
        $errors = [];
        $resolutions = ['720p', '480p', '360p', '240p', '1080p'];
        $ffmpeg = $this->findFfmpeg();
        if (!$ffmpeg) return 'ffmpeg ist auf dem Server nicht installiert. Bitte via SSH: sudo apt install ffmpeg';

        [$bunnyKey, $cdnHost, $cfgLibId] = $this->getBunnyConfig();
        if (!$libId && $cfgLibId) $libId = $cfgLibId;

        // 1. Bunny API für verfügbare Resolutions
        if ($libId && $bunnyKey) {
            $ch = curl_init("https://video.bunnycdn.com/library/{$libId}/videos/{$guid}");
            curl_setopt_array($ch, [CURLOPT_HTTPHEADER => ["AccessKey: {$bunnyKey}", "Accept: application/json"], CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
            $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code === 200) {
                $info = json_decode($body, true);
                if (!empty($info['availableResolutions'])) {
                    $available = array_map('trim', explode(',', $info['availableResolutions']));
                    $resolutions = array_values(array_unique(array_merge($available, $resolutions)));
                }
            } elseif ($code === 404) {
                return "Video nicht in Bunny Library {$libId} gefunden (GUID {$guid}).";
            } else { $errors[] = "BunnyAPI:HTTP{$code}"; }
        }

        // Hosts mit Priorität: library-CDN zuerst (mit AccessKey), dann anonyme Fallbacks
        $hosts = [];
        if ($cdnHost) $hosts[] = $cdnHost;
        $hosts[] = 'iframe.mediadelivery.net';
        $hosts[] = 'video.mediadelivery.net';

        $failures401or403 = 0; $totalAttempts = 0;

        // 2. HLS + MP4 über alle Hosts / Resolutions
        // v3.5: AccessKey-Header NUR für vz-CDN Host (Bunny eigene Pull Zone)
        foreach ($hosts as $host) {
            $headers = ($host === $cdnHost && $bunnyKey) ? ['AccessKey' => $bunnyKey] : null;

            // HLS
            $err = $this->extractViaFfmpeg($ffmpeg, "https://{$host}/{$guid}/playlist.m3u8", $tmpFile, $headers);
            $totalAttempts++;
            if ($err === null) return null;
            if (stripos($err, '401') !== false || stripos($err, '403') !== false) $failures401or403++;
            $errors[] = "HLS@" . substr($host, 0, 14) . ":" . $err;

            // MP4
            foreach ($resolutions as $res) {
                $err = $this->extractViaFfmpeg($ffmpeg, "https://{$host}/{$guid}/play_{$res}.mp4", $tmpFile, $headers);
                $totalAttempts++;
                if ($err === null) return null;
                if (stripos($err, '401') !== false || stripos($err, '403') !== false) $failures401or403++;
            }
        }

        $tokenAuthLikely = $totalAttempts > 0 && ($failures401or403 / $totalAttempts) > 0.5;
        $hint = $tokenAuthLikely
            ? 'Token-Authentication aktiv. Im Bunny Dashboard → Stream → Library → API → "Token Authentication" deaktivieren.'
            : (!$cdnHost
                ? 'CDN-Hostname fehlt in Integration (config_json.cdn_hostname, z.B. vz-xxx.b-cdn.net).'
                : '"Allow Direct Play" + "Enable MP4 Fallback" in Bunny Library aktivieren.');
        $diag = $errors ? ' [' . implode(' | ', array_slice($errors, 0, 2)) . ']' : '';
        return 'Bunny Download fehlgeschlagen. ' . $hint . $diag;
    }

    /**
     * v3.5: Optionale HTTP-Header für ffmpeg input (z.B. AccessKey für Bunny CDN)
     */
    private function extractViaFfmpeg(string $ffmpeg, string $inputUrl, string $outputMp3, ?array $headers = null): ?string
    {
        if (file_exists($outputMp3)) @unlink($outputMp3);
        $errFile = $outputMp3 . '.err';

        $headersArg = '';
        if ($headers) {
            $hdrStr = '';
            foreach ($headers as $k => $v) {
                $hdrStr .= "{$k}: {$v}\r\n";
            }
            $headersArg = '-headers ' . escapeshellarg($hdrStr) . ' ';
        }

        $cmd = sprintf('%s -y %s-i %s -vn -acodec libmp3lame -q:a 5 -ar 16000 -ac 1 %s 2>%s',
            escapeshellarg($ffmpeg), $headersArg, escapeshellarg($inputUrl),
            escapeshellarg($outputMp3), escapeshellarg($errFile));

        $exitCode = 0; $outLines = [];
        exec($cmd . '; echo $?', $outLines, $exitCode);
        $exit = (int) trim(end($outLines) ?: '1');

        if ($exit === 0 && file_exists($outputMp3) && filesize($outputMp3) > 1000) {
            @unlink($errFile);
            return null;
        }
        if (file_exists($outputMp3)) @unlink($outputMp3);
        $stderr = file_exists($errFile) ? file_get_contents($errFile) : '';
        @unlink($errFile);

        if (stripos($stderr, '401') !== false) return '401';
        if (stripos($stderr, '403') !== false) return '403';
        if (stripos($stderr, '404') !== false) return '404';
        if (stripos($stderr, 'connection refused') !== false) return 'ConnRefused';
        if (preg_match('/HTTP error (\d{3})/', $stderr, $m)) return "HTTP{$m[1]}";
        return 'Exit' . $exit;
    }

    private function findFfmpeg(): ?string
    {
        foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'] as $p) if (is_executable($p)) return $p;
        $f = trim(shell_exec('which ffmpeg 2>/dev/null') ?: '');
        return $f !== '' ? $f : null;
    }

    // ─── yt-dlp Fallback ─────────────────────────────────────────────────────

    private function extractViaYtdlp(string $videoUrl, string $tmpFile): ?string
    {
        $ytdlp = '/usr/local/bin/yt-dlp';
        if (!file_exists($ytdlp)) $ytdlp = trim(shell_exec('which yt-dlp') ?: '');
        if (empty($ytdlp)) return 'yt-dlp nicht installiert';
        $cmd = escapeshellcmd($ytdlp) . ' --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M -o ' . escapeshellarg($tmpFile) . ' ' . escapeshellarg($videoUrl) . ' 2>&1';
        shell_exec($cmd);
        if (!file_exists($tmpFile) && file_exists($tmpFile . '.mp3')) rename($tmpFile . '.mp3', $tmpFile);
        return file_exists($tmpFile) ? null : 'yt-dlp: Kein Audio extrahiert';
    }

    // ─── Whisper API ──────────────────────────────────────────────────────────

    private function callWhisper(string $audioPath, string $apiKey, string $format): string
    {
        $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['file' => new \CURLFile($audioPath, 'audio/mpeg', 'audio.mp3'), 'model' => 'whisper-1', 'response_format' => $format],
            CURLOPT_HTTPHEADER => ["Authorization: Bearer $apiKey"],
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 180,
        ]);
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($err) throw new \RuntimeException("Verbindungsfehler: $err");
        if ($code >= 400) throw new \RuntimeException(json_decode($body, true)['error']['message'] ?? "HTTP $code");
        return trim($body);
    }

    // ─── API-Keys + Config ────────────────────────────────────────────────────

    private function getOpenAiKey(object $user): ?string
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            try {
                $k = IntegrationKeyHelper::getKey('openai', (int)$webappId);
                if (!empty($k)) return $k;
            } catch (\RuntimeException $e) { /* fall through */ }
        }
        return getenv('OPENAI_API_KEY') ?: null;
    }

    /** @return array{0:?string,1:?string,2:?string} [apiKey, cdnHostname, libraryId] */
    private function getBunnyConfig(): array
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $cfg = IntegrationKeyHelper::getBunnyConfig((int)$webappId);
            if (!empty($cfg['library_api_key']) && !empty($cfg['library_id'])) {
                return [
                    $cfg['library_api_key'],
                    $cfg['cdn_hostname'] ?: null,
                    (string)$cfg['library_id'],
                ];
            }
        }
        return [getenv('BUNNY_API_KEY') ?: null, null, null];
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

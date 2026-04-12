<?php
/**
 * glulando — Auto-Transcribe CLI Script v3.0
 * v3.0: + Bunny.net HLS via ffmpeg + RAG-Ingest nach Transkription
 * v2.1: Schreibt Transkripte auch in course_videos.transcript
 * v2.0: Unterstuetzt BEIDE video_ids Formate
 *
 * Usage: php scripts/auto-transcribe.php <course_id>
 */

$courseId = (int) ($argv[1] ?? 0);
if (!$courseId) { echo "Usage: php auto-transcribe.php <course_id>\n"; exit(1); }

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$envPath = $root . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        $val = trim(trim(substr($line, $pos + 1)), '"\'');
        putenv("$key=$val");
    }
}

$db = \Glulando\Core\Database::getInstance();

$course = $db->queryOne(
    "SELECT c.video_ids, c.webapp_id, c.title as course_title FROM courses c WHERE c.id = ?",
    [$courseId]
);
if (!$course) { echo "Kurs $courseId nicht gefunden.\n"; exit(1); }

$webappId     = (int) $course->webapp_id;
$courseTitle  = $course->course_title ?? "Kurs $courseId";
$videos       = json_decode($course->video_ids ?? '[]', true) ?: [];

$isIntegerFormat = !empty($videos) && !is_array($videos[0]) && is_numeric($videos[0]);

if ($isIntegerFormat) {
    echo "Format: Integer-IDs — lade aus course_videos...\n";
    $videoRows = $db->query(
        "SELECT id, title, video_url, transcript FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC",
        [$courseId]
    );
    $videos = [];
    foreach ($videoRows as $row) {
        $videos[] = [
            'id'         => 'v' . $row->id,
            'db_id'      => (int) $row->id,
            'title'      => $row->title ?? 'Unbekannt',
            'video_url'  => $row->video_url ?? '',
            'transcript' => $row->transcript ?? '',
        ];
    }
}

// Relationale Videos ohne Transkript (immer pruefen)
$relVideos = $db->query(
    "SELECT id, title, video_url FROM course_videos WHERE course_id = ? AND video_url != '' AND (transcript IS NULL OR transcript = '') ORDER BY sort_order ASC",
    [$courseId]
);
$relNeedsTranscript = [];
foreach ($relVideos as $rv) {
    $relNeedsTranscript[(int) $rv->id] = ['url' => $rv->video_url, 'title' => $rv->title ?? 'Lektion'];
}

// API-Key laden
$apiKey = null;
$row = $db->queryOne(
    "SELECT wai.api_key_enc FROM webapp_api_integrations wai
     JOIN api_providers ap ON ap.id = wai.provider_id
     WHERE wai.webapp_id = ? AND ap.slug = 'openai' AND wai.active = 1 LIMIT 1",
    [$webappId]
);
if ($row && !empty($row->api_key_enc)) {
    try { $apiKey = \Glulando\Services\EncryptionService::getInstance()->decryptSafe($row->api_key_enc); } catch (\Exception $e) {}
}
if (!$apiKey) $apiKey = getenv('OPENAI_API_KEY') ?: null;
if (!$apiKey) { echo "Kein OpenAI API-Key gefunden.\n"; exit(1); }

echo "Kurs $courseId («{$courseTitle}»): " . count($videos) . " JSON-Videos, " . count($relNeedsTranscript) . " relational ohne Transkript\n";

$changed = false;

// JSON-Format Lektionen
foreach ($videos as $i => &$v) {
    if (!is_array($v)) continue;
    $url = $v['video_url'] ?? '';
    if (!$url || !empty($v['transcript'])) {
        echo "  [$i] Skip: " . ($v['title'] ?? '?') . "\n";
        continue;
    }
    $transcript = doTranscribe($url, $v['title'] ?? "Video $i", $apiKey, $i);
    if ($transcript) {
        $v['transcript'] = $transcript;
        $changed = true;
        $dbId = $v['db_id'] ?? null;
        if ($dbId) {
            $db->execute("UPDATE course_videos SET transcript = ? WHERE id = ?", [$transcript, $dbId]);
            unset($relNeedsTranscript[$dbId]);
            echo "    + DB gespeichert (ID $dbId)\n";
        }
        ingestRag($webappId, $courseTitle, $v['title'] ?? "Lektion", $transcript);
    }
}
unset($v);

// Relationale Videos ohne Transkript
foreach ($relNeedsTranscript as $cvId => $info) {
    echo "  [rel:$cvId] Transkribiere: {$info['title']} ...\n";
    $transcript = doTranscribe($info['url'], $info['title'], $apiKey, "r$cvId");
    if ($transcript) {
        $db->execute("UPDATE course_videos SET transcript = ? WHERE id = ?", [$transcript, $cvId]);
        echo "    + DB gespeichert (ID $cvId)\n";
        ingestRag($webappId, $courseTitle, $info['title'], $transcript);
    }
}

if ($changed) {
    $db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($videos), $courseId]);
    echo "courses.video_ids aktualisiert.\n";
}

echo "Fertig.\n";

// ─── Transkription ─────────────────────────────────────────────────────────

function doTranscribe(string $url, string $title, string $apiKey, $idx): ?string
{
    echo "  [$idx] Transkribiere: $title ...\n";
    $tmp = sys_get_temp_dir() . '/gl_cli_' . uniqid() . '.mp3';

    // Bunny.net → ffmpeg (HLS oder MP4)
    $bunnyGuid = parseBunnyGuid($url);
    if ($bunnyGuid) {
        $err = extractBunnyAudio($bunnyGuid, $tmp);
    } else {
        $err = extractViaYtdlp($url, $tmp);
    }

    if ($err || !file_exists($tmp)) {
        echo "    FEHLER Audio: " . ($err ?? 'Datei fehlt') . "\n";
        return null;
    }
    if (!file_exists($tmp) && file_exists($tmp . '.mp3')) rename($tmp . '.mp3', $tmp);

    $size = filesize($tmp);
    echo "    Audio: $size bytes\n";
    if ($size < 100) { @unlink($tmp); echo "    FEHLER: Audio zu klein\n"; return null; }
    if ($size > 25 * 1024 * 1024) { @unlink($tmp); echo "    FEHLER: Zu gross (>25MB)\n"; return null; }

    $transcript = callWhisper($tmp, $apiKey);
    @unlink($tmp);

    if (!$transcript) return null;
    echo "    OK: " . mb_strlen($transcript) . " Zeichen\n";
    return $transcript;
}

function parseBunnyGuid(string $url): ?string
{
    if (preg_match('~iframe\.mediadelivery\.net/embed/\d+/([a-f0-9-]{36})~i', $url, $m)) return $m[1];
    if (preg_match('~video\.mediadelivery\.net/([a-f0-9-]{36})~i', $url, $m)) return $m[1];
    return null;
}

function extractBunnyAudio(string $guid, string $tmpFile): ?string
{
    // Versuch 1: HLS
    $hlsUrl = "https://video.mediadelivery.net/{$guid}/playlist.m3u8";
    $err = extractViaFfmpeg($hlsUrl, $tmpFile);
    if (!$err && file_exists($tmpFile) && filesize($tmpFile) > 1000) return null;
    if (file_exists($tmpFile)) @unlink($tmpFile);

    // Versuch 2: MP4
    $mp4Url = "https://video.mediadelivery.net/{$guid}/play_720p.mp4";
    $err = extractViaFfmpeg($mp4Url, $tmpFile);
    if (!$err && file_exists($tmpFile) && filesize($tmpFile) > 1000) return null;
    if (file_exists($tmpFile)) @unlink($tmpFile);

    return 'Bunny Audio nicht zugaenglich (ffmpeg fehlgeschlagen)';
}

function extractViaFfmpeg(string $inputUrl, string $outputMp3): ?string
{
    $ffmpeg = trim(shell_exec('which ffmpeg') ?: '');
    if (empty($ffmpeg)) return 'ffmpeg nicht installiert';
    $cmd = sprintf(
        '%s -y -i %s -vn -acodec libmp3lame -q:a 5 -ar 16000 -ac 1 %s > /dev/null 2>&1; echo $?',
        escapeshellarg($ffmpeg),
        escapeshellarg($inputUrl),
        escapeshellarg($outputMp3)
    );
    $exit = (int) trim(shell_exec($cmd) ?? '1');
    return $exit === 0 ? null : "ffmpeg Exit $exit";
}

function extractViaYtdlp(string $url, string $tmpFile): ?string
{
    $ytdlp = '/usr/local/bin/yt-dlp';
    if (!file_exists($ytdlp)) $ytdlp = trim(shell_exec('which yt-dlp') ?: '');
    if (empty($ytdlp)) return 'yt-dlp nicht installiert';
    $cmd = escapeshellcmd($ytdlp)
        . ' --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M'
        . ' -o ' . escapeshellarg($tmpFile)
        . ' ' . escapeshellarg($url) . ' 2>&1';
    shell_exec($cmd);
    if (!file_exists($tmpFile) && file_exists($tmpFile . '.mp3')) rename($tmpFile . '.mp3', $tmpFile);
    return file_exists($tmpFile) ? null : 'yt-dlp: kein Audio';
}

function callWhisper(string $audioPath, string $apiKey): ?string
{
    $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => [
            'file'            => new \CURLFile($audioPath, 'audio/mpeg', 'audio.mp3'),
            'model'           => 'whisper-1',
            'language'        => 'de',
            'response_format' => 'text',
        ],
        CURLOPT_HTTPHEADER     => ["Authorization: Bearer $apiKey"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 180,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code >= 400) { echo "    Whisper HTTP $code: $body\n"; return null; }
    $t = trim($body);
    return !empty($t) ? $t : null;
}

// ─── RAG-Ingest ───────────────────────────────────────────────────────────

function ingestRag(int $webappId, string $courseTitle, string $lessonTitle, string $transcript): void
{
    try {
        $rag = new \Glulando\Services\RagService();
        $text = "[KURS-TRANSKRIPT]\nKurs: {$courseTitle}\nLektion: {$lessonTitle}\n\n" . mb_substr($transcript, 0, 60000);
        $rag->ingestText($webappId, "Transkript: {$courseTitle} \xe2\x80\x94 {$lessonTitle}", $text);
        echo "    + RAG ingested (webapp $webappId)\n";
    } catch (\Exception $e) {
        echo "    RAG Fehler: " . $e->getMessage() . "\n";
    }
}

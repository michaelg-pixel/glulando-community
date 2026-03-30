<?php
/**
 * glulando — Auto-Transcribe CLI Script v2.1
 * v2.1: Schreibt Transkripte auch in course_videos.transcript (relationale Tabelle)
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

$course = $db->queryOne("SELECT c.video_ids, c.webapp_id FROM courses c WHERE c.id = ?", [$courseId]);
if (!$course) { echo "Kurs $courseId nicht gefunden.\n"; exit(1); }

$videos = json_decode($course->video_ids ?? '[]', true) ?: [];
$webappId = (int) $course->webapp_id;

$isIntegerFormat = !empty($videos) && !is_array($videos[0]) && is_numeric($videos[0]);

if ($isIntegerFormat) {
    echo "Format: Integer-IDs (KI-Pipeline) — lade aus course_videos...\n";
    $videoRows = $db->query(
        "SELECT id, title, video_url, description, transcript FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC",
        [$courseId]
    );
    $videos = [];
    foreach ($videoRows as $row) {
        $videos[] = [
            'id' => 'v' . $row->id,
            'db_id' => (int) $row->id,
            'title' => $row->title ?? 'Unbekannt',
            'video_url' => $row->video_url ?? '',
            'description' => $row->description ?? '',
            'transcript' => $row->transcript ?? '',
        ];
    }
}

// Auch relationale Videos ohne Transkript pruefen
$relVideos = $db->query(
    "SELECT id, video_url, transcript FROM course_videos WHERE course_id = ? AND video_url != '' AND (transcript IS NULL OR transcript = '') ORDER BY sort_order ASC",
    [$courseId]
);
$relNeedsTranscript = [];
foreach ($relVideos as $rv) {
    $relNeedsTranscript[(int) $rv->id] = $rv->video_url;
}

$apiKey = null;
$row = $db->queryOne(
    "SELECT wai.api_key_enc FROM webapp_api_integrations wai
     JOIN api_providers ap ON ap.id = wai.provider_id
     WHERE wai.webapp_id = ? AND ap.slug = 'openai' AND wai.active = 1 LIMIT 1",
    [$webappId]
);
if ($row && !empty($row->api_key_enc)) {
    try {
        $apiKey = \Glulando\Services\EncryptionService::getInstance()->decryptSafe($row->api_key_enc);
    } catch (\Exception $e) {
        echo "Decrypt error: " . $e->getMessage() . "\n";
    }
}
if (!$apiKey) $apiKey = getenv('OPENAI_API_KEY') ?: null;
if (!$apiKey) { echo "Kein OpenAI API-Key gefunden.\n"; exit(1); }

echo "Kurs $courseId: " . count($videos) . " Videos (JSON), " . count($relNeedsTranscript) . " ohne Transkript (relational), Key: " . substr($apiKey, 0, 8) . "...\n";

$changed = false;
foreach ($videos as $i => &$v) {
    if (!is_array($v)) continue;
    $url = $v['video_url'] ?? '';
    if (!$url || !empty($v['transcript'])) {
        echo "  [$i] Skip: " . ($v['title'] ?? '?') . (empty($v['transcript']) ? ' (keine URL)' : ' (hat Transkript)') . "\n";
        continue;
    }

    $transcript = transcribeVideo($url, $v['title'] ?? "Video $i", $apiKey, $i);
    if ($transcript) {
        $v['transcript'] = $transcript;
        $changed = true;

        // Auch in course_videos.transcript schreiben
        $dbId = $v['db_id'] ?? null;
        if ($dbId) {
            $db->execute("UPDATE course_videos SET transcript = ? WHERE id = ?", [$transcript, $dbId]);
            unset($relNeedsTranscript[$dbId]);
            echo "    + course_videos.transcript gespeichert (ID $dbId)\n";
        }
    }
}
unset($v);

// Relationale Videos die nicht im JSON waren
foreach ($relNeedsTranscript as $cvId => $videoUrl) {
    echo "  [rel:$cvId] Transkribiere: $videoUrl ...\n";
    $transcript = transcribeVideo($videoUrl, "cv$cvId", $apiKey, "r$cvId");
    if ($transcript) {
        $db->execute("UPDATE course_videos SET transcript = ? WHERE id = ?", [$transcript, $cvId]);
        echo "    + course_videos.transcript gespeichert (ID $cvId)\n";
    }
}

if ($changed) {
    $db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($videos), $courseId]);
    echo "courses.video_ids aktualisiert.\n";
} else {
    echo "Keine JSON-Aenderungen.\n";
}

echo "Fertig.\n";

function transcribeVideo(string $url, string $title, string $apiKey, $idx): ?string
{
    echo "  [$idx] Transkribiere: $title ...\n";

    $tmp = sys_get_temp_dir() . '/gl_cli_' . uniqid() . '.mp3';
    $cmd = '/usr/local/bin/yt-dlp --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url) . ' 2>&1';
    $out = shell_exec($cmd);

    if (!file_exists($tmp) && file_exists($tmp . '.mp3')) rename($tmp . '.mp3', $tmp);
    if (!file_exists($tmp)) { echo "    FEHLER: Audio nicht extrahiert. $out\n"; return null; }

    $size = filesize($tmp);
    echo "    Audio: $size bytes\n";
    if ($size > 25 * 1024 * 1024) { unlink($tmp); echo "    FEHLER: Zu gross\n"; return null; }

    $ch = curl_init('https://api.openai.com/v1/audio/transcriptions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'file' => new \CURLFile($tmp, 'audio/mpeg', 'audio.mp3'),
            'model' => 'whisper-1',
            'language' => 'de',
            'response_format' => 'text',
        ],
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $apiKey"],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 120,
    ]);
    $body = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    unlink($tmp);

    if ($code >= 400) { echo "    FEHLER: Whisper HTTP $code — $body\n"; return null; }

    $transcript = trim($body);
    if (empty($transcript)) { echo "    FEHLER: Leeres Transkript\n"; return null; }

    echo "    OK: " . mb_strlen($transcript) . " Zeichen\n";
    return $transcript;
}

<?php
/**
 * glulando — Auto-Transcribe CLI Script
 * Usage: php scripts/auto-transcribe.php <course_id>
 * Runs yt-dlp + Whisper for all lessons without transcript
 */

$courseId = (int) ($argv[1] ?? 0);
if (!$courseId) { echo "Usage: php auto-transcribe.php <course_id>\n"; exit(1); }

// Bootstrap
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// .env laden (nativ, kein vlucas)
$envPath = $root . '/.env';
if (file_exists($envPath)) {
    foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $pos = strpos($line, '=');
        if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        $val = trim(substr($line, $pos + 1));
        $val = trim($val, '"\'');
        putenv("$key=$val");
    }
}

// DB verbinden
$db = \Glulando\Core\Database::getInstance();

// Kurs laden
$course = $db->queryOne("SELECT c.video_ids, c.webapp_id FROM courses c WHERE c.id = ?", [$courseId]);
if (!$course) { echo "Kurs $courseId nicht gefunden.\n"; exit(1); }

$videos = json_decode($course->video_ids ?? '[]', true) ?: [];
$webappId = (int) $course->webapp_id;

// OpenAI Key holen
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

echo "Kurs $courseId: " . count($videos) . " Videos, Key: " . substr($apiKey, 0, 8) . "...\n";

$changed = false;
foreach ($videos as $i => &$v) {
    if (!is_array($v)) continue;
    $url = $v['video_url'] ?? '';
    if (!$url || !empty($v['transcript'])) {
        echo "  [$i] Skip: " . ($v['title'] ?? '?') . (empty($v['transcript']) ? ' (keine URL)' : ' (hat Transkript)') . "\n";
        continue;
    }

    echo "  [$i] Transkribiere: {$v['title']} ...\n";

    // yt-dlp
    $tmp = sys_get_temp_dir() . '/gl_cli_' . uniqid() . '.mp3';
    $cmd = '/usr/local/bin/yt-dlp --no-warnings -q -x --audio-format mp3 --audio-quality 5 --max-filesize 25M -o ' . escapeshellarg($tmp) . ' ' . escapeshellarg($url) . ' 2>&1';
    $out = shell_exec($cmd);

    if (!file_exists($tmp) && file_exists($tmp . '.mp3')) rename($tmp . '.mp3', $tmp);
    if (!file_exists($tmp)) { echo "    FEHLER: Audio nicht extrahiert. $out\n"; continue; }

    $size = filesize($tmp);
    echo "    Audio: $size bytes\n";

    if ($size > 25 * 1024 * 1024) { unlink($tmp); echo "    FEHLER: Zu gross\n"; continue; }

    // Whisper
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

    if ($code >= 400) { echo "    FEHLER: Whisper HTTP $code — $body\n"; continue; }

    $transcript = trim($body);
    if (empty($transcript)) { echo "    FEHLER: Leeres Transkript\n"; continue; }

    $v['transcript'] = $transcript;
    $changed = true;
    echo "    OK: " . mb_strlen($transcript) . " Zeichen\n";
}
unset($v);

if ($changed) {
    $db->execute("UPDATE courses SET video_ids = ? WHERE id = ?", [json_encode($videos), $courseId]);
    echo "DB aktualisiert.\n";
} else {
    echo "Keine Aenderungen.\n";
}

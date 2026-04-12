<?php
/**
 * glulando.de — PPTX Background Image Generator v1.1
 * v1.1: .env laden, stderr trennen, set_time_limit
 * Laeuft im Hintergrund nach Upload, generiert Slide-Bilder via LibreOffice
 * Usage: php8.5 scripts/pptx-bg-images.php <job_id> <webapp_id>
 */

if (php_sapi_name() !== 'cli') { exit('CLI only'); }
if ($argc < 3) { exit("Usage: php8.5 pptx-bg-images.php <job_id> <webapp_id>\n"); }

$jobId = (int)$argv[1];
$wid   = (int)$argv[2];
if ($jobId < 1 || $wid < 1) { exit("Invalid args\n"); }

set_time_limit(600);
ignore_user_abort(true);

$root = dirname(__DIR__);

// .env laden
$envFile = $root . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

require_once $root . '/vendor/autoload.php';
$_SERVER['DOCUMENT_ROOT'] = $root . '/public';

$db = \Glulando\Core\Database::getInstance();

$job = $db->queryOne("SELECT payload FROM async_jobs WHERE id=? AND webapp_id=?", [$jobId, $wid]);
if (!$job) { echo "[BG] Job {$jobId} nicht gefunden\n"; exit(1); }

$payload  = json_decode($job->payload, true) ?: [];
$filePath = $payload['file_path'] ?? '';
if (!$filePath || !file_exists($filePath)) { echo "[BG] PPTX nicht gefunden: {$filePath}\n"; exit(1); }

$od = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/slides/{$jobId}";
if (!is_dir($od)) mkdir($od, 0755, true);

$script = $root . '/scripts/parse-pptx.py';

echo "[BG] Starte LibreOffice fuer Job {$jobId}...\n";

// stdout/stderr trennen damit JSON sauber bleibt
$descriptors = [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']];
$proc = proc_open(
    sprintf('python3 %s %s %s', escapeshellarg($script), escapeshellarg($filePath), escapeshellarg($od)),
    $descriptors, $pipes
);

if (!is_resource($proc)) { echo "[BG] proc_open fehlgeschlagen\n"; exit(1); }

$stdout = stream_get_contents($pipes[1]); fclose($pipes[1]);
$stderr = stream_get_contents($pipes[2]); fclose($pipes[2]);
$exitCode = proc_close($proc);

if ($stderr) echo "[BG] stderr: " . mb_substr($stderr, 0, 300) . "\n";
echo "[BG] Python exit={$exitCode}, stdout=" . strlen($stdout) . " bytes\n";

$parsed = json_decode($stdout, true);
if (!$parsed || !is_array($parsed)) {
    echo "[BG] JSON-Parse fehlgeschlagen fuer Job {$jobId}\n";
    exit(1);
}

$updated = 0;
foreach ($parsed as $sl) {
    $num = (int)($sl['slide_number'] ?? 0);
    $imgFile = $sl['image_file'] ?? '';
    if ($num > 0 && $imgFile && file_exists($imgFile)) {
        $imgUrl = "/uploads/{$wid}/slides/{$jobId}/" . basename($imgFile);
        $db->execute(
            "UPDATE course_slides SET slide_image_url=? WHERE job_id=? AND webapp_id=? AND slide_number=?",
            [$imgUrl, $jobId, $wid, $num]
        );
        $updated++;
    }
}

$db->execute(
    "UPDATE async_jobs SET result=JSON_SET(COALESCE(result,'{}'), '$.images_extracted', ?, '$.images_pending', CAST('false' AS JSON)) WHERE id=?",
    [$updated, $jobId]
);

echo "[BG] Fertig: {$updated}/" . count($parsed) . " Bilder fuer Job {$jobId}\n";

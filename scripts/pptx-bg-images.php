<?php
/**
 * glulando.de — PPTX Background Image Generator v1.0
 * Laeuft im Hintergrund nach Upload, generiert Slide-Bilder via LibreOffice
 * Usage: php8.5 scripts/pptx-bg-images.php <job_id> <webapp_id>
 */

if (php_sapi_name() !== 'cli') { exit('CLI only'); }
if ($argc < 3) { exit("Usage: php8.5 pptx-bg-images.php <job_id> <webapp_id>\n"); }

$jobId = (int)$argv[1];
$wid   = (int)$argv[2];
if ($jobId < 1 || $wid < 1) { exit("Invalid args\n"); }

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
require_once $root . '/src/core/Database.php';

$db = \Glulando\Core\Database::getInstance();

$job = $db->queryOne("SELECT payload FROM async_jobs WHERE id=? AND webapp_id=?", [$jobId, $wid]);
if (!$job) { exit("Job {$jobId} not found\n"); }

$payload  = json_decode($job->payload, true) ?: [];
$filePath = $payload['file_path'] ?? '';
if (!$filePath || !file_exists($filePath)) { exit("PPTX not found: {$filePath}\n"); }

$docRoot = $root . '/public';
$od = "{$docRoot}/uploads/{$wid}/slides/{$jobId}";
if (!is_dir($od)) mkdir($od, 0755, true);

$script = $root . '/scripts/parse-pptx.py';
$cmd = sprintf('python3 %s %s %s 2>&1', escapeshellarg($script), escapeshellarg($filePath), escapeshellarg($od));

echo "[BG] Starting image gen for job {$jobId}...\n";
$output = shell_exec($cmd);
$parsed = json_decode($output, true);

if (!$parsed || !is_array($parsed)) {
    echo "[BG] Parse failed for job {$jobId}\n";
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
    "UPDATE async_jobs SET result=JSON_SET(COALESCE(result,'{}'), '$.images_extracted', ?) WHERE id=?",
    [$updated, $jobId]
);

echo "[BG] Done: {$updated}/" . count($parsed) . " images for job {$jobId}\n";

<?php
/**
 * VSL Pipeline Diagnose — testet jeden Schritt einzeln
 * Aufruf: php scripts/vsl-diagnose.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (wie in cron/run.php)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$key, $val] = explode('=', $line, 2);
        $key = trim($key); $val = trim($val, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$key])) { $_ENV[$key] = $val; putenv("{$key}={$val}"); }
    }
}

use Glulando\Core\Database;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;
use Glulando\Services\IntegrationKeyHelper;

$db = Database::getInstance();
echo "=== VSL Pipeline Diagnose ===\n\n";

// 1) WebApp ID
$webapp = $db->queryOne("SELECT id FROM webapps WHERE status = 'active' LIMIT 1");
$wid = $webapp ? (int)$webapp->id : 0;
echo "[1] WebApp ID: {$wid}\n";
if (!$wid) { echo "FAIL: Keine aktive WebApp\n"; exit(1); }

// 2) TTS Provider check
echo "\n[2] TTS Provider pruefen...\n";
$providers = TtsService::availableProviders($wid);
echo "    Verfuegbar: " . (empty($providers) ? 'KEINE!' : implode(', ', $providers)) . "\n";

foreach (['google', 'openai', 'elevenlabs'] as $p) {
    $slug = match($p) { 'openai' => 'openai_tts', 'google' => 'google_tts', default => $p };
    $key = IntegrationKeyHelper::getKeySafe($slug, $wid);
    if (empty($key) && $p === 'openai') $key = IntegrationKeyHelper::getKeySafe('openai', $wid);
    echo "    {$p}: key_len=" . strlen($key) . ($key ? ' OK' : ' MISSING') . "\n";
}

if (empty($providers)) { echo "\nFAIL: Kein TTS Provider!\n"; exit(1); }

// 3) TTS Test
$provider = $providers[0];
echo "\n[3] TTS Test mit '{$provider}'...\n";
$tts = TtsService::create($wid, $provider);
if (!$tts) { echo "    FAIL: TtsService::create() null\n"; exit(1); }

$testText = "Dies ist ein kurzer Test. Nur wenige Sekunden Audio.";
$ttsResult = $tts->synthesize($testText);
echo "    Success: " . ($ttsResult['success'] ? 'JA' : 'NEIN') . "\n";
if (!$ttsResult['success']) { echo "    Error: " . ($ttsResult['error'] ?? '?') . "\n"; exit(1); }
$audioFile = $ttsResult['file'];
echo "    Audio: {$audioFile} (" . (file_exists($audioFile) ? filesize($audioFile) . ' bytes' : 'NOT FOUND') . ")\n";

// 4) FFmpeg
echo "\n[4] FFmpeg pruefen...\n";
$ffv = trim(shell_exec('ffmpeg -version 2>&1 | head -1') ?: '');
echo "    " . ($ffv ?: 'NICHT GEFUNDEN!') . "\n";
if (!$ffv) { echo "    FAIL: ffmpeg fehlt!\n"; @unlink($audioFile); exit(1); }

// 5) Font
echo "\n[5] Font pruefen...\n";
$font = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
echo "    {$font}: " . (file_exists($font) ? 'OK' : 'FEHLT!') . "\n";
if (!file_exists($font)) {
    // Alternativ-Fonts suchen
    $alts = glob('/usr/share/fonts/truetype/*/*.ttf');
    echo "    Verfuegbare Fonts: " . count($alts) . "\n";
    if ($alts) echo "    Erster: " . $alts[0] . "\n";
}

// 6) Slide Image
echo "\n[6] Slide Image generieren...\n";
$renderer = new VideoRenderService();
$slideImage = $renderer->generateSlideImage('Test Headline', 'Subheadline', [
    'bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF'
]);
if ($slideImage && file_exists($slideImage)) {
    echo "    OK: {$slideImage} (" . filesize($slideImage) . " bytes)\n";
} else {
    echo "    FAIL: Slide nicht erstellt\n";
    echo "    FFmpeg-Test direkt:\n";
    $testOut = '/tmp/vsl_slide_test.png';
    $cmd = "ffmpeg -y -f lavfi -i \"color=c=#0F172A:s=1920x1080:d=1,format=rgb24\" -frames:v 1 {$testOut} 2>&1";
    $out = shell_exec($cmd);
    echo "    " . (file_exists($testOut) ? 'Basisbild OK' : 'Basisbild FAIL') . "\n";
    echo "    Output: " . substr($out, -200) . "\n";
    @unlink($testOut);
    @unlink($audioFile);
    exit(1);
}

// 7) Video rendern
echo "\n[7] Video rendern...\n";
$videoResult = $renderer->render($slideImage, $audioFile, ['title' => 'Test']);
echo "    Success: " . ($videoResult['success'] ? 'JA' : 'NEIN') . "\n";
if (!$videoResult['success']) {
    echo "    Error: " . ($videoResult['error'] ?? '?') . "\n";
    @unlink($audioFile); @unlink($slideImage);
    exit(1);
}
echo "    Video: {$videoResult['file']} (" . filesize($videoResult['file']) . " bytes, {$videoResult['duration_seconds']}s)\n";

// 8) Bunny
echo "\n[8] Bunny.net Upload...\n";
$bunny = BunnyService::fromWebApp($wid);
if (!$bunny) {
    echo "    FAIL: BunnyService::fromWebApp() null\n";
    $bKey = IntegrationKeyHelper::getKeySafe('bunny', $wid);
    echo "    Key len: " . strlen($bKey) . "\n";
    $bCfg = IntegrationKeyHelper::getConfig('bunny', $wid);
    echo "    Config: " . json_encode($bCfg) . "\n";
} else {
    echo "    Bunny initialisiert, starte Upload...\n";
    $upload = $bunny->uploadFile($videoResult['file'], 'VSL Diagnose Test');
    echo "    Success: " . (($upload['success'] ?? false) ? 'JA' : 'NEIN') . "\n";
    if ($upload['success'] ?? false) {
        echo "    Video ID: " . ($upload['video_id'] ?? '?') . "\n";
        echo "    Embed: " . ($upload['embed_url'] ?? '?') . "\n";
        // Aufräumen: Test-Video bei Bunny loeschen
        $bunny->deleteVideo($upload['video_id']);
        echo "    Test-Video bei Bunny geloescht.\n";
    } else {
        echo "    Error: " . ($upload['error'] ?? json_encode($upload)) . "\n";
    }
}

// Cleanup
@unlink($audioFile); @unlink($slideImage);
if (!empty($videoResult['file'])) @unlink($videoResult['file']);

echo "\n=== DIAGNOSE FERTIG ===\n";

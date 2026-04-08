<?php
/**
 * VSL Pipeline Diagnose — testet jeden Schritt einzeln
 * Aufruf: php scripts/vsl-diagnose.php
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config/bootstrap.php';

use Glulando\Core\Database;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;
use Glulando\Services\IntegrationKeyHelper;

$db = Database::getInstance();
echo "=== VSL Pipeline Diagnose ===\n\n";

// 1) WebApp ID
$webapp = $db->queryOne("SELECT id FROM webapps WHERE status = 'active' LIMIT 1");
$wid = $webapp ? $webapp->id : 0;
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

if (empty($providers)) { echo "\nFAIL: Kein TTS Provider konfiguriert!\n"; exit(1); }

// 3) TTS Test (kurzer Text)
$provider = $providers[0];
echo "\n[3] TTS Test mit '{$provider}'...\n";
$tts = TtsService::create($wid, $provider);
if (!$tts) { echo "    FAIL: TtsService::create() returned null\n"; exit(1); }

$testText = "Dies ist ein kurzer Test fuer die VSL Pipeline. Nur wenige Sekunden Audio.";
$ttsResult = $tts->synthesize($testText);
echo "    Success: " . ($ttsResult['success'] ? 'JA' : 'NEIN') . "\n";
if (!$ttsResult['success']) { echo "    Error: " . ($ttsResult['error'] ?? 'Unbekannt') . "\n"; exit(1); }
$audioFile = $ttsResult['file'];
echo "    Audio: {$audioFile} (" . (file_exists($audioFile) ? filesize($audioFile) . ' bytes' : 'NOT FOUND') . ")\n";
echo "    Duration: " . ($ttsResult['duration_seconds'] ?? '?') . "s\n";

// 4) FFmpeg check
echo "\n[4] FFmpeg pruefen...\n";
$ffmpegVersion = shell_exec('ffmpeg -version 2>&1 | head -1');
echo "    " . trim($ffmpegVersion ?: 'NICHT GEFUNDEN!') . "\n";
if (!$ffmpegVersion) { echo "    FAIL: ffmpeg nicht installiert!\n"; @unlink($audioFile); exit(1); }

// 5) Slide Image generieren
echo "\n[5] Slide Image generieren...\n";
$renderer = new VideoRenderService();
$slideImage = $renderer->generateSlideImage('Test Headline', 'Test Subheadline', [
    'bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF'
]);
echo "    Slide: " . ($slideImage ?: 'LEER') . "\n";
if ($slideImage && file_exists($slideImage)) {
    echo "    Size: " . filesize($slideImage) . " bytes — OK\n";
} else {
    echo "    FAIL: Slide konnte nicht generiert werden!\n";
    // Check font
    $fontPath = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    echo "    Font exists: " . (file_exists($fontPath) ? 'JA' : 'NEIN — Das ist das Problem!') . "\n";
    @unlink($audioFile);
    exit(1);
}

// 6) Video rendern
echo "\n[6] Video rendern (Slide + Audio)...\n";
$videoResult = $renderer->render($slideImage, $audioFile, ['title' => 'Test VSL']);
echo "    Success: " . ($videoResult['success'] ? 'JA' : 'NEIN') . "\n";
if (!$videoResult['success']) {
    echo "    Error: " . ($videoResult['error'] ?? 'Unbekannt') . "\n";
    @unlink($audioFile); @unlink($slideImage);
    exit(1);
}
$videoFile = $videoResult['file'];
echo "    Video: {$videoFile} (" . filesize($videoFile) . " bytes)\n";
echo "    Duration: " . ($videoResult['duration_seconds'] ?? '?') . "s\n";

// 7) Bunny Upload
echo "\n[7] Bunny.net Upload pruefen...\n";
$bunny = BunnyService::fromWebApp($wid);
if (!$bunny) {
    echo "    FAIL: BunnyService::fromWebApp() returned null\n";
    $bunnyKey = IntegrationKeyHelper::getKeySafe('bunny', $wid);
    echo "    Bunny key_len: " . strlen($bunnyKey) . "\n";
    $bunnyConfig = IntegrationKeyHelper::getConfig('bunny', $wid);
    echo "    Bunny config: " . json_encode($bunnyConfig) . "\n";
} else {
    echo "    Bunny OK, starte Upload...\n";
    $uploadResult = $bunny->uploadFile($videoFile, 'VSL Diagnose Test');
    echo "    Upload success: " . (($uploadResult['success'] ?? false) ? 'JA' : 'NEIN') . "\n";
    if ($uploadResult['success'] ?? false) {
        echo "    Video ID: " . ($uploadResult['video_id'] ?? '?') . "\n";
        echo "    Embed URL: " . ($uploadResult['embed_url'] ?? '?') . "\n";
    } else {
        echo "    Error: " . ($uploadResult['error'] ?? json_encode($uploadResult)) . "\n";
    }
}

// Cleanup
echo "\n[8] Cleanup...\n";
@unlink($audioFile);
@unlink($slideImage);
@unlink($videoFile);
echo "    Temp-Dateien geloescht.\n";

echo "\n=== DIAGNOSE ABGESCHLOSSEN ===\n";

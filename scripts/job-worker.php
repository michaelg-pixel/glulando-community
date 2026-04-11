<?php
/**
 * glulando.de — Async Job Worker v1.2
 * v1.2: FIX processVslRender uses createTtsWithVoice for voice passthrough
 * Verarbeitet async_jobs Queue (VSL Render, PPTX Render, etc.)
 * Cron: */5 * * * * (alle 5 Minuten)
 */

$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (str_contains($line, '=')) {
            [$key, $val] = explode('=', $line, 2);
            $val = trim($val, '"\'');
            putenv(trim($key) . '=' . $val);
            $_ENV[trim($key)] = $val;
        }
    }
}

require dirname(__DIR__) . '/vendor/autoload.php';

use Glulando\Core\Database;
use Glulando\Services\AiService;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;

require_once __DIR__ . '/pptx-render-processor.php';

if (empty($_SERVER['DOCUMENT_ROOT'])) {
    $_SERVER['DOCUMENT_ROOT'] = '/home/glulando/htdocs/glulando.de/public';
}

$db = Database::getInstance();
$maxJobs = 3;
$processed = 0;

echo "[" . date('Y-m-d H:i:s') . "] Job Worker gestartet\n";

$db->execute("UPDATE async_jobs SET status = 'pending', attempts = attempts WHERE status = 'processing' AND started_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)");

$jobs = $db->query("SELECT * FROM async_jobs WHERE status = 'pending' AND attempts < max_attempts ORDER BY created_at ASC LIMIT ?", [$maxJobs]);

if (empty($jobs)) { echo "Keine Jobs in der Queue.\n"; exit(0); }

foreach ($jobs as $job) {
    $jobId = $job->id;
    echo "\n--- Job #{$jobId} ({$job->job_type}) ---\n";
    $db->execute("UPDATE async_jobs SET status = 'processing', started_at = NOW(), attempts = attempts + 1 WHERE id = ?", [$jobId]);

    try {
        $payload = json_decode($job->payload, true) ?: [];
        $result = match ($job->job_type) {
            'vsl_render'  => processVslRender($db, $job->webapp_id, $job->user_id, $payload),
            'pptx_render' => processPptxRender($db, $job->webapp_id, $job->user_id, $payload),
            default => ['success' => false, 'error' => "Unbekannter Job-Typ: {$job->job_type}"],
        };

        if ($result['success']) {
            $db->execute("UPDATE async_jobs SET status = 'completed', result = ?, completed_at = NOW() WHERE id = ?", [json_encode($result), $jobId]);
            echo "  ✅ Erfolgreich\n";
        } else {
            $errMsg = $result['error'] ?? 'Unbekannter Fehler';
            $attempts = (int)$job->attempts + 1;
            $maxAtt = (int)$job->max_attempts;
            $newStatus = ($attempts >= $maxAtt) ? 'failed' : 'pending';
            $db->execute("UPDATE async_jobs SET status = ?, error_message = ? WHERE id = ?", [$newStatus, $errMsg, $jobId]);
            echo "  ❌ Fehler: {$errMsg} (Versuch {$attempts}/{$maxAtt})\n";
        }
    } catch (\Throwable $e) {
        $db->execute("UPDATE async_jobs SET status = 'failed', error_message = ? WHERE id = ?", [$e->getMessage(), $jobId]);
        echo "  💥 Exception: {$e->getMessage()}\n";
    }
    $processed++;
}

echo "\n[" . date('Y-m-d H:i:s') . "] {$processed} Jobs verarbeitet.\n";

// ═══════════════════════════════════════════════════
// VSL RENDER PROCESSOR
// ═══════════════════════════════════════════════════

function processVslRender(Database $db, int $webappId, int $userId, array $p): array
{
    $vslId = $p['vsl_id'] ?? 0;
    if (!$vslId) return ['success' => false, 'error' => 'Keine VSL-ID'];

    $vsl = $db->queryOne("SELECT * FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webappId]);
    if (!$vsl) return ['success' => false, 'error' => "VSL #{$vslId} nicht gefunden"];

    $topic = $p['topic'] ?? $vsl->title;
    $audience = $p['audience'] ?? '';
    $style = $p['style'] ?? 'Problem → Loesung (Klassisch)';
    $duration = (int)($p['duration'] ?? 10);
    $voiceProvider = $p['voice'] ?? 'none';
    $voiceId = $p['voice_id'] ?? 'alloy';
    $steps = [];

    // 1) Skript generieren falls leer
    $script = $vsl->script ?? '';
    if (empty($script)) {
        echo "  Generiere Skript...\n";
        $ai = new AiService();
        $wordsTarget = $duration * 140;
        $prompt = "Schreibe ein VSL-Skript auf Deutsch.\nProdukt: \"{$topic}\"\nZielgruppe: {$audience}\nStil: {$style}\nDauer: {$duration} Min (~{$wordsTarget} Woerter)\n\nStruktur: HOOK → PROBLEM → AGITATION → LOESUNG → SOCIAL PROOF → CTA → SCARCITY\nNur Sprechtext, keine Regieanweisungen. Du-Form.";
        try {
            $aiResult = $ai->chat('Du bist ein Elite-VSL-Copywriter.', [['role' => 'user', 'content' => $prompt]], '', $webappId, 0.8, 4000);
            $script = trim($aiResult['content'] ?? '');
        } catch (\Throwable $e) { return ['success' => false, 'error' => 'Skript fehlgeschlagen: ' . $e->getMessage()]; }
        if (empty($script)) return ['success' => false, 'error' => 'Leeres Skript'];
        $db->execute("UPDATE vsls SET script = ?, status = 'rendering' WHERE id = ?", [$script, $vslId]);
        $steps[] = 'script_generated';
    } else {
        $db->execute("UPDATE vsls SET status = 'rendering' WHERE id = ?", [$vslId]);
        $steps[] = 'script_exists';
    }

    // 2) Nur Skript?
    if ($voiceProvider === 'none') {
        $db->execute("UPDATE vsls SET status = 'draft' WHERE id = ?", [$vslId]);
        return ['success' => true, 'vsl_id' => $vslId, 'steps' => array_merge($steps, ['script_only']), 'has_video' => false];
    }

    // 3) TTS — FIX v1.2: createTtsWithVoice statt TtsService::create
    echo "  TTS ({$voiceProvider}, voice: {$voiceId})...\n";
    $tts = createTtsWithVoice($webappId, $voiceProvider, $voiceId);
    if (!$tts) {
        foreach (['openai', 'google', 'elevenlabs'] as $fb) {
            if ($fb === $voiceProvider) continue;
            $tts = createTtsWithVoice($webappId, $fb, $voiceId);
            if ($tts) { $voiceProvider = $fb; break; }
        }
        if (!$tts) {
            $db->execute("UPDATE vsls SET status = 'draft' WHERE id = ?", [$vslId]);
            return ['success' => true, 'vsl_id' => $vslId, 'steps' => array_merge($steps, ['no_tts']), 'has_video' => false];
        }
    }

    $ttsResult = $tts->synthesize($script);
    if (!$ttsResult['success']) {
        $db->execute("UPDATE vsls SET status = 'failed' WHERE id = ?", [$vslId]);
        return ['success' => false, 'error' => 'TTS fehlgeschlagen: ' . ($ttsResult['error'] ?? '')];
    }
    $audioPath = $ttsResult['file'];
    $steps[] = 'tts_done';
    echo "  Audio: " . ($ttsResult['duration_seconds'] ?? 0) . "s\n";

    // 4) Slide-Bild
    echo "  Slide generieren...\n";
    $renderer = new VideoRenderService();
    $slideImage = $renderer->generateSlideImage($vsl->headline ?: $topic, $vsl->subheadline ?: '', ['bg_color_1' => $vsl->background_color ?: '#0F172A', 'bg_color_2' => '#1E40AF']);
    if (!$slideImage) { @unlink($audioPath); $db->execute("UPDATE vsls SET status='failed' WHERE id=?", [$vslId]); return ['success' => false, 'error' => 'Slide fehlgeschlagen']; }
    $steps[] = 'slide_created';

    // 5) Video rendern
    echo "  Video rendern...\n";
    $videoResult = $renderer->render($slideImage, $audioPath, ['title' => $vsl->headline ?: $topic]);
    @unlink($slideImage);
    if (!$videoResult['success']) { @unlink($audioPath); $db->execute("UPDATE vsls SET status='failed' WHERE id=?", [$vslId]); return ['success' => false, 'error' => 'Render: ' . ($videoResult['error'] ?? '')]; }
    $steps[] = 'video_rendered';
    echo "  Video: {$videoResult['duration_seconds']}s\n";

    // 6) Bunny Upload
    echo "  Bunny Upload...\n";
    $videoUrl = '';
    $bunny = BunnyService::fromWebApp($webappId);
    if ($bunny) {
        $uploadResult = $bunny->uploadFile($videoResult['file'], "VSL: {$topic}");
        if ($uploadResult['success']) { $videoUrl = $uploadResult['embed_url']; $steps[] = 'uploaded_bunny'; echo "  Bunny OK\n"; }
        else { echo "  Bunny fehlgeschlagen\n"; $steps[] = 'bunny_failed'; }
    } else { echo "  Bunny nicht konfiguriert\n"; $steps[] = 'no_bunny'; }

    @unlink($audioPath); @unlink($videoResult['file']);
    $db->execute("UPDATE vsls SET video_url=?, voice_provider=?, duration_minutes=?, status=? WHERE id=?",
        [$videoUrl, $voiceProvider, $duration, $videoUrl ? 'published' : 'draft', $vslId]);

    return ['success' => true, 'vsl_id' => $vslId, 'video_url' => $videoUrl, 'duration_seconds' => $videoResult['duration_seconds'] ?? 0, 'steps' => $steps, 'has_video' => !empty($videoUrl)];
}

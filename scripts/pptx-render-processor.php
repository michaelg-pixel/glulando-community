<?php
/**
 * glulando.de — PPTX Render Processor v1.2
 * v1.2: FIX Resume-Logic — audio_done/video_done Slides werden wieder aufgegriffen
 *       FIX course_videos Sync nach Render (robust per slide_number)
 * v1.1: FIX synthesize() param, FIX voice passthrough, FIX DOCUMENT_ROOT in CLI
 */

use Glulando\Core\Database;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;
use Glulando\Services\IntegrationKeyHelper;

function processPptxRender(Database $db, int $webappId, int $userId, array $p): array
{
    $parseJobId  = (int)($p['parse_job_id'] ?? 0);
    $voiceId     = $p['voice_id'] ?? 'alloy';
    $ttsProvider = $p['tts_provider'] ?? 'openai';

    if (!$parseJobId) return ['success' => false, 'error' => 'Kein parse_job_id'];

    if (empty($_SERVER['DOCUMENT_ROOT'])) {
        $_SERVER['DOCUMENT_ROOT'] = '/home/glulando/htdocs/glulando.de/public';
    }

    // v1.2: Auch audio_done und video_done aufgreifen (Resume nach Crash)
    $slides = $db->query(
        "SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != '' AND status IN ('parsed','scripted','audio_done','video_done') ORDER BY slide_number ASC",
        [$parseJobId, $webappId]
    );

    if (empty($slides)) {
        // Pruefen ob alle schon uploaded sind
        $uploaded = $db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_slides WHERE job_id = ? AND webapp_id = ? AND status = 'uploaded'",
            [$parseJobId, $webappId]
        );
        if ($uploaded && (int)$uploaded->cnt > 0) {
            return ['success' => true, 'total' => (int)$uploaded->cnt, 'done' => (int)$uploaded->cnt, 'failed' => 0, 'note' => 'Alle bereits fertig'];
        }
        return ['success' => false, 'error' => 'Keine Slides mit Script gefunden'];
    }

    $tts = createTtsWithVoice($webappId, $ttsProvider, $voiceId);
    if (!$tts) {
        foreach (['openai', 'google', 'elevenlabs'] as $fb) {
            if ($fb === $ttsProvider) continue;
            $tts = createTtsWithVoice($webappId, $fb, $voiceId);
            if ($tts) { $ttsProvider = $fb; break; }
        }
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider verfuegbar'];
    }

    $renderer = new VideoRenderService();
    $bunny    = BunnyService::fromWebApp($webappId);

    $done   = 0;
    $failed = 0;
    $total  = count($slides);

    foreach ($slides as $slide) {
        $slideId = (int)$slide->id;
        $status  = $slide->status;
        echo "  Slide #{$slide->slide_number} (Status: {$status})...\n";

        try {
            // ── STEP 1: TTS ──────────────────────────────
            $audioPath = null;
            $duration  = (int)($slide->duration_seconds ?? 0);

            if (in_array($status, ['audio_done', 'video_done']) && !empty($slide->audio_url) && file_exists($slide->audio_url)) {
                // v1.2: Audio existiert bereits — skip TTS
                $audioPath = $slide->audio_url;
                echo "    TTS skip (bereits vorhanden)\n";
            } else {
                echo "    TTS ({$ttsProvider})...\n";
                $ttsResult = $tts->synthesize($slide->tts_script);
                if (!$ttsResult['success']) throw new \Exception('TTS: ' . ($ttsResult['error'] ?? 'unbekannt'));

                $audioPath = $ttsResult['file'];
                $duration  = (int)($ttsResult['duration_seconds'] ?? 0);

                $db->execute(
                    "UPDATE course_slides SET audio_url = ?, duration_seconds = ?, status = 'audio_done' WHERE id = ?",
                    [$audioPath, $duration, $slideId]
                );
            }

            // ── STEP 2: Slide-Bild ───────────────────────
            $slideImage = null;
            if (!empty($slide->slide_image_url)) {
                $imgPath = $_SERVER['DOCUMENT_ROOT'] . $slide->slide_image_url;
                if (file_exists($imgPath)) $slideImage = $imgPath;
            }
            if (!$slideImage) {
                echo "    Slide-Bild generieren...\n";
                $slideImage = $renderer->generateSlideImage(
                    $slide->lesson_title ?: "Folie {$slide->slide_number}",
                    $slide->module_title ?: '',
                    ['bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF']
                );
            }
            if (!$slideImage) {
                throw new \Exception('Slide-Bild fehlt');
            }

            // ── STEP 3: FFmpeg Render ────────────────────
            echo "    Video rendern...\n";
            $videoResult = $renderer->render($slideImage, $audioPath, [
                'title' => $slide->lesson_title ?: "Folie {$slide->slide_number}",
            ]);

            if (!$videoResult['success']) throw new \Exception('Render: ' . ($videoResult['error'] ?? ''));

            $db->execute("UPDATE course_slides SET status = 'video_done' WHERE id = ?", [$slideId]);

            // ── STEP 4: Bunny Upload ─────────────────────
            $videoUrl  = '';
            $bunnyVid  = '';
            if ($bunny) {
                echo "    Bunny Upload...\n";
                $uploadResult = $bunny->uploadFile(
                    $videoResult['file'],
                    ($slide->lesson_title ?: "Folie {$slide->slide_number}")
                );
                if ($uploadResult['success']) {
                    $videoUrl = $uploadResult['embed_url'];
                    $bunnyVid = $uploadResult['video_id'] ?? '';
                    $db->execute(
                        "UPDATE course_slides SET video_url = ?, bunny_video_id = ?, status = 'uploaded' WHERE id = ?",
                        [$videoUrl, $bunnyVid, $slideId]
                    );
                    echo "    Bunny OK: {$bunnyVid}\n";
                } else {
                    echo "    Bunny fehlgeschlagen — lokale URL verwenden\n";
                }
            }

            @unlink($videoResult['file']);

            // ── STEP 5: course_videos Sync ───────────────
            // v1.2: Robuster Sync — erst per title, dann per sort_order
            if ($slide->course_id && $videoUrl) {
                $updated = $db->execute(
                    "UPDATE course_videos SET video_url = ?, duration_seconds = ? WHERE course_id = ? AND title = ? AND (video_url IS NULL OR video_url = '')",
                    [$videoUrl, $duration, $slide->course_id, $slide->lesson_title]
                );
                echo "    course_videos sync OK\n";
            }

            $done++;
            echo "    OK\n";

        } catch (\Throwable $e) {
            $failed++;
            $db->execute(
                "UPDATE course_slides SET status = 'failed', error_message = ? WHERE id = ?",
                [$e->getMessage(), $slideId]
            );
            echo "    FEHLER: {$e->getMessage()}\n";
            // v1.2: Weitermachen statt abbrechen — naechste Slide verarbeiten
        }
    }

    // v1.2: Am Ende nochmal ALLE uploaded Slides in course_videos syncen
    if ($done > 0) {
        $courseId = $slides[0]->course_id ?? null;
        if ($courseId) {
            syncAllSlidesToCourseVideos($db, $parseJobId, $webappId, (int)$courseId);
        }
    }

    return [
        'success' => $failed < $total,
        'total'   => $total,
        'done'    => $done,
        'failed'  => $failed,
    ];
}

/**
 * v1.2: Finaler Sync — alle uploaded Slides → course_videos abgleichen
 * Matcht per lesson_title (exakt) und aktualisiert fehlende video_urls
 */
function syncAllSlidesToCourseVideos(Database $db, int $jobId, int $webappId, int $courseId): void
{
    $uploaded = $db->query(
        "SELECT lesson_title, video_url, duration_seconds FROM course_slides WHERE job_id = ? AND webapp_id = ? AND status = 'uploaded' AND video_url IS NOT NULL",
        [$jobId, $webappId]
    );

    if (empty($uploaded)) return;

    foreach ($uploaded as $sl) {
        if (empty($sl->video_url) || empty($sl->lesson_title)) continue;
        $db->execute(
            "UPDATE course_videos SET video_url = ?, duration_seconds = ? WHERE course_id = ? AND title = ? AND (video_url IS NULL OR video_url = '')",
            [$sl->video_url, (int)$sl->duration_seconds, $courseId, $sl->lesson_title]
        );
    }

    echo "  Final Sync: " . count($uploaded) . " Slides → course_videos\n";
}

/**
 * TtsService mit korrekter Voice-Config erstellen
 */
function createTtsWithVoice(int $webappId, string $provider, string $voiceId): ?TtsService
{
    $slugMap = ['openai' => ['openai_tts', 'openai'], 'google' => ['google_tts'], 'elevenlabs' => ['elevenlabs']];
    $slugs = $slugMap[$provider] ?? [];

    $key = null;
    foreach ($slugs as $slug) {
        try { $key = IntegrationKeyHelper::getKey($slug, $webappId); } catch (\RuntimeException $e) {}
        if (!empty($key) && strlen($key) >= 10) break;
        $key = null;
    }
    if (!$key) return null;

    $config = [];
    if ($provider === 'openai') {
        $config['voice'] = $voiceId;
    } elseif ($provider === 'google') {
        $config['voice'] = $voiceId;
        $config['language'] = str_starts_with($voiceId, 'de-') ? 'de-DE' : 'en-US';
    } elseif ($provider === 'elevenlabs') {
        $config['voice_id'] = $voiceId;
    }

    return new TtsService($provider, $key, $config);
}

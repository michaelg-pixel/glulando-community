<?php
/**
 * glulando.de — PPTX Render Processor v1.0
 * Verarbeitet einzelne course_slides: TTS → Video → Bunny Upload
 * Wird von job-worker.php aufgerufen fuer job_type = 'pptx_render'
 */

use Glulando\Core\Database;
use Glulando\Services\TtsService;
use Glulando\Services\VideoRenderService;
use Glulando\Services\BunnyService;

function processPptxRender(Database $db, int $webappId, int $userId, array $p): array
{
    $parseJobId = (int)($p['parse_job_id'] ?? 0);
    $voiceId    = $p['voice_id'] ?? 'alloy';
    $ttsProvider = $p['tts_provider'] ?? 'openai';

    if (!$parseJobId) return ['success' => false, 'error' => 'Kein parse_job_id'];

    // Alle Slides mit Script holen
    $slides = $db->query(
        "SELECT * FROM course_slides WHERE job_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != '' AND status IN ('parsed','scripted') ORDER BY slide_number ASC",
        [$parseJobId, $webappId]
    );

    if (empty($slides)) return ['success' => false, 'error' => 'Keine Slides mit Script gefunden'];

    // TTS Service erstellen
    $tts = TtsService::create($webappId, $ttsProvider);
    if (!$tts) {
        // Fallback
        foreach (['openai', 'google', 'elevenlabs'] as $fb) {
            if ($fb === $ttsProvider) continue;
            $tts = TtsService::create($webappId, $fb);
            if ($tts) { $ttsProvider = $fb; break; }
        }
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider verfuegbar'];
    }

    $renderer = new VideoRenderService();
    $bunny = BunnyService::fromWebApp($webappId);

    $done = 0;
    $failed = 0;
    $total = count($slides);

    foreach ($slides as $slide) {
        $slideId = (int)$slide->id;
        echo "  Slide #{$slide->slide_number}...\n";

        try {
            // 1) TTS — Script zu Audio
            echo "    TTS...\n";
            $ttsResult = $tts->synthesize($slide->tts_script, $voiceId);
            if (!$ttsResult['success']) throw new \Exception('TTS: ' . ($ttsResult['error'] ?? 'unbekannt'));

            $audioPath = $ttsResult['file'];
            $duration = (int)($ttsResult['duration_seconds'] ?? 0);

            $db->execute(
                "UPDATE course_slides SET audio_url = ?, duration_seconds = ?, status = 'audio_done' WHERE id = ?",
                [$audioPath, $duration, $slideId]
            );

            // 2) Slide-Bild — existierendes verwenden oder generieren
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
                @unlink($audioPath);
                throw new \Exception('Slide-Bild fehlt');
            }

            // 3) FFmpeg — Audio + Bild → Video
            echo "    Video rendern...\n";
            $videoResult = $renderer->render($slideImage, $audioPath, [
                'title' => $slide->lesson_title ?: "Folie {$slide->slide_number}",
            ]);

            @unlink($audioPath);

            if (!$videoResult['success']) throw new \Exception('Render: ' . ($videoResult['error'] ?? ''));

            $db->execute(
                "UPDATE course_slides SET status = 'video_done' WHERE id = ?",
                [$slideId]
            );

            // 4) Bunny Upload
            $videoUrl = '';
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
                    echo "    Bunny fehlgeschlagen\n";
                }
            }

            @unlink($videoResult['file']);

            // 5) course_videos aktualisieren falls Kurs schon erstellt
            if ($slide->course_id) {
                $db->execute(
                    "UPDATE course_videos SET video_url = ?, duration_seconds = ? WHERE course_id = ? AND title = ?",
                    [$videoUrl, $duration, $slide->course_id, $slide->lesson_title]
                );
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
        }
    }

    return [
        'success' => $failed < $total,
        'total' => $total,
        'done' => $done,
        'failed' => $failed,
    ];
}

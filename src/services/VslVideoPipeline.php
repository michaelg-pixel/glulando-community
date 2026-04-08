<?php
/**
 * glulando.de — VSL Video Pipeline v1.0
 * Nutzt den gleichen Stack wie CourseGeneratorPipeline:
 * InfographicSlideService + fal.ai + Pexels B-Roll + EnhancedVideoRenderer
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];

    private const LOG_FILE = '/tmp/vsl-pipeline.log';

    public function __construct(int $webappId) { $this->wid = $webappId; }
    public function getLog(): array { return $this->log; }

    private function plog(int $id, string $msg): void
    {
        $line = date('H:i:s') . " [VSL #{$id}] {$msg}";
        $this->log[] = $line;
        @file_put_contents(self::LOG_FILE, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * Komplette Video-Pipeline: TTS -> Slides -> AI-Bilder -> B-Roll -> Render -> Bunny
     * @return array{video_url: string, steps: array, errors: array}
     */
    public function execute(int $vslId, string $script, string $headline, string $topic, string $voiceProvider, int $duration, array $opts = []): array
    {
        $steps = []; $errors = []; $videoUrl = '';

        // 1) TTS
        $tts = TtsService::create($this->wid, $voiceProvider);
        if (!$tts) { $tts = TtsService::createBestAvailable($this->wid); }
        if (!$tts) { $this->plog($vslId, 'FAIL: Kein TTS'); return ['video_url'=>'','steps'=>$steps,'errors'=>['Kein TTS-Provider']]; }

        $this->plog($vslId, 'TTS: ' . $tts->getProviderName());
        $ttsResult = $tts->synthesize($script);
        if (!$ttsResult['success']) {
            $err = isset($ttsResult['error']) ? $ttsResult['error'] : '?';
            $this->plog($vslId, 'TTS FAIL: ' . $err);
            return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS: ' . $err]];
        }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = isset($ttsResult['duration_seconds']) ? $ttsResult['duration_seconds'] : 0;
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Infografik-Slides aus Skript generieren (wie Kurs-Pipeline)
        $slideData = InfographicSlideService::extractFromScript($script, $headline, 'de');
        $slides = InfographicSlideService::generateForLesson($slideData, 1, 1, -1, null);
        $this->plog($vslId, 'Infographic slides: ' . count($slides));

        // 3) KI-Bilder via fal.ai (wenn Key vorhanden)
        $aiImages = [];
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey) {
            try {
                $fal = new FalAiService($falKey);
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 300), 'general', 'professional', 2);
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                    if (isset($result['success']) && $result['success'] && isset($result['data']['images'][0]['url'])) {
                        $imgUrl = $result['data']['images'][0]['url'];
                        $localFile = '/home/glulando/htdocs/glulando.de/storage/videos/' . uniqid('ai_vsl_') . '.png';
                        $imgData = @file_get_contents($imgUrl);
                        if ($imgData && file_put_contents($localFile, $imgData)) {
                            $aiImages[] = $localFile;
                        }
                    }
                }
                $this->plog($vslId, 'AI images: ' . count($aiImages));
            } catch (\Throwable $e) {
                $this->plog($vslId, 'fal.ai skip: ' . $e->getMessage());
            }
        }

        // 4) Slides + AI-Bilder mergen
        $allImages = [];
        $aiIdx = 0;
        $gap = count($slides) > 0 ? max(1, (int)ceil(count($slides) / (count($aiImages) + 1))) : 1;
        foreach ($slides as $si => $slide) {
            $allImages[] = $slide;
            if (($si + 1) % $gap === 0 && $aiIdx < count($aiImages)) {
                $allImages[] = $aiImages[$aiIdx++];
            }
        }
        while ($aiIdx < count($aiImages)) { $allImages[] = $aiImages[$aiIdx++]; }

        // Mindestens 1 Slide (Fallback)
        if (empty($allImages)) {
            $renderer = new VideoRenderService();
            $fallback = $renderer->generateSlideImage($headline, '', ['bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF']);
            if ($fallback) $allImages[] = $fallback;
        }
        $this->plog($vslId, 'Total visuals: ' . count($allImages));
        $steps[] = 'slides_created';

        // 5) EnhancedVideoRenderer (Ken Burns + B-Roll Mix)
        $visual = VisualQualityEngine::resolve($this->wid, 0, $topic);
        $lessonKw = VisualQualityEngine::lessonSearchTerms($headline, $topic);
        $visual['pexels_keywords'] = $lessonKw;

        $renderer = new EnhancedVideoRenderer($this->wid, 'de');
        $videoResult = $renderer->render($audioPath, [
            'title' => $headline,
            'topic' => $topic,
            'chapter_number' => 1,
            'total_chapters' => 1,
            'images' => $allImages,
            'visual' => $visual,
        ]);

        if (!isset($videoResult['success']) || !$videoResult['success']) {
            $renderErr = isset($videoResult['error']) ? $videoResult['error'] : '?';
            $errors[] = 'Render: ' . $renderErr;
            $this->plog($vslId, 'Render FAIL: ' . $renderErr);
        } else {
            $steps[] = 'video_rendered';
            $videoDuration = isset($videoResult['duration_seconds']) ? $videoResult['duration_seconds'] : 0;
            $renderMode = isset($videoResult['render_mode']) ? $videoResult['render_mode'] : 'unknown';
            $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . $videoDuration . 's mode=' . $renderMode);

            // 6) Bunny Upload
            $bunny = BunnyService::fromWebApp($this->wid);
            if (!$bunny) {
                $errors[] = 'Bunny null';
                $this->plog($vslId, 'Bunny FAIL: null');
            } else {
                $this->plog($vslId, 'Upload start...');
                $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $topic);
                $uploadOk = isset($uploadResult['success']) ? $uploadResult['success'] : false;
                if (!$uploadOk) {
                    $upErr = isset($uploadResult['error']) ? $uploadResult['error'] : '?';
                    $errors[] = 'Upload: ' . $upErr;
                    $this->plog($vslId, 'Upload FAIL: ' . $upErr);
                } else {
                    $videoUrl = isset($uploadResult['embed_url']) ? $uploadResult['embed_url'] : '';
                    $steps[] = 'uploaded_bunny';
                    $this->plog($vslId, 'Upload OK: ' . $videoUrl);

                    // 7) SRT Untertitel
                    try {
                        $vid = isset($uploadResult['video_id']) ? $uploadResult['video_id'] : '';
                        if ($vid && $videoDuration > 3) {
                            $srt = SrtGeneratorService::fromScript($script, $videoDuration * 1000);
                            if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; }
                        }
                    } catch (\Throwable $e) {}
                }
            }
            if (isset($videoResult['file'])) @unlink($videoResult['file']);
        }

        // Cleanup
        @unlink($audioPath);
        foreach ($allImages as $img) { if (file_exists($img)) @unlink($img); }

        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }
}

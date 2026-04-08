<?php
/**
 * glulando.de — VSL Video Pipeline v1.2
 * v1.2: ★ Pexels-FOTOS + KI-Bilder als Hauptvisuals statt identischer Infografik-Slides
 *        Drastisch verschiedene Bilder = sichtbare Szenenwechsel
 * v1.1: Multi-Section (zu aehnlich), v1.0: Basis
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];
    private const LOG_FILE = '/tmp/vsl-pipeline.log';
    private const VID_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    public function __construct(int $webappId) { $this->wid = $webappId; }
    public function getLog(): array { return $this->log; }

    private function plog(int $id, string $msg): void
    {
        $line = date('H:i:s') . " [VSL #{$id}] {$msg}";
        $this->log[] = $line;
        @file_put_contents(self::LOG_FILE, $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public function execute(int $vslId, string $script, string $headline, string $topic, string $voiceProvider, int $duration, array $opts = []): array
    {
        $steps = []; $errors = []; $videoUrl = '';

        // 1) TTS
        $tts = TtsService::create($this->wid, $voiceProvider);
        if (!$tts) $tts = TtsService::createBestAvailable($this->wid);
        if (!$tts) { $this->plog($vslId, 'FAIL: Kein TTS'); return ['video_url'=>'','steps'=>$steps,'errors'=>['Kein TTS']]; }

        $this->plog($vslId, 'TTS: ' . $tts->getProviderName());
        $ttsResult = $tts->synthesize($script);
        if (!$ttsResult['success']) {
            $this->plog($vslId, 'TTS FAIL: ' . ($ttsResult['error'] ?? '?'));
            return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS: ' . ($ttsResult['error'] ?? '?')]];
        }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = (int)($ttsResult['duration_seconds'] ?? 0);
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Visuals sammeln — VISUELL VERSCHIEDENE Bilder
        $allImages = [];
        $cleanupImages = [];
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);
        $style = $nicheProfile['style'] ?? 'professional';

        // 2a) Pexels FOTOS (kostenlos, schnell, visuell verschieden)
        $pexels = PexelsService::fromWebApp($this->wid);
        if ($pexels) {
            $keywords = $nicheProfile['pexels'] ?? ['professional workspace'];
            $this->plog($vslId, 'Pexels photos: searching ' . count($keywords) . ' keywords');
            foreach ($keywords as $kw) {
                $photos = $pexels->searchPhotos($kw, 2, 'landscape');
                foreach ($photos as $photo) {
                    if (count($allImages) >= 8) break;
                    $localFile = $pexels->downloadPhoto($photo['url'] ?? '');
                    if ($localFile) {
                        $allImages[] = $localFile;
                        $cleanupImages[] = $localFile;
                    }
                }
                usleep(200000);
            }
            $this->plog($vslId, 'Pexels photos: ' . count($allImages));
        }

        // 2b) KI-Bilder via fal.ai (visuell einzigartig)
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey) {
            try {
                $fal = new FalAiService($falKey);
                $imgCount = min(4, max(2, (int)($audioDur / 60)));
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $style, $imgCount);
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                    if (isset($result['success']) && $result['success'] && isset($result['data']['images'][0]['url'])) {
                        $localFile = self::VID_DIR . '/' . uniqid('ai_') . '.png';
                        $imgData = @file_get_contents($result['data']['images'][0]['url']);
                        if ($imgData && file_put_contents($localFile, $imgData)) {
                            $allImages[] = $localFile;
                            $cleanupImages[] = $localFile;
                        }
                    }
                }
                $this->plog($vslId, 'AI images: ' . (count($allImages) - count($cleanupImages) + count(array_filter($cleanupImages, fn($f) => str_contains($f, 'ai_')))));
            } catch (\Throwable $e) { $this->plog($vslId, 'fal.ai skip: ' . $e->getMessage()); }
        }

        // 2c) Nur 2-3 Infografik-Slides als Akzent (nicht als Hauptcontent)
        $slideData = InfographicSlideService::extractFromScript($script, $headline, 'de');
        $infoSlides = InfographicSlideService::generateForLesson($slideData, 1, 1, -1, $nicheProfile['theme'] ?? null);
        $this->plog($vslId, 'Infographic accent slides: ' . count($infoSlides));

        // 2d) Alles mischen: Pexels/AI abwechselnd, Infografik-Slides als Akzent
        $allImages = $this->shuffleVisuals($allImages, $infoSlides);
        $cleanupImages = array_merge($cleanupImages, $infoSlides);

        // Fallback
        if (count($allImages) < 2) {
            $renderer = new VideoRenderService();
            $fb = $renderer->generateSlideImage($headline, '', ['bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF']);
            if ($fb) { $allImages[] = $fb; $cleanupImages[] = $fb; }
        }
        $this->plog($vslId, 'Total visuals: ' . count($allImages));
        $steps[] = 'slides_created';

        // 3) EnhancedVideoRenderer
        $visual = VisualQualityEngine::resolve($this->wid, 0, $topic, true);
        $visual['use_broll'] = false;
        $visual['broll_clips'] = 0;

        $renderer = new EnhancedVideoRenderer($this->wid, 'de');
        $videoResult = $renderer->render($audioPath, [
            'title' => $headline, 'topic' => $topic,
            'chapter_number' => 1, 'total_chapters' => 1,
            'images' => $allImages, 'visual' => $visual,
        ]);

        if (!($videoResult['success'] ?? false)) {
            $errors[] = 'Render: ' . ($videoResult['error'] ?? '?');
            $this->plog($vslId, 'Render FAIL: ' . ($videoResult['error'] ?? '?'));
        } else {
            $steps[] = 'video_rendered';
            $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . ($videoResult['duration_seconds'] ?? 0) . 's mode=' . ($videoResult['render_mode'] ?? '?'));

            // 4) Bunny Upload
            $bunny = BunnyService::fromWebApp($this->wid);
            if (!$bunny) { $errors[] = 'Bunny null'; $this->plog($vslId, 'Bunny FAIL'); }
            else {
                $this->plog($vslId, 'Upload start...');
                $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $topic);
                if (!($uploadResult['success'] ?? false)) {
                    $errors[] = 'Upload: ' . ($uploadResult['error'] ?? '?');
                    $this->plog($vslId, 'Upload FAIL');
                } else {
                    $videoUrl = $uploadResult['embed_url'] ?? '';
                    $steps[] = 'uploaded_bunny';
                    $this->plog($vslId, 'Upload OK: ' . $videoUrl);
                    try {
                        $vid = $uploadResult['video_id'] ?? '';
                        $vDur = $videoResult['duration_seconds'] ?? 0;
                        if ($vid && $vDur > 3) {
                            $srt = SrtGeneratorService::fromScript($script, $vDur * 1000);
                            if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; }
                        }
                    } catch (\Throwable $e) {}
                }
            }
            if (isset($videoResult['file'])) @unlink($videoResult['file']);
        }

        // Cleanup
        @unlink($audioPath);
        foreach ($cleanupImages as $img) { if (file_exists($img)) @unlink($img); }

        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * Pexels/AI-Bilder mit Infografik-Akzenten mischen
     * Ergebnis: visuell drastisch verschiedene Slides
     */
    private function shuffleVisuals(array $photoImages, array $infoSlides): array
    {
        if (empty($photoImages)) return $infoSlides;
        if (empty($infoSlides)) return $photoImages;

        // Infografik-Slides gleichmaessig zwischen Fotos verteilen
        $result = [];
        $infoIdx = 0;
        $gap = max(2, (int)ceil(count($photoImages) / (count($infoSlides) + 1)));

        foreach ($photoImages as $i => $photo) {
            $result[] = $photo;
            if (($i + 1) % $gap === 0 && $infoIdx < count($infoSlides)) {
                $result[] = $infoSlides[$infoIdx++];
            }
        }
        while ($infoIdx < count($infoSlides)) {
            $result[] = $infoSlides[$infoIdx++];
        }
        return $result;
    }
}

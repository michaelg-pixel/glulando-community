<?php
/**
 * glulando.de — VSL Video Pipeline v1.3
 * v1.3: ★ Max 8 Bilder (FFmpeg-Limit), Resize auf 1920x1080, Render-Fehler-Log
 * v1.2: Pexels-Fotos als Hauptvisuals
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];
    private const LOG_FILE = '/tmp/vsl-pipeline.log';
    private const VID_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const MAX_IMAGES = 8;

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

        // 2) Visuals sammeln (max 8 total)
        $allImages = [];
        $cleanupImages = [];
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);
        $style = $nicheProfile['style'] ?? 'professional';
        $remaining = self::MAX_IMAGES;

        // 2a) Pexels FOTOS (max 4)
        $pexels = PexelsService::fromWebApp($this->wid);
        if ($pexels && $remaining > 0) {
            $keywords = $nicheProfile['pexels'] ?? ['professional workspace'];
            $pexelsMax = min(4, $remaining);
            $this->plog($vslId, 'Pexels: searching...');
            foreach (array_slice($keywords, 0, 3) as $kw) {
                if (count($allImages) >= $pexelsMax) break;
                $photos = $pexels->searchPhotos($kw, 2, 'landscape');
                foreach ($photos as $photo) {
                    if (count($allImages) >= $pexelsMax) break;
                    $url = $photo['url'] ?? '';
                    if (empty($url)) continue;
                    $localFile = $this->downloadAndResize($url, 'pexels');
                    if ($localFile) {
                        $allImages[] = $localFile;
                        $cleanupImages[] = $localFile;
                    }
                }
                usleep(300000);
            }
            $remaining -= count($allImages);
            $this->plog($vslId, 'Pexels photos: ' . count($allImages));
        }

        // 2b) KI-Bilder via fal.ai (max 2)
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey && $remaining > 0) {
            $aiCount = 0;
            $imgTarget = min(2, $remaining);
            try {
                $fal = new FalAiService($falKey);
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $style, $imgTarget);
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                    if (isset($result['success']) && $result['success'] && isset($result['data']['images'][0]['url'])) {
                        $localFile = $this->downloadAndResize($result['data']['images'][0]['url'], 'ai');
                        if ($localFile) {
                            $allImages[] = $localFile;
                            $cleanupImages[] = $localFile;
                            $aiCount++;
                        }
                    }
                }
                $remaining -= $aiCount;
                $this->plog($vslId, 'AI images: ' . $aiCount);
            } catch (\Throwable $e) { $this->plog($vslId, 'fal.ai skip: ' . $e->getMessage()); }
        }

        // 2c) Infografik-Slides als Akzent (max 2)
        if ($remaining > 0) {
            $slideData = InfographicSlideService::extractFromScript($script, $headline, 'de');
            $infoSlides = InfographicSlideService::generateForLesson($slideData, 1, 1, -1, $nicheProfile['theme'] ?? null);
            $infoSlides = array_slice($infoSlides, 0, min(2, $remaining));
            $cleanupImages = array_merge($cleanupImages, $infoSlides);
            $this->plog($vslId, 'Infographic slides: ' . count($infoSlides));
        } else {
            $infoSlides = [];
        }

        // 2d) Alles mischen
        $allImages = $this->shuffleVisuals($allImages, $infoSlides);

        // Fallback
        if (count($allImages) < 2) {
            $renderer = new VideoRenderService();
            $fb = $renderer->generateSlideImage($headline, '', ['bg_color_1' => '#0F172A', 'bg_color_2' => '#1E40AF']);
            if ($fb) { $allImages[] = $fb; $cleanupImages[] = $fb; }
        }
        $this->plog($vslId, 'Total visuals: ' . count($allImages) . ' (max ' . self::MAX_IMAGES . ')');
        $steps[] = 'slides_created';

        // 3) EnhancedVideoRenderer — DIREKT renderMultiSlide (kein B-Roll)
        $renderer = new EnhancedVideoRenderer($this->wid, 'de');
        $videoResult = $renderer->render($audioPath, [
            'title' => $headline, 'topic' => $topic,
            'chapter_number' => 1, 'total_chapters' => 1,
            'images' => $allImages,
            'visual' => ['use_broll' => false, 'broll_clips' => 0],
        ]);

        // v1.3: Render-Fehler loggen
        if (!($videoResult['success'] ?? false)) {
            $renderErr = $videoResult['error'] ?? 'unbekannt';
            $this->plog($vslId, 'Render FAIL (1. Versuch): ' . $renderErr);

            // Retry mit weniger Bildern (halbieren)
            $halfImages = array_slice($allImages, 0, (int)ceil(count($allImages) / 2));
            $this->plog($vslId, 'Retry mit ' . count($halfImages) . ' Bildern...');
            $videoResult = $renderer->render($audioPath, [
                'title' => $headline, 'topic' => $topic,
                'chapter_number' => 1, 'total_chapters' => 1,
                'images' => $halfImages,
                'visual' => ['use_broll' => false, 'broll_clips' => 0],
            ]);

            if (!($videoResult['success'] ?? false)) {
                $this->plog($vslId, 'Render FAIL (2. Versuch): ' . ($videoResult['error'] ?? '?'));
                $errors[] = 'Render: ' . ($videoResult['error'] ?? '?');
            }
        }

        if ($videoResult['success'] ?? false) {
            $steps[] = 'video_rendered';
            $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . ($videoResult['duration_seconds'] ?? 0) . 's mode=' . ($videoResult['render_mode'] ?? '?'));

            // 4) Bunny Upload
            $bunny = BunnyService::fromWebApp($this->wid);
            if (!$bunny) { $errors[] = 'Bunny null'; $this->plog($vslId, 'Bunny FAIL'); }
            else {
                $this->plog($vslId, 'Upload start...');
                $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $topic);
                if (!($uploadResult['success'] ?? false)) {
                    $errors[] = 'Upload fail';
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

        @unlink($audioPath);
        foreach ($cleanupImages as $img) { if (file_exists($img)) @unlink($img); }

        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * Bild herunterladen und auf 1920x1080 skalieren (verhindert FFmpeg-Speicherprobleme)
     */
    private function downloadAndResize(string $url, string $prefix): ?string
    {
        $imgData = @file_get_contents($url);
        if (!$imgData || strlen($imgData) < 1000) return null;

        $tmpFile = self::VID_DIR . '/' . uniqid($prefix . '_') . '.jpg';
        file_put_contents($tmpFile, $imgData);

        // GD resize auf 1920x1080
        $info = @getimagesize($tmpFile);
        if (!$info) { @unlink($tmpFile); return null; }

        $srcW = $info[0]; $srcH = $info[1];
        if ($srcW > 1920 || $srcH > 1080) {
            $src = match ($info['mime']) {
                'image/jpeg' => @imagecreatefromjpeg($tmpFile),
                'image/png' => @imagecreatefrompng($tmpFile),
                'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpFile) : false,
                default => false,
            };
            if ($src) {
                $dst = imagecreatetruecolor(1920, 1080);
                // Cover-Crop: Bild fuellt 1920x1080 komplett
                $srcRatio = $srcW / $srcH;
                $dstRatio = 1920 / 1080;
                if ($srcRatio > $dstRatio) {
                    $cropH = $srcH;
                    $cropW = (int)($srcH * $dstRatio);
                    $cropX = (int)(($srcW - $cropW) / 2);
                    $cropY = 0;
                } else {
                    $cropW = $srcW;
                    $cropH = (int)($srcW / $dstRatio);
                    $cropX = 0;
                    $cropY = (int)(($srcH - $cropH) / 2);
                }
                imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, 1920, 1080, $cropW, $cropH);
                imagejpeg($dst, $tmpFile, 90);
                imagedestroy($src);
                imagedestroy($dst);
            }
        }
        return file_exists($tmpFile) ? $tmpFile : null;
    }

    private function shuffleVisuals(array $photoImages, array $infoSlides): array
    {
        if (empty($photoImages)) return $infoSlides;
        if (empty($infoSlides)) return $photoImages;
        $result = [];
        $infoIdx = 0;
        $gap = max(2, (int)ceil(count($photoImages) / (count($infoSlides) + 1)));
        foreach ($photoImages as $i => $photo) {
            $result[] = $photo;
            if (($i + 1) % $gap === 0 && $infoIdx < count($infoSlides)) {
                $result[] = $infoSlides[$infoIdx++];
            }
        }
        while ($infoIdx < count($infoSlides)) { $result[] = $infoSlides[$infoIdx++]; }
        return $result;
    }
}

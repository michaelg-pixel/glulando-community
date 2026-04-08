<?php
/**
 * glulando.de — VSL Video Pipeline v1.4
 * v1.4: ★ Text-Overlay auf jedem Slide — gesprochener Text wechselt mit Bild
 * v1.3: Max 8, Resize, Retry
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];
    private const LOG_FILE = '/tmp/vsl-pipeline.log';
    private const VID_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const MAX_IMAGES = 8;
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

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
        if (!$ttsResult['success']) { $this->plog($vslId, 'TTS FAIL'); return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS fail']]; }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = (int)($ttsResult['duration_seconds'] ?? 0);
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Visuals sammeln (max 8)
        $allImages = []; $cleanupImages = [];
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);
        $remaining = self::MAX_IMAGES;

        // 2a) Pexels FOTOS (max 4)
        $pexels = PexelsService::fromWebApp($this->wid);
        if ($pexels) {
            $keywords = $nicheProfile['pexels'] ?? ['professional'];
            $this->plog($vslId, 'Pexels: searching...');
            foreach (array_slice($keywords, 0, 3) as $kw) {
                if (count($allImages) >= 4) break;
                $photos = $pexels->searchPhotos($kw, 2, 'landscape');
                foreach ($photos as $photo) {
                    if (count($allImages) >= 4) break;
                    $f = $this->downloadAndResize($photo['url'] ?? '', 'pexels');
                    if ($f) { $allImages[] = $f; $cleanupImages[] = $f; }
                }
                usleep(300000);
            }
            $remaining -= count($allImages);
            $this->plog($vslId, 'Pexels: ' . count($allImages));
        }

        // 2b) fal.ai (max 2)
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey && $remaining > 0) {
            $aiCount = 0;
            try {
                $fal = new FalAiService($falKey);
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $nicheProfile['style'] ?? 'professional', min(2, $remaining));
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'landscape_16_9']);
                    if (($result['success'] ?? false) && isset($result['data']['images'][0]['url'])) {
                        $f = $this->downloadAndResize($result['data']['images'][0]['url'], 'ai');
                        if ($f) { $allImages[] = $f; $cleanupImages[] = $f; $aiCount++; }
                    }
                }
                $remaining -= $aiCount;
                $this->plog($vslId, 'AI: ' . $aiCount);
            } catch (\Throwable $e) { $this->plog($vslId, 'fal skip: ' . $e->getMessage()); }
        }

        // 2c) Infografik-Akzente (max 2)
        $infoSlides = [];
        if ($remaining > 0) {
            $slideData = InfographicSlideService::extractFromScript($script, $headline, 'de');
            $infoSlides = InfographicSlideService::generateForLesson($slideData, 1, 1, -1, $nicheProfile['theme'] ?? null);
            $infoSlides = array_slice($infoSlides, 0, min(2, $remaining));
            $cleanupImages = array_merge($cleanupImages, $infoSlides);
            $this->plog($vslId, 'Infographic: ' . count($infoSlides));
        }

        $allImages = $this->shuffleVisuals($allImages, $infoSlides);

        if (count($allImages) < 2) {
            $r = new VideoRenderService();
            $fb = $r->generateSlideImage($headline, '', ['bg_color_1'=>'#0F172A','bg_color_2'=>'#1E40AF']);
            if ($fb) { $allImages[] = $fb; $cleanupImages[] = $fb; }
        }

        // ★ v1.4: Text-Overlay auf jedes Bild brennen
        $textSegments = $this->extractTextSegments($script, count($allImages));
        foreach ($allImages as $i => $imgPath) {
            $text = isset($textSegments[$i]) ? $textSegments[$i] : '';
            if (!empty($text) && !str_contains($imgPath, 'slide_')) {
                // Nur auf Fotos/AI-Bilder, nicht auf Infografik-Slides (die haben schon Text)
                $this->burnTextOverlay($imgPath, $text);
            }
        }
        $this->plog($vslId, 'Total visuals: ' . count($allImages) . ' mit Text-Overlay');
        $steps[] = 'slides_created';

        // 3) Render
        $renderer = new EnhancedVideoRenderer($this->wid, 'de');
        $videoResult = $renderer->render($audioPath, [
            'title' => '', 'topic' => $topic,
            'chapter_number' => 1, 'total_chapters' => 1,
            'images' => $allImages,
            'visual' => ['use_broll' => false, 'broll_clips' => 0],
        ]);

        if (!($videoResult['success'] ?? false)) {
            $this->plog($vslId, 'Render FAIL (1): ' . ($videoResult['error'] ?? '?'));
            $half = array_slice($allImages, 0, (int)ceil(count($allImages) / 2));
            $this->plog($vslId, 'Retry mit ' . count($half) . '...');
            $videoResult = $renderer->render($audioPath, [
                'title' => '', 'topic' => $topic,
                'chapter_number' => 1, 'total_chapters' => 1,
                'images' => $half,
                'visual' => ['use_broll' => false, 'broll_clips' => 0],
            ]);
            if (!($videoResult['success'] ?? false)) {
                $this->plog($vslId, 'Render FAIL (2): ' . ($videoResult['error'] ?? '?'));
                $errors[] = 'Render: ' . ($videoResult['error'] ?? '?');
            }
        }

        if ($videoResult['success'] ?? false) {
            $steps[] = 'video_rendered';
            $this->plog($vslId, 'Render OK: ' . filesize($videoResult['file']) . 'B ' . ($videoResult['duration_seconds'] ?? 0) . 's mode=' . ($videoResult['render_mode'] ?? '?'));

            $bunny = BunnyService::fromWebApp($this->wid);
            if ($bunny) {
                $this->plog($vslId, 'Upload...');
                $uploadResult = $bunny->uploadFile($videoResult['file'], 'VSL: ' . $topic);
                if ($uploadResult['success'] ?? false) {
                    $videoUrl = $uploadResult['embed_url'] ?? '';
                    $steps[] = 'uploaded';
                    $this->plog($vslId, 'Upload OK: ' . $videoUrl);
                    try { $vid = $uploadResult['video_id'] ?? ''; $vDur = $videoResult['duration_seconds'] ?? 0;
                        if ($vid && $vDur > 3) { $srt = SrtGeneratorService::fromScript($script, $vDur * 1000); if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; } }
                    } catch (\Throwable $e) {}
                } else { $this->plog($vslId, 'Upload FAIL'); $errors[] = 'Upload fail'; }
            }
            if (isset($videoResult['file'])) @unlink($videoResult['file']);
        }

        @unlink($audioPath);
        foreach ($cleanupImages as $img) { if (file_exists($img)) @unlink($img); }
        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * ★ v1.4: Text-Overlay auf Bild brennen — halbtransparente Box + weisser Text
     */
    private function burnTextOverlay(string $imagePath, string $text): void
    {
        $text = trim($text);
        if (empty($text) || mb_strlen($text) < 10) return;

        $info = @getimagesize($imagePath);
        if (!$info) return;

        $src = match ($info['mime']) {
            'image/jpeg' => @imagecreatefromjpeg($imagePath),
            'image/png' => @imagecreatefrompng($imagePath),
            default => false,
        };
        if (!$src) return;

        $w = imagesx($src); $h = imagesy($src);
        $font = file_exists(self::FONT_REG) ? self::FONT_REG : self::FONT;

        // Text auf max 2 Zeilen kuerzen
        $maxChars = 80;
        if (mb_strlen($text) > $maxChars) {
            $text = mb_substr($text, 0, $maxChars);
            $lastSpace = mb_strrpos($text, ' ');
            if ($lastSpace > 40) $text = mb_substr($text, 0, $lastSpace);
            $text .= '...';
        }

        // Text umbrechen
        $fontSize = 28;
        $maxWidth = $w - 120;
        $wrapped = $this->wrapText($text, $font, $fontSize, $maxWidth);
        $lines = explode("\n", $wrapped);
        $lineCount = count($lines);

        // Box-Hoehe berechnen
        $lineH = 42;
        $boxH = ($lineCount * $lineH) + 50;
        $boxY = $h - $boxH;

        // Halbtransparente schwarze Box
        $overlay = imagecolorallocatealpha($src, 0, 0, 0, 50);
        imagefilledrectangle($src, 0, $boxY, $w, $h, $overlay);

        // Akzent-Linie oben
        $accent = imagecolorallocate($src, 99, 102, 241);
        imagefilledrectangle($src, 0, $boxY, $w, $boxY + 3, $accent);

        // Weisser Text
        $white = imagecolorallocate($src, 255, 255, 255);
        $textY = $boxY + 30;
        foreach ($lines as $line) {
            imagettftext($src, $fontSize, 0, 60, $textY, $white, $font, trim($line));
            $textY += $lineH;
        }

        // Speichern
        if ($info['mime'] === 'image/png') { imagepng($src, $imagePath); }
        else { imagejpeg($src, $imagePath, 92); }
        imagedestroy($src);
    }

    /**
     * Script in N gleichgrosse Text-Segmente splitten
     */
    private function extractTextSegments(string $script, int $count): array
    {
        $sentences = preg_split('/(?<=[.!?])\s+/', trim($script));
        $sentences = array_values(array_filter($sentences, fn($s) => mb_strlen(trim($s)) > 15));

        if (empty($sentences)) return array_fill(0, $count, '');
        if ($count < 1) $count = 1;

        $perSegment = max(1, (int)ceil(count($sentences) / $count));
        $segments = [];
        for ($i = 0; $i < $count; $i++) {
            $chunk = array_slice($sentences, $i * $perSegment, $perSegment);
            if (!empty($chunk)) {
                // Ersten Satz als Kernaussage nehmen
                $segments[] = $chunk[0];
            } else {
                $segments[] = '';
            }
        }
        return $segments;
    }

    private function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text);
        $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = @imagettfbbox($size, 0, $font, $test);
            if ($box && abs($box[2] - $box[0]) > $maxW && $line) {
                $lines[] = $line; $line = $w;
            } else { $line = $test; }
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }

    private function downloadAndResize(string $url, string $prefix): ?string
    {
        if (empty($url)) return null;
        $imgData = @file_get_contents($url);
        if (!$imgData || strlen($imgData) < 1000) return null;
        $tmpFile = self::VID_DIR . '/' . uniqid($prefix . '_') . '.jpg';
        file_put_contents($tmpFile, $imgData);
        $info = @getimagesize($tmpFile);
        if (!$info) { @unlink($tmpFile); return null; }
        $srcW = $info[0]; $srcH = $info[1];
        if ($srcW > 1920 || $srcH > 1080) {
            $src = match ($info['mime']) { 'image/jpeg'=>@imagecreatefromjpeg($tmpFile), 'image/png'=>@imagecreatefrompng($tmpFile), 'image/webp'=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($tmpFile):false, default=>false };
            if ($src) {
                $dst = imagecreatetruecolor(1920, 1080);
                $srcR = $srcW / $srcH; $dstR = 1920 / 1080;
                if ($srcR > $dstR) { $cH=$srcH; $cW=(int)($srcH*$dstR); $cX=(int)(($srcW-$cW)/2); $cY=0; }
                else { $cW=$srcW; $cH=(int)($srcW/$dstR); $cX=0; $cY=(int)(($srcH-$cH)/2); }
                imagecopyresampled($dst, $src, 0, 0, $cX, $cY, 1920, 1080, $cW, $cH);
                imagejpeg($dst, $tmpFile, 90);
                imagedestroy($src); imagedestroy($dst);
            }
        }
        return file_exists($tmpFile) ? $tmpFile : null;
    }

    private function shuffleVisuals(array $photos, array $infos): array
    {
        if (empty($photos)) return $infos;
        if (empty($infos)) return $photos;
        $result = []; $ii = 0;
        $gap = max(2, (int)ceil(count($photos) / (count($infos) + 1)));
        foreach ($photos as $i => $p) {
            $result[] = $p;
            if (($i + 1) % $gap === 0 && $ii < count($infos)) $result[] = $infos[$ii++];
        }
        while ($ii < count($infos)) $result[] = $infos[$ii++];
        return $result;
    }
}

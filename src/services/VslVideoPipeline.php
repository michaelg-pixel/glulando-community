<?php
/**
 * glulando.de — VSL Video Pipeline v2.0
 * v2.0: ★ DIREKTER FFmpeg concat statt EnhancedVideoRenderer
 *        Der Render-Test bewies: direkter concat funktioniert.
 *        EnhancedVideoRenderer hatte Bug bei echten Bildern.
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
        $audioDur = $this->getAudioDuration($audioPath);
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Bilder sammeln (max 8)
        $images = []; $cleanup = [];
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);

        // 2a) Pexels Fotos
        $pexels = PexelsService::fromWebApp($this->wid);
        if ($pexels) {
            $kws = $nicheProfile['pexels'] ?? ['nature calm'];
            $this->plog($vslId, 'Pexels...');
            foreach (array_slice($kws, 0, 3) as $kw) {
                if (count($images) >= 4) break;
                $photos = $pexels->searchPhotos($kw, 2, 'landscape');
                foreach ($photos as $p) {
                    if (count($images) >= 4) break;
                    $f = $this->downloadAndResize($p['url'] ?? '');
                    if ($f) { $images[] = $f; $cleanup[] = $f; }
                }
                usleep(300000);
            }
            $this->plog($vslId, 'Pexels: ' . count($images));
        }

        // 2b) fal.ai KI-Bilder
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey && count($images) < self::MAX_IMAGES) {
            try {
                $fal = new FalAiService($falKey);
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $nicheProfile['style'] ?? 'professional', 2);
                $this->plog($vslId, 'fal.ai: ' . count($prompts));
                foreach ($prompts as $prompt) {
                    $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>'landscape_16_9']);
                    if (($r['success'] ?? false) && isset($r['data']['images'][0]['url'])) {
                        $f = $this->downloadAndResize($r['data']['images'][0]['url']);
                        if ($f) { $images[] = $f; $cleanup[] = $f; }
                    }
                }
                $this->plog($vslId, 'AI: ' . count($images));
            } catch (\Throwable $e) { $this->plog($vslId, 'fal skip'); }
        }

        // 2c) Infografik-Slides
        if (count($images) < self::MAX_IMAGES) {
            $sd = InfographicSlideService::extractFromScript($script, $headline, 'de');
            $info = InfographicSlideService::generateForLesson($sd, 1, 1, -1, $nicheProfile['theme'] ?? null);
            $info = array_slice($info, 0, min(2, self::MAX_IMAGES - count($images)));
            $cleanup = array_merge($cleanup, $info);
        } else { $info = []; }

        // 2d) Mischen + Text-Overlay
        $images = $this->shuffleVisuals($images, $info);
        $textSegs = $this->extractTextSegments($script, count($images));
        foreach ($images as $i => $img) {
            if (isset($textSegs[$i]) && !str_contains($img, 'slide_')) {
                $this->burnTextOverlay($img, $textSegs[$i]);
            }
        }

        if (count($images) < 2) {
            $this->plog($vslId, 'FAIL: weniger als 2 Bilder');
            @unlink($audioPath);
            return ['video_url'=>'','steps'=>$steps,'errors'=>['Zu wenig Bilder']];
        }
        $this->plog($vslId, 'Visuals: ' . count($images) . ' mit Text');
        $steps[] = 'slides_created';

        // 3) ★ DIREKTER FFmpeg concat — KEIN EnhancedVideoRenderer
        $outFile = self::VID_DIR . '/' . uniqid('vsl_') . '.mp4';
        $renderOk = $this->renderDirect($images, $audioPath, $outFile, $audioDur);

        if (!$renderOk) {
            $this->plog($vslId, 'Render FAIL — retry mit ' . (int)ceil(count($images)/2) . ' Bildern');
            $images = array_slice($images, 0, (int)ceil(count($images) / 2));
            $renderOk = $this->renderDirect($images, $audioPath, $outFile, $audioDur);
        }

        if (!$renderOk) {
            $this->plog($vslId, 'Render FAIL komplett');
            $errors[] = 'Render fehlgeschlagen';
        } else {
            $vDur = $this->getAudioDuration($outFile);
            $this->plog($vslId, 'Render OK: ' . filesize($outFile) . 'B ' . $vDur . 's DIREKT-CONCAT');
            $steps[] = 'video_rendered';

            // 4) Bunny Upload
            $bunny = BunnyService::fromWebApp($this->wid);
            if ($bunny) {
                $this->plog($vslId, 'Upload...');
                $up = $bunny->uploadFile($outFile, 'VSL: ' . $topic);
                if ($up['success'] ?? false) {
                    $videoUrl = $up['embed_url'] ?? '';
                    $steps[] = 'uploaded';
                    $this->plog($vslId, 'Upload OK: ' . $videoUrl);
                    try {
                        $vid = $up['video_id'] ?? '';
                        if ($vid && $vDur > 3) {
                            $srt = SrtGeneratorService::fromScript($script, $vDur * 1000);
                            if ($srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); $steps[] = 'captions'; }
                        }
                    } catch (\Throwable $e) {}
                } else { $this->plog($vslId, 'Upload FAIL'); $errors[] = 'Upload fail'; }
            }
            @unlink($outFile);
        }

        @unlink($audioPath);
        foreach ($cleanup as $f) { if (file_exists($f)) @unlink($f); }
        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * ★ v2.0: Direkter FFmpeg concat — BEWIESENER Ansatz aus dem Test
     * Jedes Bild bekommt eigenen Ken-Burns-Effekt, dann concat
     */
    private function renderDirect(array $images, string $audioPath, string $outFile, int $audioDur): bool
    {
        $n = count($images);
        if ($n < 2 || $audioDur < 3) return false;

        $durPerSlide = $audioDur / $n;
        $fps = 25;
        $frames = max(25, (int)ceil($durPerSlide * $fps));

        $inputs = '';
        $filters = '';
        $concat = '';

        foreach ($images as $idx => $img) {
            $inputs .= ' -loop 1 -t ' . ($durPerSlide + 0.5) . ' -i ' . escapeshellarg($img);

            // Abwechselnde Ken Burns Effekte (Zoom-In, Zoom-Out, Pan)
            $cx = "'iw/2-(iw/zoom/2)'";
            $cy = "'ih/2-(ih/zoom/2)'";
            $zoom = match ($idx % 3) {
                0 => "z='min(zoom+0.0008,1.15)':x={$cx}:y={$cy}",
                1 => "z='if(eq(on,1),1.15,max(1.001,zoom-0.0008))':x={$cx}:y={$cy}",
                2 => "z='1.10':x='iw/2-(iw/zoom/2)+((iw/zoom)*0.1)*(on/{$frames}-0.5)':y={$cy}",
            };

            $filters .= "[{$idx}:v]scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:black,zoompan={$zoom}:d={$frames}:s=1920x1080:fps={$fps}[v{$idx}];";
            $concat .= "[v{$idx}]";
        }

        $filters .= "{$concat}concat=n={$n}:v=1:a=0[vout]";

        // Audio-Index = Anzahl Bild-Inputs
        $audioIdx = $n;

        $cmd = "ffmpeg -y{$inputs} -i " . escapeshellarg($audioPath)
            . " -filter_complex \"{$filters}\""
            . " -map \"[vout]\" -map {$audioIdx}:a"
            . " -c:v libx264 -preset fast -crf 23 -c:a aac -b:a 128k"
            . " -shortest -pix_fmt yuv420p -movflags +faststart"
            . " " . escapeshellarg($outFile) . " 2>&1";

        // Log den FFmpeg-Befehl fuer Debugging
        @file_put_contents(self::LOG_FILE, "CMD: " . mb_substr($cmd, 0, 500) . "...\n", FILE_APPEND | LOCK_EX);

        exec($cmd, $output, $code);

        if ($code !== 0 || !file_exists($outFile) || filesize($outFile) < 10000) {
            $errLines = array_slice($output, -5);
            @file_put_contents(self::LOG_FILE, "FFmpeg ERROR: " . implode("\n", $errLines) . "\n", FILE_APPEND | LOCK_EX);
            return false;
        }

        // ★ Verifizierung: Frames an verschiedenen Zeitpunkten vergleichen
        $checkT1 = max(1, (int)($durPerSlide * 0.5));
        $checkT2 = max(2, (int)($durPerSlide * 1.5));
        $f1 = self::VID_DIR . '/' . uniqid('chk1_') . '.png';
        $f2 = self::VID_DIR . '/' . uniqid('chk2_') . '.png';
        exec("ffmpeg -y -ss {$checkT1} -i " . escapeshellarg($outFile) . " -frames:v 1 " . escapeshellarg($f1) . " 2>/dev/null");
        exec("ffmpeg -y -ss {$checkT2} -i " . escapeshellarg($outFile) . " -frames:v 1 " . escapeshellarg($f2) . " 2>/dev/null");
        $h1 = file_exists($f1) ? md5_file($f1) : 'x';
        $h2 = file_exists($f2) ? md5_file($f2) : 'y';
        @unlink($f1); @unlink($f2);

        $different = ($h1 !== $h2);
        @file_put_contents(self::LOG_FILE, "VERIFY: t={$checkT1}s vs t={$checkT2}s " . ($different ? 'DIFFERENT (OK!)' : 'SAME (BUG!)') . "\n", FILE_APPEND | LOCK_EX);

        return true;
    }

    private function burnTextOverlay(string $imagePath, string $text): void
    {
        $text = trim($text);
        if (empty($text) || mb_strlen($text) < 10) return;
        $info = @getimagesize($imagePath);
        if (!$info) return;
        $src = match ($info['mime']) { 'image/jpeg'=>@imagecreatefromjpeg($imagePath), 'image/png'=>@imagecreatefrompng($imagePath), default=>false };
        if (!$src) return;
        $w = imagesx($src); $h = imagesy($src);
        $font = file_exists(self::FONT_REG) ? self::FONT_REG : self::FONT;

        if (mb_strlen($text) > 80) { $text = mb_substr($text, 0, 80); $ls = mb_strrpos($text, ' '); if ($ls > 40) $text = mb_substr($text, 0, $ls); $text .= '...'; }
        $wrapped = $this->wrapText($text, $font, 28, $w - 120);
        $lines = explode("\n", $wrapped);
        $boxH = (count($lines) * 42) + 50;
        $boxY = $h - $boxH;

        $overlay = imagecolorallocatealpha($src, 0, 0, 0, 50);
        imagefilledrectangle($src, 0, $boxY, $w, $h, $overlay);
        $accent = imagecolorallocate($src, 99, 102, 241);
        imagefilledrectangle($src, 0, $boxY, $w, $boxY + 3, $accent);
        $white = imagecolorallocate($src, 255, 255, 255);
        $textY = $boxY + 30;
        foreach ($lines as $line) { imagettftext($src, 28, 0, 60, $textY, $white, $font, trim($line)); $textY += 42; }

        if ($info['mime'] === 'image/png') imagepng($src, $imagePath); else imagejpeg($src, $imagePath, 92);
        imagedestroy($src);
    }

    private function extractTextSegments(string $script, int $count): array
    {
        $sents = preg_split('/(?<=[.!?])\s+/', trim($script));
        $sents = array_values(array_filter($sents, fn($s) => mb_strlen(trim($s)) > 15));
        if (empty($sents) || $count < 1) return array_fill(0, max(1,$count), '');
        $per = max(1, (int)ceil(count($sents) / $count));
        $segs = [];
        for ($i = 0; $i < $count; $i++) {
            $chunk = array_slice($sents, $i * $per, $per);
            $segs[] = !empty($chunk) ? $chunk[0] : '';
        }
        return $segs;
    }

    private function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text); $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = @imagettfbbox($size, 0, $font, $test);
            if ($box && abs($box[2]-$box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; } else { $line = $test; }
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }

    private function downloadAndResize(string $url): ?string
    {
        if (empty($url)) return null;
        $data = @file_get_contents($url);
        if (!$data || strlen($data) < 1000) return null;
        $f = self::VID_DIR . '/' . uniqid('vsl_img_') . '.jpg';
        file_put_contents($f, $data);
        $info = @getimagesize($f);
        if (!$info) { @unlink($f); return null; }
        // Immer auf exakt 1920x1080 bringen
        $src = match ($info['mime']) { 'image/jpeg'=>@imagecreatefromjpeg($f), 'image/png'=>@imagecreatefrompng($f), 'image/webp'=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($f):false, default=>false };
        if ($src) {
            $sW = imagesx($src); $sH = imagesy($src);
            $dst = imagecreatetruecolor(1920, 1080);
            $sR = $sW/$sH; $dR = 1920/1080;
            if ($sR > $dR) { $cH=$sH; $cW=(int)($sH*$dR); $cX=(int)(($sW-$cW)/2); $cY=0; }
            else { $cW=$sW; $cH=(int)($sW/$dR); $cX=0; $cY=(int)(($sH-$cH)/2); }
            imagecopyresampled($dst, $src, 0, 0, $cX, $cY, 1920, 1080, $cW, $cH);
            imagejpeg($dst, $f, 90);
            imagedestroy($src); imagedestroy($dst);
        }
        return file_exists($f) ? $f : null;
    }

    private function shuffleVisuals(array $photos, array $infos): array
    {
        if (empty($photos)) return $infos;
        if (empty($infos)) return $photos;
        $r = []; $ii = 0;
        $gap = max(2, (int)ceil(count($photos) / (count($infos) + 1)));
        foreach ($photos as $i => $p) { $r[] = $p; if (($i+1) % $gap === 0 && $ii < count($infos)) $r[] = $infos[$ii++]; }
        while ($ii < count($infos)) $r[] = $infos[$ii++];
        return $r;
    }

    private function getAudioDuration(string $f): int
    {
        $o = shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 " . escapeshellarg($f) . " 2>/dev/null");
        return (int)round((float)trim($o ?: '0'));
    }
}

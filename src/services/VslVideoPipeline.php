<?php
/**
 * glulando.de — VSL Video Pipeline v2.2
 * v2.2: ★ Hauptsaechlich Infografik-Slides + 2-3 KI-Bilder ohne Text als Akzent
 *        Kein Text-Overlay auf Fotos mehr (sah schlecht aus)
 * v2.1: Einzelne Clips + concat demuxer (funktioniert!)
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
        if (!$ttsResult['success']) { $this->plog($vslId, 'TTS FAIL'); return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS fail']]; }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = $this->getDuration($audioPath);
        $this->plog($vslId, 'TTS OK: ' . filesize($audioPath) . 'B ' . $audioDur . 's');

        // 2) Infografik-Slides als Hauptcontent (6-10 Slides)
        $cleanup = [];
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);
        $sections = $this->splitScript($script, $headline);
        $this->plog($vslId, 'Sektionen: ' . count($sections));

        $infoSlides = [];
        foreach ($sections as $i => $section) {
            $slideData = InfographicSlideService::extractFromScript($section['text'], $section['title'], 'de');
            $sectionSlides = InfographicSlideService::generateForLesson($slideData, $i + 1, count($sections), $i, $nicheProfile['theme'] ?? null);
            $infoSlides = array_merge($infoSlides, $sectionSlides);
            $cleanup = array_merge($cleanup, $sectionSlides);
        }
        $this->plog($vslId, 'Infografik-Slides: ' . count($infoSlides));

        // 3) KI-Bilder als visuelle Pause (2-3, OHNE Text-Overlay)
        $aiImages = [];
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey) {
            try {
                $fal = new FalAiService($falKey);
                $aiCount = min(3, max(2, (int)($audioDur / 90)));
                $prompts = VisualQualityEngine::aiImagePrompts($headline, mb_substr($script, 0, 400), $nicheProfile['category'] ?? 'general', $nicheProfile['style'] ?? 'professional', $aiCount);
                $this->plog($vslId, 'fal.ai: ' . count($prompts) . ' prompts');
                foreach ($prompts as $prompt) {
                    $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>'landscape_16_9']);
                    if (($r['success'] ?? false) && isset($r['data']['images'][0]['url'])) {
                        $f = $this->downloadAndResize($r['data']['images'][0]['url']);
                        if ($f) { $aiImages[] = $f; $cleanup[] = $f; }
                    }
                }
                $this->plog($vslId, 'KI-Bilder: ' . count($aiImages));
            } catch (\Throwable $e) { $this->plog($vslId, 'fal skip'); }
        }

        // 4) Mischen: Infografik-Slides + KI-Bilder dazwischen
        $allImages = $this->interleave($infoSlides, $aiImages);

        if (count($allImages) < 2) {
            $this->plog($vslId, 'FAIL: <2 Visuals');
            @unlink($audioPath);
            foreach ($cleanup as $f) @unlink($f);
            return ['video_url'=>'','steps'=>$steps,'errors'=>['Zu wenig Visuals']];
        }

        // Max 10 Visuals fuer Performance
        if (count($allImages) > 10) $allImages = array_slice($allImages, 0, 10);
        $this->plog($vslId, 'Total Visuals: ' . count($allImages));
        $steps[] = 'slides_created';

        // 5) Einzelne Clips + concat demuxer (bewiesener Ansatz)
        $outFile = self::VID_DIR . '/' . uniqid('vsl_') . '.mp4';
        $renderOk = $this->renderClipConcat($vslId, $allImages, $audioPath, $outFile, $audioDur);

        if (!$renderOk) {
            $this->plog($vslId, 'Render FAIL');
            $errors[] = 'Render fehlgeschlagen';
        } else {
            $vDur = $this->getDuration($outFile);
            $this->plog($vslId, 'Render OK: ' . filesize($outFile) . 'B ' . $vDur . 's');
            $steps[] = 'video_rendered';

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
                } else { $this->plog($vslId, 'Upload FAIL'); $errors[] = 'Upload'; }
            }
            @unlink($outFile);
        }

        @unlink($audioPath);
        foreach ($cleanup as $f) { if (file_exists($f)) @unlink($f); }
        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    /**
     * Einzelne Clips + concat demuxer (bewiesener Ansatz aus v2.1)
     */
    private function renderClipConcat(int $vslId, array $images, string $audioPath, string $outFile, int $audioDur): bool
    {
        $n = count($images);
        if ($n < 2 || $audioDur < 3) return false;
        $durPerSlide = (int)ceil($audioDur / $n);
        $clipFiles = [];
        $listFile = self::VID_DIR . '/' . uniqid('list_') . '.txt';
        $listContent = '';

        foreach ($images as $idx => $img) {
            $clipFile = self::VID_DIR . '/' . uniqid('clip_') . '.mp4';
            $cmd = 'ffmpeg -y -loop 1 -t ' . ($durPerSlide + 1) . ' -i ' . escapeshellarg($img)
                . ' -vf "scale=1920:1080:force_original_aspect_ratio=decrease,pad=1920:1080:(ow-iw)/2:(oh-ih)/2:black,fps=25"'
                . ' -c:v libx264 -preset fast -crf 23 -pix_fmt yuv420p -t ' . $durPerSlide
                . ' ' . escapeshellarg($clipFile) . ' 2>&1';
            exec($cmd, $out, $code);
            if ($code === 0 && file_exists($clipFile) && filesize($clipFile) > 1000) {
                $clipFiles[] = $clipFile;
                $listContent .= "file " . escapeshellarg($clipFile) . "\n";
            } else {
                $this->plog($vslId, 'Clip ' . $idx . ' FAIL');
                foreach ($clipFiles as $cf) @unlink($cf);
                return false;
            }
        }
        $this->plog($vslId, 'Clips: ' . count($clipFiles) . ' a ' . $durPerSlide . 's');

        file_put_contents($listFile, $listContent);
        $concatFile = self::VID_DIR . '/' . uniqid('concat_') . '.mp4';
        exec('ffmpeg -y -f concat -safe 0 -i ' . escapeshellarg($listFile) . ' -c copy ' . escapeshellarg($concatFile) . ' 2>&1', $out2, $code2);
        @unlink($listFile);

        if ($code2 !== 0 || !file_exists($concatFile)) {
            $this->plog($vslId, 'Concat FAIL');
            foreach ($clipFiles as $cf) @unlink($cf);
            return false;
        }

        exec('ffmpeg -y -i ' . escapeshellarg($concatFile) . ' -i ' . escapeshellarg($audioPath)
            . ' -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart ' . escapeshellarg($outFile) . ' 2>&1', $out3, $code3);
        @unlink($concatFile);
        foreach ($clipFiles as $cf) @unlink($cf);

        if ($code3 !== 0 || !file_exists($outFile) || filesize($outFile) < 10000) {
            $this->plog($vslId, 'Audio-Merge FAIL');
            return false;
        }

        // Verifizierung
        $t1 = max(1, (int)($durPerSlide * 0.5));
        $t2 = max(2, (int)($durPerSlide * 1.5));
        $f1 = self::VID_DIR . '/' . uniqid('v_') . '.png';
        $f2 = self::VID_DIR . '/' . uniqid('v_') . '.png';
        exec('ffmpeg -y -ss ' . $t1 . ' -i ' . escapeshellarg($outFile) . ' -frames:v 1 ' . escapeshellarg($f1) . ' 2>/dev/null');
        exec('ffmpeg -y -ss ' . $t2 . ' -i ' . escapeshellarg($outFile) . ' -frames:v 1 ' . escapeshellarg($f2) . ' 2>/dev/null');
        $ok = (file_exists($f1) && file_exists($f2)) ? (md5_file($f1) !== md5_file($f2)) : false;
        @unlink($f1); @unlink($f2);
        $this->plog($vslId, 'VERIFY: ' . ($ok ? 'DIFFERENT (OK!)' : 'SAME (BUG!)'));
        return true;
    }

    /**
     * Script in 4-6 Sektionen splitten fuer Infografik-Slides
     */
    private function splitScript(string $script, string $headline): array
    {
        $paragraphs = preg_split('/\n{2,}/', trim($script));
        $paragraphs = array_values(array_filter($paragraphs, fn($p) => mb_strlen(trim($p)) > 50));

        $labels = ['Hook', 'Das Problem', 'Die Wahrheit', 'Der Weg', 'Transformation', 'Dein Angebot', 'Jetzt starten'];

        if (count($paragraphs) < 4) {
            $sentences = preg_split('/(?<=[.!?])\s+/', $script);
            $sentences = array_values(array_filter($sentences, fn($s) => mb_strlen(trim($s)) > 20));
            $target = min(6, max(4, (int)(count($sentences) / 4)));
            $per = max(2, (int)ceil(count($sentences) / $target));
            $sections = [];
            for ($i = 0; $i < $target; $i++) {
                $chunk = array_slice($sentences, $i * $per, $per);
                if (!empty($chunk)) $sections[] = ['title' => $labels[$i] ?? ('Teil ' . ($i+1)), 'text' => implode(' ', $chunk)];
            }
            return $sections;
        }

        $target = min(6, max(4, (int)ceil(count($paragraphs) / 2)));
        $per = max(1, (int)ceil(count($paragraphs) / $target));
        $sections = [];
        for ($i = 0; $i < $target; $i++) {
            $chunk = array_slice($paragraphs, $i * $per, $per);
            if (!empty($chunk)) $sections[] = ['title' => $labels[$i] ?? ('Teil ' . ($i+1)), 'text' => implode("\n\n", $chunk)];
        }
        return $sections;
    }

    /**
     * Infografik-Slides + KI-Bilder gleichmaessig verteilen
     * Pattern: 2-3 Infografik-Slides, 1 KI-Bild, 2-3 Slides, 1 KI-Bild...
     */
    private function interleave(array $slides, array $aiImages): array
    {
        if (empty($aiImages)) return $slides;
        if (empty($slides)) return $aiImages;

        $result = [];
        $aiIdx = 0;
        $gap = max(2, (int)ceil(count($slides) / (count($aiImages) + 1)));

        foreach ($slides as $i => $slide) {
            $result[] = $slide;
            if (($i + 1) % $gap === 0 && $aiIdx < count($aiImages)) {
                $result[] = $aiImages[$aiIdx++];
            }
        }
        while ($aiIdx < count($aiImages)) $result[] = $aiImages[$aiIdx++];
        return $result;
    }

    private function downloadAndResize(string $url): ?string
    {
        if (empty($url)) return null;
        $data = @file_get_contents($url);
        if (!$data || strlen($data) < 1000) return null;
        $f = self::VID_DIR . '/' . uniqid('ai_') . '.jpg';
        file_put_contents($f, $data);
        $info = @getimagesize($f);
        if (!$info) { @unlink($f); return null; }
        $src = match ($info['mime']) { 'image/jpeg'=>@imagecreatefromjpeg($f), 'image/png'=>@imagecreatefrompng($f), 'image/webp'=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($f):false, default=>false };
        if ($src) {
            $sW = imagesx($src); $sH = imagesy($src);
            $dst = imagecreatetruecolor(1920, 1080);
            $sR = $sW/$sH; $dR = 1920/1080;
            if ($sR > $dR) { $cH=$sH; $cW=(int)($sH*$dR); $cX=(int)(($sW-$cW)/2); $cY=0; }
            else { $cW=$sW; $cH=(int)($sW/$dR); $cX=0; $cY=(int)(($sH-$cH)/2); }
            imagecopyresampled($dst, $src, 0, 0, $cX, $cY, 1920, 1080, $cW, $cH);
            imagejpeg($dst, $f, 90); imagedestroy($src); imagedestroy($dst);
        }
        return file_exists($f) ? $f : null;
    }

    private function getDuration(string $f): int
    {
        $o = shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($f) . ' 2>/dev/null');
        return (int)round((float)trim($o ?: '0'));
    }
}

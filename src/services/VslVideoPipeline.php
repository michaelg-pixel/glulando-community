<?php
/**
 * glulando.de — VSL Video Pipeline v2.7
 * v2.7: ★ Detailliertes Bunny-Upload Error-Logging
 * v2.6: Voice-ID Support via opts['voice_id']
 * v2.5: Untertitel eingebrannt (Reels-Style)
 */

namespace Glulando\Services;

class VslVideoPipeline
{
    private int $wid;
    private array $log = [];
    private const LOG = '/tmp/vsl-pipeline.log';
    private const DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    public function __construct(int $wid) { $this->wid = $wid; }
    public function getLog(): array { return $this->log; }

    private function plog(int $id, string $m): void
    {
        $l = date('H:i:s') . " [VSL #{$id}] {$m}";
        $this->log[] = $l;
        @file_put_contents(self::LOG, $l . "\n", FILE_APPEND | LOCK_EX);
    }

    public function execute(int $vslId, string $script, string $headline, string $topic, string $voiceProvider, int $duration, array $opts = []): array
    {
        $steps = []; $errors = []; $videoUrl = '';

        // 1) TTS
        $tts = null;
        if (!empty($opts['voice_id'])) {
            $tts = $this->createTtsWithVoice($voiceProvider, $opts['voice_id']);
            $this->plog($vslId, "TTS voice: {$voiceProvider}/{$opts['voice_id']}");
        }
        if (!$tts) {
            $tts = TtsService::create($this->wid, $voiceProvider) ?? TtsService::createBestAvailable($this->wid);
        }
        if (!$tts) { $this->plog($vslId, 'FAIL: Kein TTS'); return ['video_url'=>'','steps'=>$steps,'errors'=>['Kein TTS']]; }
        $ttsResult = $tts->synthesize($script);
        if (!$ttsResult['success']) { $this->plog($vslId, 'TTS FAIL'); return ['video_url'=>'','steps'=>$steps,'errors'=>['TTS fail']]; }
        $steps[] = 'tts_done';
        $audioPath = $ttsResult['file'];
        $audioDur = $this->getDuration($audioPath);
        $this->plog($vslId, 'TTS OK: ' . $audioDur . 's');

        // 2) Slides
        $cleanup = [];
        $design = $opts['design'] ?? '';
        $theme = $design ? VisualQualityEngine::getDesignTheme($design) : null;
        $nicheProfile = VisualQualityEngine::nicheProfile($topic);
        $slideTheme = $theme ?? ($nicheProfile['theme'] ?? null);
        $sections = $this->splitScript($script, $headline);
        $this->plog($vslId, 'Script sections: ' . count($sections));

        $infoSlides = [];
        foreach ($sections as $i => $sec) {
            $data = InfographicSlideService::extractFromScript($sec['text'], $sec['title'], 'de');
            $sl = InfographicSlideService::generateForLesson($data, $i + 1, count($sections), $i, $slideTheme);
            $infoSlides = array_merge($infoSlides, $sl);
            $cleanup = array_merge($cleanup, $sl);
        }
        $this->plog($vslId, 'Slides: ' . count($infoSlides));

        // 3) KI-Bilder
        $aiImages = [];
        $falKey = IntegrationKeyHelper::getKeySafe('fal', $this->wid);
        if ($falKey) {
            try {
                $fal = new FalAiService($falKey);
                $aiCount = min(3, max(2, (int)($audioDur / 90)));
                $imgStyle = $design ? VisualQualityEngine::getDesignImgStyle($design) : ($nicheProfile['style'] ?? 'professional');
                $prompts = VisualQualityEngine::aiImagePrompts($headline, '', $nicheProfile['category'] ?? 'general', $imgStyle, $aiCount, $design);
                foreach ($prompts as $prompt) {
                    $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>'landscape_16_9']);
                    if (($r['success'] ?? false) && isset($r['data']['images'][0]['url'])) {
                        $f = $this->dl($r['data']['images'][0]['url']);
                        if ($f) { $aiImages[] = $f; $cleanup[] = $f; }
                    }
                }
                $this->plog($vslId, 'KI-Bilder: ' . count($aiImages));
            } catch (\Throwable $e) { $this->plog($vslId, 'fal skip'); }
        }

        // 4) Mischen + Rendern
        $allImages = $this->interleave($infoSlides, $aiImages);
        if (count($allImages) < 2) {
            @unlink($audioPath); foreach ($cleanup as $f) @unlink($f);
            return ['video_url'=>'','steps'=>$steps,'errors'=>['Zu wenig Visuals']];
        }
        if (count($allImages) > 10) $allImages = array_slice($allImages, 0, 10);
        $steps[] = 'slides_created';

        // 5) SRT
        $srt = SrtGeneratorService::fromScript($script, $audioDur * 1000, 8);
        $srtPath = self::DIR . '/' . uniqid('srt_') . '.srt';
        file_put_contents($srtPath, $srt);
        $this->plog($vslId, 'SRT: ' . strlen($srt) . ' chars');

        // 6) Video rendern
        $outFile = self::DIR . '/' . uniqid('vsl_') . '.mp4';
        $ok = $this->render($vslId, $allImages, $audioPath, $srtPath, $outFile, $audioDur);

        if (!$ok) { $this->plog($vslId, 'Render FAIL'); $errors[] = 'Render'; }
        else {
            $vDur = $this->getDuration($outFile);
            $fSize = filesize($outFile);
            $this->plog($vslId, "Render OK: {$fSize}B {$vDur}s");
            $steps[] = 'rendered';

            // v2.7: Bunny Upload mit detailliertem Error-Logging
            $bunny = BunnyService::fromWebApp($this->wid);
            if (!$bunny) {
                $this->plog($vslId, 'BUNNY: nicht konfiguriert (fromWebApp=null)');
                $errors[] = 'Bunny nicht konfiguriert';
            } else {
                $this->plog($vslId, 'BUNNY: Upload starten (' . round($fSize/1024/1024, 1) . ' MB)...');
                $up = $bunny->uploadFile($outFile, 'VSL: ' . $topic);
                if ($up['success'] ?? false) {
                    $videoUrl = $up['embed_url'] ?? '';
                    $steps[] = 'uploaded';
                    $this->plog($vslId, 'BUNNY OK: ' . $videoUrl);
                    try {
                        $vid = $up['video_id'] ?? '';
                        if ($vid && $srt) { sleep(2); $bunny->addCaptions($vid, $srt, 'de', 'Deutsch'); }
                    } catch (\Throwable $e) {}
                } else {
                    $bunnyErr = $up['error'] ?? 'Unbekannt';
                    $this->plog($vslId, 'BUNNY FAIL: ' . $bunnyErr);
                    $errors[] = 'Upload: ' . $bunnyErr;
                }
            }
            @unlink($outFile);
        }

        @unlink($audioPath); @unlink($srtPath);
        foreach ($cleanup as $f) { if (file_exists($f)) @unlink($f); }
        return ['video_url' => $videoUrl, 'steps' => $steps, 'errors' => $errors];
    }

    private function createTtsWithVoice(string $provider, string $voiceId): ?TtsService
    {
        $slugMap = ['openai' => ['openai_tts', 'openai'], 'google' => ['google_tts'], 'elevenlabs' => ['elevenlabs']];
        $key = null;
        foreach ($slugMap[$provider] ?? [] as $slug) {
            $key = IntegrationKeyHelper::getKeySafe($slug, $this->wid);
            if ($key && strlen($key) >= 10) break;
            $key = null;
        }
        if (!$key) return null;
        $config = [];
        if ($provider === 'openai') $config['voice'] = $voiceId;
        elseif ($provider === 'google') { $config['voice'] = $voiceId; $config['language'] = str_starts_with($voiceId, 'de-') ? 'de-DE' : 'en-US'; }
        elseif ($provider === 'elevenlabs') $config['voice_id'] = $voiceId;
        return new TtsService($provider, $key, $config);
    }

    private function render(int $vslId, array $images, string $audio, string $srt, string $out, int $dur): bool
    {
        $n = count($images);
        if ($n < 2 || $dur < 3) return false;
        $dps = (int)ceil($dur / $n);
        $clips = []; $list = '';
        $listFile = self::DIR . '/' . uniqid('list_') . '.txt';

        foreach ($images as $idx => $img) {
            $clip = self::DIR . '/' . uniqid('clip_') . '.mp4';
            exec('ffmpeg -y -loop 1 -t ' . ($dps + 1) . ' -i ' . escapeshellarg($img)
                . ' -vf "scale=1280:720:force_original_aspect_ratio=decrease,pad=1280:720:(ow-iw)/2:(oh-ih)/2:black,fps=25"'
                . ' -c:v libx264 -preset fast -crf 23 -pix_fmt yuv420p -t ' . $dps
                . ' ' . escapeshellarg($clip) . ' 2>&1', $o, $c);
            if ($c === 0 && file_exists($clip) && filesize($clip) > 1000) {
                $clips[] = $clip;
                $list .= "file " . escapeshellarg($clip) . "\n";
            } else { foreach ($clips as $cf) @unlink($cf); return false; }
        }
        $this->plog($vslId, 'Clips: ' . count($clips) . ' a ' . $dps . 's');

        file_put_contents($listFile, $list);
        $concat = self::DIR . '/' . uniqid('concat_') . '.mp4';
        exec('ffmpeg -y -f concat -safe 0 -i ' . escapeshellarg($listFile) . ' -c copy ' . escapeshellarg($concat) . ' 2>&1', $o2, $c2);
        @unlink($listFile);
        if ($c2 !== 0 || !file_exists($concat)) { foreach ($clips as $cf) @unlink($cf); return false; }

        $srtEsc = str_replace([':', "'", '[', ']'], ['\\:', "\\'", '\\[', '\\]'], $srt);
        $subStyle = "FontName=DejaVu Sans Bold,FontSize=22,PrimaryColour=&H00FFFFFF,"
            . "OutlineColour=&H00000000,BackColour=&H80000000,BorderStyle=4,"
            . "Outline=2,Shadow=0,Alignment=2,MarginV=50,MarginL=80,MarginR=80";

        exec('ffmpeg -y -i ' . escapeshellarg($concat) . ' -i ' . escapeshellarg($audio)
            . " -vf \"subtitles=" . escapeshellarg($srt) . ":force_style='" . $subStyle . "'\""
            . ' -c:v libx264 -preset fast -crf 23 -pix_fmt yuv420p'
            . ' -c:a aac -b:a 128k -shortest -movflags +faststart'
            . ' ' . escapeshellarg($out) . ' 2>&1', $o3, $c3);

        if ($c3 !== 0 || !file_exists($out) || filesize($out) < 10000) {
            $this->plog($vslId, 'Sub-Burn fail, Fallback ohne Subs');
            exec('ffmpeg -y -i ' . escapeshellarg($concat) . ' -i ' . escapeshellarg($audio)
                . ' -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart'
                . ' ' . escapeshellarg($out) . ' 2>&1', $o4, $c4);
            if ($c4 !== 0 || !file_exists($out) || filesize($out) < 10000) {
                @unlink($concat); foreach ($clips as $cf) @unlink($cf);
                return false;
            }
        }

        @unlink($concat); foreach ($clips as $cf) @unlink($cf);

        $t1 = max(1, (int)($dps * 0.5)); $t2 = max(2, (int)($dps * 1.5));
        $f1 = self::DIR . '/' . uniqid('v_') . '.png'; $f2 = self::DIR . '/' . uniqid('v_') . '.png';
        exec('ffmpeg -y -ss ' . $t1 . ' -i ' . escapeshellarg($out) . ' -frames:v 1 ' . escapeshellarg($f1) . ' 2>/dev/null');
        exec('ffmpeg -y -ss ' . $t2 . ' -i ' . escapeshellarg($out) . ' -frames:v 1 ' . escapeshellarg($f2) . ' 2>/dev/null');
        $ok = (file_exists($f1) && file_exists($f2)) ? (md5_file($f1) !== md5_file($f2)) : false;
        @unlink($f1); @unlink($f2);
        $this->plog($vslId, 'VERIFY: ' . ($ok ? 'OK' : 'BUG'));
        return true;
    }

    private function splitScript(string $script, string $headline): array
    {
        $paragraphs = preg_split('/\n{2,}/', trim($script));
        $paragraphs = array_values(array_filter($paragraphs, fn($p) => mb_strlen(trim($p)) > 50));
        if (count($paragraphs) < 4) {
            $sents = array_values(array_filter(preg_split('/(?<=[.!?])\s+/', $script), fn($s) => mb_strlen(trim($s)) > 20));
            $target = min(6, max(4, (int)(count($sents) / 4)));
            $per = max(2, (int)ceil(count($sents) / $target));
            $sec = [];
            for ($i = 0; $i < $target; $i++) { $ch = array_slice($sents, $i * $per, $per); if ($ch) $sec[] = ['title'=>$this->exT($ch[0]),'text'=>implode(' ', $ch)]; }
            return $sec;
        }
        $target = min(6, max(4, (int)ceil(count($paragraphs) / 2)));
        $per = max(1, (int)ceil(count($paragraphs) / $target));
        $sec = [];
        for ($i = 0; $i < $target; $i++) {
            $ch = array_slice($paragraphs, $i * $per, $per);
            if ($ch) { $fs = preg_split('/(?<=[.!?])\s+/', $ch[0], 2); $sec[] = ['title'=>$this->exT($fs[0] ?? $headline),'text'=>implode("\n\n", $ch)]; }
        }
        return $sec;
    }

    private function exT(string $s): string
    {
        $s = rtrim(trim($s), '.!?:,;');
        if (mb_strlen($s) > 50) { $p = preg_split('/[,\-\x{2013}\x{2014}:]/u', $s, 2); $s = trim($p[0]); }
        return mb_strlen($s) > 50 ? mb_substr($s, 0, 47) . '...' : $s;
    }

    private function interleave(array $sl, array $ai): array
    {
        if (empty($ai)) return $sl; if (empty($sl)) return $ai;
        $r = []; $ii = 0; $gap = max(2, (int)ceil(count($sl) / (count($ai) + 1)));
        foreach ($sl as $i => $s) { $r[] = $s; if (($i+1) % $gap === 0 && $ii < count($ai)) $r[] = $ai[$ii++]; }
        while ($ii < count($ai)) $r[] = $ai[$ii++]; return $r;
    }

    private function dl(string $url): ?string
    {
        $data = @file_get_contents($url);
        if (!$data || strlen($data) < 1000) return null;
        $f = self::DIR . '/' . uniqid('ai_') . '.jpg';
        file_put_contents($f, $data);
        $info = @getimagesize($f);
        if (!$info) { @unlink($f); return null; }
        $src = match ($info['mime']) { 'image/jpeg'=>@imagecreatefromjpeg($f), 'image/png'=>@imagecreatefrompng($f), 'image/webp'=>function_exists('imagecreatefromwebp')?@imagecreatefromwebp($f):false, default=>false };
        if ($src) {
            $dst = imagecreatetruecolor(1280, 720); $sW = imagesx($src); $sH = imagesy($src); $sR = $sW/$sH; $dR = 1280/720;
            if ($sR > $dR) { $cH=$sH; $cW=(int)($sH*$dR); $cX=(int)(($sW-$cW)/2); $cY=0; }
            else { $cW=$sW; $cH=(int)($sW/$dR); $cX=0; $cY=(int)(($sH-$cH)/2); }
            imagecopyresampled($dst, $src, 0, 0, $cX, $cY, 1280, 720, $cW, $cH);
            imagejpeg($dst, $f, 85); imagedestroy($src); imagedestroy($dst);
        }
        return file_exists($f) ? $f : null;
    }

    private function getDuration(string $f): int
    {
        return (int)round((float)trim(shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg($f) . ' 2>/dev/null') ?: '0'));
    }
}

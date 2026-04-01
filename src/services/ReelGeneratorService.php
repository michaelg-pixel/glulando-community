<?php
/**
 * glulando.de — Reel Generator Service v3.0
 * v3.0: 2-Schritt-Flow — generatePreview() + generate() akzeptiert vorhandenes Skript
 * Pipeline: KI-Skript → fal.ai Slide-Bilder → TTS Voice-Over → FFmpeg → MP4 (9:16)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReelGeneratorService
{
    private Database $db;
    private int $webappId;
    private int $userId;

    private const REEL_DIR  = '/home/glulando/htdocs/glulando.de/storage/reels';
    private const FONT      = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG  = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const WIDTH     = 1080;
    private const HEIGHT    = 1920;

    public function __construct(int $webappId, int $userId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
        if (!is_dir(self::REEL_DIR)) @mkdir(self::REEL_DIR, 0755, true);
    }

    /** Schritt 1: Vorschau — Skript + 1 Preview-Bild (fuer Hook-Slide) */
    public function generatePreview(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        $format = $input['format'] ?? 'reel';
        $duration = (int)($input['duration'] ?? 30);
        $style = $input['style'] ?? 'educational';
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        $script = $this->generateScript($topic, $format, $duration, $style, $input['language'] ?? 'de');
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];

        // 1 Preview-Bild fuer den ersten Slide (Hook)
        $previewImage = null;
        $hasFal = false;
        $fal = $this->getFalService();
        if ($fal) {
            $hasFal = true;
            $hookText = $script['slides'][0]['text'] ?? $script['hook'] ?? $topic;
            $styleHint = $this->styleHint($style);
            $prompt = "Vertical background image (9:16) for social media reel about: \"{$topic}\". "
                . "This slide says: \"{$hookText}\". Style: {$styleHint}. "
                . "NO text/letters in image. Dark/moody for white text overlay. Professional quality.";
            $result = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'portrait_16_9', 'count' => 1]);
            if ($result['success'] && !empty($result['data']['images'][0]['url'])) {
                $previewImage = $result['data']['images'][0]['url']; // URL direkt zurueckgeben (kein Download noetig)
            }
        }

        return ['success' => true, 'script' => $script, 'preview_image' => $previewImage, 'has_fal' => $hasFal];
    }

    /** Schritt 2: Video rendern — akzeptiert vorhandenes Skript aus Preview */
    public function generate(array $input): array
    {
        $topic    = trim($input['topic'] ?? '');
        $format   = $input['format'] ?? 'reel';
        $duration = (int)($input['duration'] ?? 30);
        $style    = $input['style'] ?? 'educational';
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        // Vorhandenes Skript aus Preview nutzen (mit Edits vom Admin)
        $script = !empty($input['script']['slides']) ? $input['script'] : null;
        if (!$script) {
            $script = $this->generateScript($topic, $format, $duration, $style, $input['language'] ?? 'de');
            if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];
        }

        // fal.ai Slide-Bilder
        $slideImages = $this->generateSlideImages($topic, $script['slides'] ?? [], $style);

        // TTS Voice-Over
        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider. Bitte API-Key einrichten.'];

        $audioFile = self::REEL_DIR . '/' . uniqid('reel_audio_') . '.mp3';
        $audioResult = $tts->synthesize($this->buildVoiceText($script), $audioFile);
        if (!$audioResult['success']) { $this->cleanupFiles($slideImages); return ['success' => false, 'error' => 'TTS: ' . ($audioResult['error'] ?? '')]; }

        $videoFile = $this->assembleVideo($script, $audioFile, $audioResult['duration_seconds'] ?: $duration, $input, $slideImages);
        @unlink($audioFile); $this->cleanupFiles($slideImages);
        if (!$videoFile) return ['success' => false, 'error' => 'Video-Rendering fehlgeschlagen.'];

        return [
            'success' => true, 'video_url' => '/storage/reels/' . basename($videoFile),
            'video_file' => $videoFile, 'script' => $script, 'format' => $format,
            'duration' => $this->getVideoDuration($videoFile), 'tts_provider' => $tts->getProviderName(),
            'has_ai_images' => !empty(array_filter($slideImages)),
        ];
    }

    // ═══════════════════════════════════════════════════════════

    private function generateSlideImages(string $topic, array $slides, string $style): array
    {
        $fal = $this->getFalService();
        if (!$fal) return array_fill(0, count($slides), null);
        $hint = $this->styleHint($style);
        $images = [];
        foreach ($slides as $i => $slide) {
            $prompt = "Vertical background (9:16) for reel about: \"{$topic}\". Slide: \"{$slide['text']}\". Style: {$hint}. NO text in image. Dark/moody, professional.";
            $r = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'portrait_16_9', 'count' => 1]);
            $images[] = ($r['success'] && !empty($r['data']['images'][0]['url'])) ? $this->downloadImage($r['data']['images'][0]['url'], $i) : null;
        }
        return $images;
    }

    private function downloadImage(string $url, int $idx): ?string
    {
        $path = self::REEL_DIR . '/' . uniqid("slide_img_{$idx}_") . '.png';
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => true]);
        $data = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || !$data || strlen($data) < 1000) return null;
        file_put_contents($path, $data);
        exec("ffmpeg -y -i " . escapeshellarg($path) . " -vf 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920' " . escapeshellarg($path . '.s.png') . " 2>&1");
        if (file_exists($path . '.s.png')) rename($path . '.s.png', $path);
        return $path;
    }

    private function generateScript(string $topic, string $format, int $duration, string $style, string $lang): ?array
    {
        $n = match(true) { $duration <= 15 => 3, $duration <= 30 => 5, default => 7 };
        $fl = match($format) { 'story' => 'Instagram Story', 'short' => 'YouTube Short', default => 'Instagram Reel / TikTok' };
        $sys = "Du bist ein Social-Media-Experte. Erstelle virale {$fl}-Skripte. " . ($lang === 'de' ? 'Auf Deutsch.' : 'In English.') . " NUR valides JSON.";
        $p = "Erstelle ein {$fl}-Skript: \"{$topic}\"\nDauer: ~{$duration}s, Stil: {$style}, genau {$n} Slides. Erster=Hook, letzter=CTA. Max 12 Woerter/Slide.\n\nJSON: {\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}";
        $r = $this->callAI(AiKeyResolver::resolve($this->webappId), $sys, $p);
        if (!$r) return null;
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($r)));
        $j = json_decode($c, true); if (!$j && preg_match('/\{[\s\S]*\}/m', $c, $m)) $j = json_decode($m[0], true);
        return (isset($j['slides']) && is_array($j['slides'])) ? $j : null;
    }

    private function buildVoiceText(array $s): string
    {
        $p = []; foreach ($s['slides'] ?? [] as $sl) { $p[] = $sl['speaker_text'] ?? $sl['text'] ?? ''; }
        return implode('. ', array_filter($p));
    }

    private function assembleVideo(array $script, string $audio, int $audioDur, array $input, array $imgs): ?string
    {
        $slides = $script['slides'] ?? []; if (empty($slides)) return null;
        $sDur = max(2, (int)floor($audioDur / count($slides)));
        $bg = $input['bg_color'] ?? '#0F172A'; $acc = $input['accent_color'] ?? '#667EEA';
        $out = self::REEL_DIR . '/' . uniqid('reel_') . '.mp4';
        $segs = [];
        foreach ($slides as $i => $sl) {
            $f = $this->renderSlide($sl['text'] ?? '', $sDur, $bg, $acc, $i === 0, $i === count($slides)-1, $i, $imgs[$i] ?? null);
            if ($f) $segs[] = $f;
        }
        if (empty($segs)) return null;
        $cf = self::REEL_DIR . '/' . uniqid('c_') . '.txt';
        file_put_contents($cf, implode("\n", array_map(fn($f) => "file '" . addslashes($f) . "'", $segs)));
        $sv = self::REEL_DIR . '/' . uniqid('s_') . '.mp4';
        exec("ffmpeg -y -f concat -safe 0 -i " . escapeshellarg($cf) . " -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($sv) . " 2>&1");
        if (file_exists($sv) && file_exists($audio))
            exec("ffmpeg -y -i " . escapeshellarg($sv) . " -i " . escapeshellarg($audio) . " -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart " . escapeshellarg($out) . " 2>&1");
        @unlink($cf); @unlink($sv); foreach ($segs as $f) @unlink($f);
        return file_exists($out) ? $out : null;
    }

    private function renderSlide(string $text, int $dur, string $bg, string $acc, bool $hook, bool $cta, int $idx, ?string $img): ?string
    {
        $o = self::REEL_DIR . '/' . uniqid("seg_{$idx}_") . '.mp4';
        $t = $this->esc($text); $fs = $hook ? 56 : ($cta ? 48 : 44);
        $w = self::WIDTH; $h = self::HEIGHT; $wr = wordwrap($t, 22, '\n', true);
        if ($img && file_exists($img)) {
            $in = "-loop 1 -i " . escapeshellarg($img);
            $fl = "scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},format=yuv420p,drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.45:t=fill";
        } else {
            $in = "-f lavfi -i \"color=c={$bg}:s={$w}x{$h}:d={$dur},format=yuv420p\"";
            $fl = "null";
        }
        $fl .= ",drawbox=x=0:y=0:w={$w}:h=6:color={$acc}:t=fill";
        $fl .= ",drawtext=fontfile=" . self::FONT_REG . ":text='" . $this->esc(($idx+1).'') . "':fontcolor=white@0.3:fontsize=24:x=(w-text_w)/2:y=h-60";
        $fl .= ",drawtext=fontfile=" . self::FONT . ":text='{$wr}':fontcolor=black@0.5:fontsize={$fs}:x=(w-text_w)/2+3:y=(h-text_h)/2+3:line_spacing=16";
        $fl .= ",drawtext=fontfile=" . self::FONT . ":text='{$wr}':fontcolor=white:fontsize={$fs}:x=(w-text_w)/2:y=(h-text_h)/2:line_spacing=16";
        exec("ffmpeg -y {$in} -vf \"{$fl}\" -t {$dur} -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($o) . " 2>&1", $out, $ec);
        return ($ec === 0 && file_exists($o)) ? $o : null;
    }

    private function styleHint(string $s): string {
        return match($s) { 'motivational' => 'inspiring, warm colors, cinematic', 'sales' => 'professional, premium, corporate', 'storytelling' => 'atmospheric, moody, dramatic', default => 'clean, modern, professional' };
    }
    private function getFalService(): ?FalAiService { $k = AiKeyResolver::resolve($this->webappId); return (!empty($k->fal_api_key) && strlen($k->fal_api_key) > 10) ? new FalAiService($k->fal_api_key) : null; }
    private function callAI(object $k, string $sys, string $p): ?string {
        if (!empty($k->gemini_api_key)) { $r = $this->http("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$k->gemini_api_key}", ['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$p]]]],'generationConfig'=>['temperature'=>0.8,'maxOutputTokens'=>2048,'responseMimeType'=>'application/json']]); if ($t=($r['candidates'][0]['content']['parts'][0]['text']??null)) return $t; }
        if (!empty($k->openai_api_key)) { $r = $this->http('https://api.openai.com/v1/chat/completions',['model'=>'gpt-4o-mini','max_tokens'=>2048,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$p]],'response_format'=>['type'=>'json_object']],['Authorization: Bearer '.$k->openai_api_key]); return $r['choices'][0]['message']['content']??null; }
        return null;
    }
    private function http(string $u, array $p, array $h=[]): array { $c=curl_init($u); curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($p),CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$h),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60]); $b=curl_exec($c); curl_close($c); return json_decode($b?:'{}',true)?:[]; }
    private function esc(string $t): string { return str_replace(["'",":","\\","%",'"'],["'\\\\''","\\\\:","\\\\\\\\","%%",'\\"'],$t); }
    private function getVideoDuration(string $f): int { $o=shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 ".escapeshellarg($f)." 2>/dev/null"); return (int)round((float)trim($o?:'0')); }
    private function cleanupFiles(array $f): void { foreach($f as $x) if($x&&file_exists($x)) @unlink($x); }
    public static function cleanup(): int { $c=0;$t=time()-86400; foreach(glob(self::REEL_DIR.'/{reel_,seg_,reel_audio_,c_,s_,slide_img_}*',GLOB_BRACE) as $f) if(filemtime($f)<$t){@unlink($f);$c++;} return $c; }
}

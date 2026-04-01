<?php
/**
 * glulando.de — Reel Generator Service v4.0
 * v4.0: ReelStyleEngine — jedes Reel sieht anders aus (natuerlich wie echte Reels)
 * Pipeline: KI-Skript → fal.ai Slide-Bilder → TTS → FFmpeg mit Style-Engine → MP4
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReelGeneratorService
{
    private Database $db;
    private int $webappId;
    private int $userId;

    private const REEL_DIR = '/home/glulando/htdocs/glulando.de/storage/reels';
    private const FONT     = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const W = 1080;
    private const H = 1920;

    public function __construct(int $webappId, int $userId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
        if (!is_dir(self::REEL_DIR)) @mkdir(self::REEL_DIR, 0755, true);
    }

    /** Schritt 1: Vorschau — Skript + 1 Preview-Bild */
    public function generatePreview(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        $script = $this->generateScript($topic, $input['format'] ?? 'reel', (int)($input['duration'] ?? 30), $input['style'] ?? 'educational', $input['language'] ?? 'de');
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];

        $previewImage = null; $hasFal = false;
        $fal = $this->getFalService();
        if ($fal) {
            $hasFal = true;
            $hookText = $script['slides'][0]['text'] ?? $topic;
            $prompt = "Vertical background (9:16) for social media reel about: \"{$topic}\". Slide: \"{$hookText}\". Style: {$this->styleHint($input['style'] ?? 'educational')}. NO text/letters. Dark/moody, professional.";
            $r = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'portrait_16_9', 'count' => 1]);
            if ($r['success'] && !empty($r['data']['images'][0]['url'])) $previewImage = $r['data']['images'][0]['url'];
        }

        // Style-Info fuer Vorschau mitsenden
        $styleEngine = new ReelStyleEngine();
        return ['success' => true, 'script' => $script, 'preview_image' => $previewImage, 'has_fal' => $hasFal, 'style_info' => $styleEngine->describe()];
    }

    /** Schritt 2: Video rendern */
    public function generate(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        $script = !empty($input['script']['slides']) ? $input['script'] : $this->generateScript($topic, $input['format'] ?? 'reel', (int)($input['duration'] ?? 30), $input['style'] ?? 'educational', $input['language'] ?? 'de');
        if (!$script) return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen.'];

        $slideImages = $this->generateSlideImages($topic, $script['slides'] ?? [], $input['style'] ?? 'educational');

        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return ['success' => false, 'error' => 'Kein TTS-Provider.'];

        $audioFile = self::REEL_DIR . '/' . uniqid('ra_') . '.mp3';
        $ar = $tts->synthesize($this->buildVoiceText($script), $audioFile);
        if (!$ar['success']) { $this->cleanupFiles($slideImages); return ['success' => false, 'error' => 'TTS: ' . ($ar['error'] ?? '')]; }

        $videoFile = $this->assembleVideo($script, $audioFile, $ar['duration_seconds'] ?: (int)($input['duration'] ?? 30), $input, $slideImages);
        @unlink($audioFile); $this->cleanupFiles($slideImages);
        if (!$videoFile) return ['success' => false, 'error' => 'Rendering fehlgeschlagen.'];

        return ['success' => true, 'video_url' => '/storage/reels/' . basename($videoFile), 'video_file' => $videoFile, 'script' => $script,
            'format' => $input['format'] ?? 'reel', 'duration' => $this->dur($videoFile), 'tts_provider' => $tts->getProviderName(), 'has_ai_images' => !empty(array_filter($slideImages))];
    }

    // ═══════════════════════════════════════════════════════════

    private function assembleVideo(array $script, string $audio, int $audioDur, array $input, array $imgs): ?string
    {
        $slides = $script['slides'] ?? []; if (empty($slides)) return null;
        $sDur = max(2, (int)floor($audioDur / count($slides)));
        $out = self::REEL_DIR . '/' . uniqid('reel_') . '.mp4';

        // ★ Style-Engine: ein zufaelliger Style pro Reel
        $style = new ReelStyleEngine();
        $bgColors = ['#0F172A', '#1a1a2e', '#0d1117', '#1B1B3A', '#1C1917', '#0C0A09', '#172554', '#1E1B4B'];
        $bg = $bgColors[array_rand($bgColors)];

        $segs = [];
        $total = count($slides);
        foreach ($slides as $i => $sl) {
            $hasImg = !empty($imgs[$i]) && file_exists($imgs[$i]);
            $f = $this->renderSlideStyled($sl['text'] ?? '', $sDur, $bg, $style, $i, $total, $i === 0, $i === $total - 1, $hasImg ? $imgs[$i] : null);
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

    /** ★ Slide mit Style-Engine rendern */
    private function renderSlideStyled(string $text, int $dur, string $bg, ReelStyleEngine $style, int $idx, int $total, bool $hook, bool $cta, ?string $img): ?string
    {
        $o = self::REEL_DIR . '/' . uniqid("seg_{$idx}_") . '.mp4';
        $w = self::W; $h = self::H;
        $hasImg = ($img && file_exists($img));

        if ($hasImg) {
            $in = "-loop 1 -i " . escapeshellarg($img);
        } else {
            $in = "-f lavfi -i \"color=c={$bg}:s={$w}x{$h}:d={$dur},format=yuv420p\"";
        }

        $filters = $style->buildSlideFilters($w, $h, $dur, $text, $idx, $total, $hook, $cta, $hasImg, self::FONT, self::FONT_REG);

        $cmd = "ffmpeg -y {$in} -vf \"{$filters}\" -t {$dur} -c:v libx264 -preset fast -pix_fmt yuv420p " . escapeshellarg($o) . " 2>&1";
        exec($cmd, $output, $ec);
        return ($ec === 0 && file_exists($o)) ? $o : null;
    }

    private function generateSlideImages(string $topic, array $slides, string $style): array
    {
        $fal = $this->getFalService();
        if (!$fal) return array_fill(0, count($slides), null);
        $hint = $this->styleHint($style); $imgs = [];
        foreach ($slides as $i => $sl) {
            // Variierte Prompts fuer natuerlichere Bilder
            $moods = ['cinematic', 'editorial', 'documentary', 'artistic', 'lifestyle', 'abstract'];
            $mood = $moods[array_rand($moods)];
            $prompt = "Vertical portrait photo (9:16) for social media reel. Topic: \"{$topic}\". Context: \"{$sl['text']}\". Mood: {$mood}, {$hint}. Absolutely NO text, NO letters, NO words. Slightly dark for text overlay.";
            $r = $fal->generateImage($prompt, ['model' => 'fal-ai/flux/schnell', 'size' => 'portrait_16_9', 'count' => 1]);
            $imgs[] = ($r['success'] && !empty($r['data']['images'][0]['url'])) ? $this->dlImg($r['data']['images'][0]['url'], $i) : null;
        }
        return $imgs;
    }

    private function dlImg(string $url, int $i): ?string
    {
        $p = self::REEL_DIR . '/' . uniqid("si_{$i}_") . '.png';
        $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_FOLLOWLOCATION => true]);
        $d = curl_exec($ch); $c = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($c !== 200 || !$d || strlen($d) < 1000) return null;
        file_put_contents($p, $d);
        exec("ffmpeg -y -i " . escapeshellarg($p) . " -vf 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920' " . escapeshellarg($p . '.s.png') . " 2>&1");
        if (file_exists($p . '.s.png')) rename($p . '.s.png', $p);
        return $p;
    }

    private function generateScript(string $topic, string $fmt, int $dur, string $style, string $lang): ?array
    {
        $n = match(true) { $dur <= 15 => 3, $dur <= 30 => 5, default => 7 };
        $fl = match($fmt) { 'story' => 'Instagram Story', 'short' => 'YouTube Short', default => 'Instagram Reel / TikTok' };
        $sys = "Du bist ein Social-Media-Experte. Erstelle virale {$fl}-Skripte. " . ($lang === 'de' ? 'Auf Deutsch.' : 'In English.') . " NUR valides JSON.";
        $p = "Erstelle ein {$fl}-Skript: \"{$topic}\"\nDauer: ~{$dur}s, Stil: {$style}, genau {$n} Slides. Erster=Hook, letzter=CTA. Max 12 Woerter/Slide.\n\nJSON: {\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}";
        $r = $this->ai(AiKeyResolver::resolve($this->webappId), $sys, $p); if (!$r) return null;
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($r)));
        $j = json_decode($c, true); if (!$j && preg_match('/\{[\s\S]*\}/m', $c, $m)) $j = json_decode($m[0], true);
        return (isset($j['slides']) && is_array($j['slides'])) ? $j : null;
    }

    private function buildVoiceText(array $s): string { $p=[]; foreach($s['slides']??[] as $sl) $p[]=$sl['speaker_text']??$sl['text']??''; return implode('. ',array_filter($p)); }
    private function styleHint(string $s): string { return match($s) { 'motivational'=>'inspiring, warm colors, cinematic', 'sales'=>'professional, premium', 'storytelling'=>'atmospheric, moody, dramatic', default=>'clean, modern, professional' }; }
    private function getFalService(): ?FalAiService { $k=AiKeyResolver::resolve($this->webappId); return (!empty($k->fal_api_key)&&strlen($k->fal_api_key)>10)?new FalAiService($k->fal_api_key):null; }
    private function ai(object $k, string $s, string $p): ?string {
        if(!empty($k->gemini_api_key)){$r=$this->http("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$k->gemini_api_key}",['system_instruction'=>['parts'=>[['text'=>$s]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$p]]]],'generationConfig'=>['temperature'=>0.8,'maxOutputTokens'=>2048,'responseMimeType'=>'application/json']]);if($t=($r['candidates'][0]['content']['parts'][0]['text']??null))return $t;}
        if(!empty($k->openai_api_key)){$r=$this->http('https://api.openai.com/v1/chat/completions',['model'=>'gpt-4o-mini','max_tokens'=>2048,'messages'=>[['role'=>'system','content'=>$s],['role'=>'user','content'=>$p]],'response_format'=>['type'=>'json_object']],['Authorization: Bearer '.$k->openai_api_key]);return $r['choices'][0]['message']['content']??null;}
        return null;
    }
    private function http(string $u,array $p,array $h=[]): array { $c=curl_init($u);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($p),CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$h),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60]);$b=curl_exec($c);curl_close($c);return json_decode($b?:'{}',true)?:[]; }
    private function dur(string $f): int { $o=shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 ".escapeshellarg($f)." 2>/dev/null"); return (int)round((float)trim($o?:'0')); }
    private function cleanupFiles(array $f): void { foreach($f as $x) if($x&&file_exists($x)) @unlink($x); }
    public static function cleanup(): int { $c=0;$t=time()-86400; foreach(glob(self::REEL_DIR.'/{reel_,seg_,ra_,c_,s_,si_}*',GLOB_BRACE) as $f) if(filemtime($f)<$t){@unlink($f);$c++;} return $c; }
}

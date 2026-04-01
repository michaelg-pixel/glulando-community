<?php
/**
 * glulando.de — Story Generator Service v1.1
 * v1.1: Branding-Sync via ReelStyleEngine($webappId)
 * Generiert Instagram-Story-Slides als PNGs + Story→Reel Konvertierung
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class StoryGeneratorService
{
    private int $webappId;
    private int $userId;
    private const DIR  = '/home/glulando/htdocs/glulando.de/storage/reels';
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FREG = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const W = 1080;
    private const H = 1920;

    public function __construct(int $webappId, int $userId)
    {
        $this->webappId = $webappId; $this->userId = $userId;
        if (!is_dir(self::DIR)) @mkdir(self::DIR, 0755, true);
    }

    /** Story-Slides als einzelne PNGs generieren */
    public function generateSlides(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        $style = $input['style'] ?? 'educational';
        $count = max(3, min(10, (int)($input['slide_count'] ?? 5)));
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        $script = !empty($input['script']['slides']) ? $input['script'] : $this->genScript($topic, $count, $style, $input['language'] ?? 'de');
        if (!$script) return ['success' => false, 'error' => 'Skript fehlgeschlagen.'];

        $styleEngine = new ReelStyleEngine($this->webappId); // ★ mit Branding
        $fal = $this->getFal(); $hint = $this->styleHint($style);
        $bgs = ['#0F172A','#1a1a2e','#0d1117','#1B1B3A','#172554','#1E1B4B','#0C0A09','#1C1917'];
        $bg = $bgs[array_rand($bgs)];
        $slides = $script['slides'] ?? []; $total = count($slides); $results = [];

        foreach ($slides as $i => $sl) {
            $text = $sl['text'] ?? '';
            $bgImg = null;
            if ($fal) {
                $moods = ['cinematic','editorial','lifestyle','artistic','documentary','dreamy'];
                $prompt = "Vertical portrait (9:16) for Instagram Story. Topic: \"{$topic}\". Slide: \"{$text}\". Mood: ".$moods[array_rand($moods)].", {$hint}. NO text. Dark for white text overlay.";
                $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>'portrait_16_9','count'=>1]);
                if ($r['success']&&!empty($r['data']['images'][0]['url'])) $bgImg = $this->dlImg($r['data']['images'][0]['url'], $i);
            }
            $png = $this->renderPng($text, $bg, $styleEngine, $i, $total, $i===0, $i===$total-1, $bgImg);
            if ($bgImg) @unlink($bgImg);
            if ($png) $results[] = ['index'=>$i,'text'=>$text,'url'=>'/storage/reels/'.basename($png),'file'=>$png];
        }

        return ['success'=>true,'slides'=>$results,'script'=>$script,'slide_count'=>count($results),'has_ai_images'=>($fal!==null),'style_info'=>$styleEngine->describe()];
    }

    /** Story-Slides zu Reel-Video */
    public function slidesToReel(array $input): array
    {
        $urls = $input['slide_urls'] ?? []; $script = $input['script'] ?? [];
        $dur = (int)($input['duration'] ?? 30);
        if (empty($urls)) return ['success'=>false,'error'=>'Keine Slides.'];

        $tts = TtsService::createBestAvailable($this->webappId);
        if (!$tts) return ['success'=>false,'error'=>'Kein TTS-Provider.'];

        $vp = []; foreach ($script['slides']??[] as $sl) $vp[] = $sl['speaker_text']??$sl['text']??'';
        $vt = implode('. ', array_filter($vp)) ?: ($input['topic']??'Content');

        $af = self::DIR.'/'.uniqid('sta_').'.mp3';
        $ar = $tts->synthesize($vt, $af);
        if (!$ar['success']) return ['success'=>false,'error'=>'TTS: '.($ar['error']??'')];

        $aDur = $ar['duration_seconds']?:$dur;
        $sDur = max(2,(int)floor($aDur/count($urls)));
        $out = self::DIR.'/'.uniqid('sreel_').'.mp4';
        $base = '/home/glulando/htdocs/glulando.de';

        $segs = [];
        foreach ($urls as $url) {
            $img = $base.$url; if (!file_exists($img)) continue;
            $seg = self::DIR.'/'.uniqid('ss_').'.mp4';
            exec("ffmpeg -y -loop 1 -i ".escapeshellarg($img)." -t {$sDur} -vf 'scale=1080:1920,format=yuv420p' -c:v libx264 -preset fast -pix_fmt yuv420p ".escapeshellarg($seg)." 2>&1");
            if (file_exists($seg)) $segs[] = $seg;
        }
        if (empty($segs)) { @unlink($af); return ['success'=>false,'error'=>'Keine Segmente.']; }

        $cf = self::DIR.'/'.uniqid('sc_').'.txt';
        file_put_contents($cf, implode("\n", array_map(fn($f)=>"file '".addslashes($f)."'",$segs)));
        $sv = self::DIR.'/'.uniqid('sv_').'.mp4';
        exec("ffmpeg -y -f concat -safe 0 -i ".escapeshellarg($cf)." -c:v libx264 -preset fast -pix_fmt yuv420p ".escapeshellarg($sv)." 2>&1");
        if (file_exists($sv)&&file_exists($af))
            exec("ffmpeg -y -i ".escapeshellarg($sv)." -i ".escapeshellarg($af)." -c:v copy -c:a aac -b:a 128k -shortest -movflags +faststart ".escapeshellarg($out)." 2>&1");

        @unlink($cf);@unlink($sv);@unlink($af);foreach($segs as $f)@unlink($f);
        if (!file_exists($out)) return ['success'=>false,'error'=>'Rendering fehlgeschlagen.'];
        $d = (int)round((float)trim(shell_exec("ffprobe -v error -show_entries format=duration -of csv=p=0 ".escapeshellarg($out)." 2>/dev/null")?:'0'));
        return ['success'=>true,'video_url'=>'/storage/reels/'.basename($out),'video_file'=>$out,'duration'=>$d,'tts_provider'=>$tts->getProviderName()];
    }

    // ═══════════════════════════════════════════════════

    private function renderPng(string $text, string $bg, ReelStyleEngine $style, int $idx, int $total, bool $hook, bool $cta, ?string $bgImg): ?string
    {
        $o = self::DIR.'/'.uniqid("story_{$idx}_").'.png';
        $w=self::W;$h=self::H;$hasImg=($bgImg&&file_exists($bgImg));
        $in = $hasImg ? "-i ".escapeshellarg($bgImg) : "-f lavfi -i \"color=c={$bg}:s={$w}x{$h}:d=1,format=yuv420p\"";
        $fl = $style->buildSlideFilters($w,$h,1,$text,$idx,$total,$hook,$cta,$hasImg,self::FONT,self::FREG);
        exec("ffmpeg -y {$in} -vf \"{$fl}\" -frames:v 1 ".escapeshellarg($o)." 2>&1",$out,$ec);
        return($ec===0&&file_exists($o))?$o:null;
    }

    private function genScript(string $topic, int $count, string $style, string $lang): ?array
    {
        $sys="Du bist ein Instagram-Story-Experte. ".($lang==='de'?'Auf Deutsch.':'In English.')." NUR valides JSON.";
        $p="Erstelle eine Story-Sequenz: \"{$topic}\"\nGenau {$count} Slides. Erster=Hook, letzter=CTA. Max 10 Woerter/Slide.\n\nJSON: {\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"],\"cta\":\"...\"}";
        $k=AiKeyResolver::resolve($this->webappId);$r=null;
        if(!empty($k->gemini_api_key)){$d=$this->http("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$k->gemini_api_key}",['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$p]]]],'generationConfig'=>['temperature'=>0.8,'maxOutputTokens'=>2048,'responseMimeType'=>'application/json']]);$r=$d['candidates'][0]['content']['parts'][0]['text']??null;}
        if(!$r&&!empty($k->openai_api_key)){$d=$this->http('https://api.openai.com/v1/chat/completions',['model'=>'gpt-4o-mini','max_tokens'=>2048,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$p]],'response_format'=>['type'=>'json_object']],['Authorization: Bearer '.$k->openai_api_key]);$r=$d['choices'][0]['message']['content']??null;}
        if(!$r)return null;
        $c=preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($r)));
        $j=json_decode($c,true);if(!$j&&preg_match('/\{[\s\S]*\}/m',$c,$m))$j=json_decode($m[0],true);
        return(isset($j['slides'])&&is_array($j['slides']))?$j:null;
    }

    private function dlImg(string $url,int $i): ?string { $p=self::DIR.'/'.uniqid("sti_{$i}_").'.png';$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>true]);$d=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($c!==200||!$d||strlen($d)<1000)return null;file_put_contents($p,$d);exec("ffmpeg -y -i ".escapeshellarg($p)." -vf 'scale=1080:1920:force_original_aspect_ratio=increase,crop=1080:1920' ".escapeshellarg($p.'.s.png')." 2>&1");if(file_exists($p.'.s.png'))rename($p.'.s.png',$p);return $p; }
    private function styleHint(string $s): string { return match($s){'motivational'=>'inspiring, warm','sales'=>'professional, premium','storytelling'=>'atmospheric, moody',default=>'clean, modern'}; }
    private function getFal(): ?FalAiService { $k=AiKeyResolver::resolve($this->webappId);return(!empty($k->fal_api_key)&&strlen($k->fal_api_key)>10)?new FalAiService($k->fal_api_key):null; }
    private function http(string $u,array $p,array $h=[]): array { $c=curl_init($u);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($p),CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$h),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60]);$b=curl_exec($c);curl_close($c);return json_decode($b?:'{}',true)?:[]; }
}

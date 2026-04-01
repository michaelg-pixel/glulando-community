<?php
/**
 * glulando.de — Content Toolkit Service v1.0
 * Carousel, QuoteCards, Thumbnails, Batch-Woche, Repurposing, Trending Hooks
 * Nutzt ReelStyleEngine fuer konsistentes Branding
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentToolkitService
{
    private int $wid;
    private int $uid;
    private const DIR  = '/home/glulando/htdocs/glulando.de/storage/reels';
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FREG = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

    public function __construct(int $webappId, int $userId)
    {
        $this->wid = $webappId; $this->uid = $userId;
        if (!is_dir(self::DIR)) @mkdir(self::DIR, 0755, true);
    }

    /** Instagram Carousel (1080x1080, 3-10 Slides) */
    public function generateCarousel(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        $count = max(3, min(10, (int)($input['slide_count'] ?? 5)));
        $style = $input['style'] ?? 'educational';
        if (empty($topic)) return ['success' => false, 'error' => 'Thema fehlt.'];

        $script = $this->aiScript($topic, "Instagram Carousel", $count, "Erstelle ein Instagram Carousel mit {$count} Slides. Erster Slide = starke Headline (Cover). Letzter Slide = CTA mit 'Speichern & Teilen'. Max 15 Woerter/Slide. Slide 1 soll neugierig machen.");
        if (!$script) return ['success' => false, 'error' => 'Skript fehlgeschlagen.'];

        $styleEngine = new ReelStyleEngine($this->wid);
        $fal = $this->getFal();
        $slides = $script['slides'] ?? [];
        $results = [];

        foreach ($slides as $i => $sl) {
            $bgImg = null;
            if ($fal) {
                $moods = ['clean minimalist','editorial flat-lay','modern gradient','lifestyle aesthetic','abstract geometric'];
                $prompt = "Square image (1:1) for Instagram carousel. Topic: \"{$topic}\". Slide: \"{$sl['text']}\". Style: ".$moods[array_rand($moods)].", {$this->styleHint($style)}. NO text. Professional.";
                $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>'square','count'=>1]);
                if ($r['success'] && !empty($r['data']['images'][0]['url'])) $bgImg = $this->dlImg($r['data']['images'][0]['url'], $i, 1080, 1080);
            }
            $png = $this->renderSquareSlide($sl['text']??'', $bgImg, $styleEngine, $i, count($slides), $i===0, $i===count($slides)-1);
            if ($bgImg) @unlink($bgImg);
            if ($png) $results[] = ['index'=>$i, 'text'=>$sl['text'], 'url'=>'/storage/reels/'.basename($png)];
        }

        return ['success'=>true,'slides'=>$results,'script'=>$script,'has_ai_images'=>($fal!==null)];
    }

    /** Quote Card (1080x1080 oder 1080x1920) */
    public function generateQuoteCard(array $input): array
    {
        $quote = trim($input['quote'] ?? '');
        $author = trim($input['author'] ?? '');
        $format = $input['format'] ?? 'square'; // square|portrait
        $style = $input['style'] ?? 'motivational';
        if (empty($quote)) return ['success'=>false,'error'=>'Zitat fehlt.'];

        $w = 1080; $h = $format === 'portrait' ? 1920 : 1080;
        $fal = $this->getFal(); $bgImg = null;
        if ($fal) {
            $prompt = ($format==='portrait'?'Vertical (9:16)':'Square (1:1)')." background for quote card. Theme: {$this->styleHint($style)}. NO text. Moody, atmospheric, slightly dark. Professional.";
            $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>$format==='portrait'?'portrait_16_9':'square','count'=>1]);
            if ($r['success']&&!empty($r['data']['images'][0]['url'])) $bgImg = $this->dlImg($r['data']['images'][0]['url'], 0, $w, $h);
        }

        $styleEngine = new ReelStyleEngine($this->wid);
        $o = self::DIR.'/'.uniqid('quote_').'.png';
        $safeQ = $styleEngine->esc($quote); $safeA = $author ? $styleEngine->esc('— '.$author) : '';
        $wrapped = wordwrap($safeQ, $format==='portrait'?24:28, '\n', true);
        $fontSize = mb_strlen($quote) > 80 ? 36 : (mb_strlen($quote) > 40 ? 44 : 52);

        $in = $bgImg&&file_exists($bgImg) ? "-i ".escapeshellarg($bgImg) : "-f lavfi -i \"color=c=#0F172A:s={$w}x{$h}:d=1,format=yuv420p\"";
        $fl = ($bgImg?"scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},format=yuv420p,":"")
            ."drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.45:t=fill"
            .",drawtext=fontfile=".self::FONT.":text='{$wrapped}':fontcolor=white:fontsize={$fontSize}:x=(w-text_w)/2:y=(h-text_h)/2-20:line_spacing=16"
            .($safeA?",drawtext=fontfile=".self::FREG.":text='{$safeA}':fontcolor=white@0.6:fontsize=24:x=(w-text_w)/2:y=(h/2)+{$fontSize}+20":'')
            .",".$styleEngine->buildWatermark($w,$h,self::FREG);

        exec("ffmpeg -y {$in} -vf \"{$fl}\" -frames:v 1 ".escapeshellarg($o)." 2>&1");
        if ($bgImg) @unlink($bgImg);
        return file_exists($o) ? ['success'=>true,'url'=>'/storage/reels/'.basename($o),'format'=>$format] : ['success'=>false,'error'=>'Rendering fehlgeschlagen.'];
    }

    /** Thumbnail (1280x720 YouTube / 1080x1080 Kurs) */
    public function generateThumbnail(array $input): array
    {
        $title = trim($input['title'] ?? '');
        $format = $input['format'] ?? 'youtube'; // youtube|course
        if (empty($title)) return ['success'=>false,'error'=>'Titel fehlt.'];

        $w = $format==='youtube' ? 1280 : 1080; $h = $format==='youtube' ? 720 : 1080;
        $fal = $this->getFal(); $bgImg = null;
        if ($fal) {
            $size = $format==='youtube' ? 'landscape_16_9' : 'square';
            $prompt = "Professional thumbnail background for: \"{$title}\". Vibrant, eye-catching, modern. NO text. Clean, high contrast. Suitable for ".($format==='youtube'?'YouTube':'online course').".";
            $r = $fal->generateImage($prompt, ['model'=>'fal-ai/flux/schnell','size'=>$size,'count'=>1]);
            if ($r['success']&&!empty($r['data']['images'][0]['url'])) $bgImg = $this->dlImg($r['data']['images'][0]['url'], 0, $w, $h);
        }

        $o = self::DIR.'/'.uniqid('thumb_').'.png';
        $se = new ReelStyleEngine($this->wid);
        $safeT = $se->esc($title);
        $wrapped = wordwrap($safeT, $format==='youtube'?20:18, '\n', true);
        $fs = mb_strlen($title)>40?48:(mb_strlen($title)>20?56:64);

        $in = $bgImg&&file_exists($bgImg) ? "-i ".escapeshellarg($bgImg) : "-f lavfi -i \"color=c=#0F172A:s={$w}x{$h}:d=1,format=yuv420p\"";
        $fl = ($bgImg?"scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},format=yuv420p,":"")
            ."drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.35:t=fill"
            .",drawtext=fontfile=".self::FONT.":text='{$wrapped}':fontcolor=black@0.5:fontsize={$fs}:x=(w-text_w)/2+3:y=(h-text_h)/2+3:line_spacing=12"
            .",drawtext=fontfile=".self::FONT.":text='{$wrapped}':fontcolor=white:fontsize={$fs}:x=(w-text_w)/2:y=(h-text_h)/2:line_spacing=12";

        exec("ffmpeg -y {$in} -vf \"{$fl}\" -frames:v 1 ".escapeshellarg($o)." 2>&1");
        if ($bgImg) @unlink($bgImg);
        return file_exists($o) ? ['success'=>true,'url'=>'/storage/reels/'.basename($o),'format'=>$format,'size'=>"{$w}x{$h}"] : ['success'=>false,'error'=>'Rendering fehlgeschlagen.'];
    }

    /** Batch-Woche: 7 Reel-Skripte auf einmal */
    public function generateBatchWeek(array $input): array
    {
        $niche = trim($input['niche'] ?? $input['topic'] ?? '');
        $style = $input['style'] ?? 'educational';
        if (empty($niche)) return ['success'=>false,'error'=>'Nische/Thema fehlt.'];

        $sys = "Du bist ein Social-Media-Stratege. Antworte auf Deutsch. NUR valides JSON.";
        $p = "Erstelle einen 7-Tage Content-Plan fuer Instagram Reels. Nische: \"{$niche}\", Stil: {$style}.\nFuer jeden Tag: ein anderes Thema, Hook, 5 Slide-Texte.\n\nJSON: {\"week_plan\":[{\"day\":1,\"topic\":\"...\",\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"]}]}";
        $r = $this->ai($sys, $p);
        if (!$r) return ['success'=>false,'error'=>'KI fehlgeschlagen.'];
        $j = $this->parseJson($r);
        return isset($j['week_plan']) ? ['success'=>true,'week_plan'=>$j['week_plan'],'count'=>count($j['week_plan'])] : ['success'=>false,'error'=>'Parsing fehlgeschlagen.'];
    }

    /** Content Repurposing: Text → Reel + Story + Carousel Skripte */
    public function repurpose(array $input): array
    {
        $text = trim($input['source_text'] ?? '');
        if (empty($text) || mb_strlen($text) < 50) return ['success'=>false,'error'=>'Text zu kurz (min. 50 Zeichen).'];

        $sys = "Du bist ein Content-Repurposing-Experte. Antworte auf Deutsch. NUR valides JSON.";
        $p = "Repurpose diesen Text in 3 Formate:\n1) Instagram Reel (5 Slides + Hook + Caption)\n2) Instagram Story (5 Slides)\n3) Instagram Carousel (5 Slides)\n\nQuelltext:\n\"{$text}\"\n\nJSON: {\"reel\":{\"hook\":\"...\",\"slides\":[{\"text\":\"...\",\"speaker_text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"]},\"story\":{\"slides\":[{\"text\":\"...\"}],\"caption\":\"...\"},\"carousel\":{\"slides\":[{\"text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"]}}";
        $r = $this->ai($sys, $p);
        $j = $r ? $this->parseJson($r) : null;
        return $j ? ['success'=>true,'content'=>$j] : ['success'=>false,'error'=>'Repurposing fehlgeschlagen.'];
    }

    /** Trending Hooks: Virale Hook-Vorschlaege */
    public function trendingHooks(array $input): array
    {
        $niche = trim($input['niche'] ?? '');
        if (empty($niche)) return ['success'=>false,'error'=>'Nische fehlt.'];

        $sys = "Du bist ein Viral-Content-Experte. Antworte auf Deutsch. NUR valides JSON.";
        $p = "Generiere 10 virale Hook-Varianten fuer Instagram Reels in der Nische: \"{$niche}\".\nNutze aktuelle Trends: POV, Storytelling, Kontroverse, Listicle, Before/After, etc.\n\nJSON: {\"hooks\":[{\"hook\":\"...\",\"format\":\"POV|Listicle|Kontroverse|Storytelling|Before-After|Tutorial|Myth-Busting\",\"why_viral\":\"...\"}]}";
        $r = $this->ai($sys, $p);
        $j = $r ? $this->parseJson($r) : null;
        return (isset($j['hooks'])) ? ['success'=>true,'hooks'=>$j['hooks']] : ['success'=>false,'error'=>'Generierung fehlgeschlagen.'];
    }

    /** A/B Hook-Varianten fuer ein Thema */
    public function hookVariants(array $input): array
    {
        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) return ['success'=>false,'error'=>'Thema fehlt.'];

        $sys = "Du bist ein Social-Media-Copywriter. Antworte auf Deutsch. NUR valides JSON.";
        $p = "Erstelle 3 verschiedene Hook-Varianten fuer ein Reel zum Thema: \"{$topic}\".\nJede Variante hat einen anderen Ansatz (emotional, provokant, neugierig).\n\nJSON: {\"variants\":[{\"hook\":\"...\",\"approach\":\"emotional|provokant|neugierig\",\"first_slide_text\":\"...\",\"estimated_retention\":\"hoch|mittel\"}]}";
        $r = $this->ai($sys, $p);
        $j = $r ? $this->parseJson($r) : null;
        return (isset($j['variants'])) ? ['success'=>true,'variants'=>$j['variants']] : ['success'=>false,'error'=>'Generierung fehlgeschlagen.'];
    }

    // ═══════════════════════════════════════════════════

    private function renderSquareSlide(string $text, ?string $bgImg, ReelStyleEngine $se, int $idx, int $total, bool $isCover, bool $isCta): ?string
    {
        $o = self::DIR.'/'.uniqid("car_{$idx}_").'.png';
        $w = 1080; $h = 1080;
        $safeT = $se->esc($text);
        $fs = $isCover ? 52 : ($isCta ? 44 : 40);
        $wrapped = wordwrap($safeT, 24, '\n', true);

        $in = ($bgImg&&file_exists($bgImg)) ? "-i ".escapeshellarg($bgImg) : "-f lavfi -i \"color=c=#0F172A:s={$w}x{$h}:d=1,format=yuv420p\"";
        $fl = ($bgImg?"scale={$w}:{$h}:force_original_aspect_ratio=increase,crop={$w}:{$h},format=yuv420p,":"")
            ."drawbox=x=0:y=0:w={$w}:h={$h}:color=black@0.4:t=fill"
            .",drawtext=fontfile=".self::FONT.":text='{$wrapped}':fontcolor=black@0.5:fontsize={$fs}:x=(w-text_w)/2+2:y=(h-text_h)/2+2:line_spacing=14"
            .",drawtext=fontfile=".self::FONT.":text='{$wrapped}':fontcolor=white:fontsize={$fs}:x=(w-text_w)/2:y=(h-text_h)/2:line_spacing=14"
            .",drawtext=fontfile=".self::FREG.":text='".$se->esc(($idx+1)."/{$total}")."':fontcolor=white@0.4:fontsize=20:x={$w}-text_w-20:y={$h}-30"
            .",".$se->buildWatermark($w,$h,self::FREG);

        exec("ffmpeg -y {$in} -vf \"{$fl}\" -frames:v 1 ".escapeshellarg($o)." 2>&1");
        return file_exists($o)?$o:null;
    }

    private function aiScript(string $topic, string $format, int $count, string $extra): ?array
    {
        $sys = "Du bist ein {$format}-Experte. Antworte auf Deutsch. NUR valides JSON.";
        $p = "{$extra}\nThema: \"{$topic}\"\n\nJSON: {\"title\":\"...\",\"slides\":[{\"text\":\"...\"}],\"caption\":\"...\",\"hashtags\":[\"#...\"]}";
        $r = $this->ai($sys, $p);
        return $r ? $this->parseJson($r) : null;
    }

    private function ai(string $sys, string $p): ?string
    {
        $k = AiKeyResolver::resolve($this->wid);
        if(!empty($k->gemini_api_key)){$r=$this->http("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$k->gemini_api_key}",['system_instruction'=>['parts'=>[['text'=>$sys]]],'contents'=>[['role'=>'user','parts'=>[['text'=>$p]]]],'generationConfig'=>['temperature'=>0.8,'maxOutputTokens'=>4096,'responseMimeType'=>'application/json']]);if($t=($r['candidates'][0]['content']['parts'][0]['text']??null))return $t;}
        if(!empty($k->openai_api_key)){$r=$this->http('https://api.openai.com/v1/chat/completions',['model'=>'gpt-4o-mini','max_tokens'=>4096,'messages'=>[['role'=>'system','content'=>$sys],['role'=>'user','content'=>$p]],'response_format'=>['type'=>'json_object']],['Authorization: Bearer '.$k->openai_api_key]);return $r['choices'][0]['message']['content']??null;}
        return null;
    }
    private function parseJson(string $r): ?array { $c=preg_replace('/^```(?:json)?\s*/m','',preg_replace('/\s*```$/m','',trim($r)));$j=json_decode($c,true);if(!$j&&preg_match('/\{[\s\S]*\}/m',$c,$m))$j=json_decode($m[0],true);return $j; }
    private function styleHint(string $s): string { return match($s){'motivational'=>'inspiring, warm','sales'=>'professional, premium','storytelling'=>'atmospheric, moody',default=>'clean, modern'}; }
    private function getFal(): ?FalAiService { $k=AiKeyResolver::resolve($this->wid);return(!empty($k->fal_api_key)&&strlen($k->fal_api_key)>10)?new FalAiService($k->fal_api_key):null; }
    private function dlImg(string $url,int $i,int $tw,int $th): ?string { $p=self::DIR.'/'.uniqid("ti_{$i}_").'.png';$ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_FOLLOWLOCATION=>true]);$d=curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);if($c!==200||!$d||strlen($d)<1000)return null;file_put_contents($p,$d);exec("ffmpeg -y -i ".escapeshellarg($p)." -vf 'scale={$tw}:{$th}:force_original_aspect_ratio=increase,crop={$tw}:{$th}' ".escapeshellarg($p.'.s.png')." 2>&1");if(file_exists($p.'.s.png'))rename($p.'.s.png',$p);return $p; }
    private function http(string $u,array $p,array $h=[]): array { $c=curl_init($u);curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($p),CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$h),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>90]);$b=curl_exec($c);curl_close($c);return json_decode($b?:'{}',true)?:[]; }
}

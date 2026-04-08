<?php
/**
 * glulando.de — Visual Quality Engine v1.2
 * v1.2: ★ Pexels DB-Check via IntegrationKeyHelper statt .env
 *        + VSL-Modus: forceStandard fuer mehr Slides + B-Roll
 */

namespace Glulando\Services;

class VisualQualityEngine
{
    public static function resolve(int $webappId, float $price = 0, string $niche = '', bool $forceStandard = false): array
    {
        $tier = match (true) {
            $price >= 198 => 'premium',
            $price >= 50 || $forceStandard => 'standard',
            default => 'basic',
        };

        // v1.2: DB-Check statt .env
        $hasPexels = !empty(IntegrationKeyHelper::getKeySafe('pexels', $webappId));
        $hasFal = !empty(IntegrationKeyHelper::getKeySafe('fal', $webappId));

        $nicheProfile = self::nicheProfile($niche);

        return [
            'tier'          => $tier,
            'slides_min'    => match($tier) { 'premium'=>8, 'standard'=>6, default=>4 },
            'slides_max'    => match($tier) { 'premium'=>12, 'standard'=>8, default=>6 },
            'use_broll'     => $hasPexels,
            'broll_clips'   => $hasPexels ? match($tier) { 'premium'=>4, 'standard'=>3, default=>2 } : 0,
            'use_ai_images' => $hasFal,
            'ai_images'     => $hasFal ? match($tier) { 'premium'=>4, 'standard'=>3, default=>2 } : 0,
            'theme'         => $nicheProfile['theme'],
            'pexels_keywords' => $nicheProfile['pexels'],
            'slide_style'   => $nicheProfile['style'],
            'niche_category' => $nicheProfile['category'],
        ];
    }

    public static function nicheProfile(string $niche): array
    {
        $lower = mb_strtolower($niche);
        $profiles = [
            'fitness' => ['match'=>['fitness','sport','workout','gym','muskel','abnehm','weight','exercise','training'],'category'=>'fitness','theme'=>['bg'=>[15,23,42],'card'=>[30,41,59],'acc'=>[239,68,68],'acc2'=>[249,115,22],'txt'=>[255,255,255],'sub'=>[252,165,165]],'pexels'=>['fitness workout','gym training','healthy lifestyle','running exercise'],'style'=>'energetic'],
            'meditation' => ['match'=>['meditation','achtsamkeit','mindful','yoga','entspann','relax','wellness','stress','angst','anxiety','calm'],'category'=>'wellness','theme'=>['bg'=>[15,23,42],'card'=>[30,27,75],'acc'=>[139,92,246],'acc2'=>[99,102,241],'txt'=>[255,255,255],'sub'=>[196,181,253]],'pexels'=>['meditation peaceful','nature calm','zen garden','sunrise peaceful'],'style'=>'calm'],
            'business' => ['match'=>['business','geld','money','invest','finance','marketing','sales','funnel','ecommerce','entrepreneur','startup','income'],'category'=>'business','theme'=>['bg'=>[15,23,42],'card'=>[30,41,59],'acc'=>[59,130,246],'acc2'=>[14,165,233],'txt'=>[255,255,255],'sub'=>[147,197,253]],'pexels'=>['business meeting','laptop workspace','city skyline','stock market'],'style'=>'professional'],
            'cooking' => ['match'=>['kochen','cooking','rezept','recipe','food','ernaehr','nutrition','backen','baking','kitchen'],'category'=>'lifestyle','theme'=>['bg'=>[30,20,10],'card'=>[55,35,20],'acc'=>[245,158,11],'acc2'=>[251,191,36],'txt'=>[255,255,255],'sub'=>[253,230,138]],'pexels'=>['cooking kitchen','fresh ingredients','food preparation','healthy food'],'style'=>'warm'],
            'tech' => ['match'=>['programm','coding','ki ','ai ','tech','software','app','web','data','machine learning','automation','chatbot'],'category'=>'tech','theme'=>['bg'=>[2,6,23],'card'=>[15,23,42],'acc'=>[6,182,212],'acc2'=>[34,211,238],'txt'=>[255,255,255],'sub'=>[165,243,252]],'pexels'=>['technology abstract','coding laptop','digital network','futuristic'],'style'=>'modern'],
            'creative' => ['match'=>['kreativ','creative','design','foto','photo','video','musik','music','kunst','art','schreib','writing','malen','painting'],'category'=>'creative','theme'=>['bg'=>[17,24,39],'card'=>[30,27,75],'acc'=>[168,85,247],'acc2'=>[236,72,153],'txt'=>[255,255,255],'sub'=>[232,121,249]],'pexels'=>['creative workspace','art studio','colorful abstract','design tools'],'style'=>'vibrant'],
            'relationships' => ['match'=>['beziehung','relationship','dating','liebe','love','partner','kommunik','social','selbstbewusst','confidence'],'category'=>'personal','theme'=>['bg'=>[26,15,30],'card'=>[50,25,55],'acc'=>[244,114,182],'acc2'=>[251,113,133],'txt'=>[255,255,255],'sub'=>[253,164,175]],'pexels'=>['people talking','happy couple','friends group','sunset people'],'style'=>'warm'],
            'education' => ['match'=>['lern','learn','bildung','education','sprach','language','schule','study','prüfung','exam','wissen'],'category'=>'education','theme'=>['bg'=>[2,44,34],'card'=>[6,78,59],'acc'=>[16,185,129],'acc2'=>[34,197,94],'txt'=>[255,255,255],'sub'=>[167,243,208]],'pexels'=>['studying books','classroom learning','notebook pen','library'],'style'=>'clean'],
        ];
        foreach ($profiles as $p) { foreach ($p['match'] as $kw) { if (str_contains($lower, $kw)) return $p; } }
        return ['category'=>'general','theme'=>['bg'=>[15,23,42],'card'=>[30,41,59],'acc'=>[99,102,241],'acc2'=>[139,92,246],'txt'=>[255,255,255],'sub'=>[148,163,184]],'pexels'=>['abstract background','professional office','modern workspace'],'style'=>'professional'];
    }

    public static function lessonSearchTerms(string $lessonTitle, string $niche): array
    {
        $profile = self::nicheProfile($niche);
        $baseTerms = $profile['pexels'];
        $stop = ['der','die','das','und','fuer','mit','von','zu','ein','eine','wie','zur','zum','des','dem','den','im','am','auf','an','in','ist','sind','wird','werden','kann','the','and','for','with','how','to','a','an','of'];
        $words = preg_split('/[\s\-:,]+/', mb_strtolower($lessonTitle));
        $words = array_filter($words, fn($w) => mb_strlen($w) > 3 && !in_array($w, $stop));
        $titleKws = array_values(array_slice($words, 0, 3));
        if (count($titleKws) >= 2) array_unshift($baseTerms, implode(' ', $titleKws));
        return array_slice($baseTerms, 0, 4);
    }

    public static function aiImagePrompts(string $title, string $scriptExcerpt, string $niche, string $style, int $count = 2): array
    {
        $styleMap = ['energetic'=>'vibrant, dynamic, bold colors, motivational','calm'=>'serene, peaceful, soft colors, zen, minimalist','professional'=>'clean, modern, elegant, minimal, business','warm'=>'warm tones, cozy, natural light','modern'=>'futuristic, sleek, dark theme, neon accents','vibrant'=>'colorful, artistic, bold, expressive','clean'=>'minimal, educational, structured, clear'];
        $sd = $styleMap[$style] ?? $styleMap['professional'];
        $types = [
            "Wide cinematic shot: \"{$title}\". {$sd}. No text, 16:9, photorealistic.",
            "Abstract conceptual visual: \"{$title}\". {$sd}. Geometric shapes, dark background, glowing elements, no text, 16:9.",
            "Lifestyle scene: \"{$title}\". {$sd}. Natural lighting, no faces, 16:9.",
            "Minimalist illustration: \"{$title}\". {$sd}. Flat design, bold icons, dark gradient, no text, 16:9.",
        ];
        $prompts = [];
        for ($i = 0; $i < min($count, count($types)); $i++) { $prompts[] = $types[$i]; }
        return $prompts;
    }

    public static function aiImagePrompt(string $title, string $niche, string $style = 'professional'): string
    {
        $prompts = self::aiImagePrompts($title, '', $niche, $style, 1);
        return $prompts[0] ?? '';
    }
}

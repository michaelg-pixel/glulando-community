<?php
/**
 * glulando.de — Visual Quality Engine v1.3
 * v1.3: ★ AI-Prompts OHNE Titel/Text — Flux rendert keinen Text korrekt
 *        + Design-Themes für Wizard-Auswahl
 */

namespace Glulando\Services;

class VisualQualityEngine
{
    /** Wählbare Designs für VSL-Wizard */
    public static array $designs = [
        'ocean'    => ['label'=>'🌊 Ocean','desc'=>'Ruhig & vertrauensvoll','bg'=>[15,23,42],'bg2'=>[30,58,138],'card'=>[30,41,59],'acc'=>[99,102,241],'acc2'=>[139,92,246],'txt'=>[255,255,255],'sub'=>[148,163,184],'pexels'=>['ocean calm blue','abstract water'],'img_style'=>'serene ocean, deep blue tones, calm water reflections'],
        'sunset'   => ['label'=>'🌅 Sunset','desc'=>'Warm & emotional','bg'=>[30,20,10],'bg2'=>[120,53,15],'card'=>[55,35,20],'acc'=>[245,158,11],'acc2'=>[251,191,36],'txt'=>[255,255,255],'sub'=>[253,230,138],'pexels'=>['golden sunset','warm light nature'],'img_style'=>'warm golden sunset, orange amber tones, atmospheric'],
        'forest'   => ['label'=>'🌿 Forest','desc'=>'Natürlich & beruhigend','bg'=>[2,44,34],'bg2'=>[6,95,70],'card'=>[6,78,59],'acc'=>[16,185,129],'acc2'=>[34,197,94],'txt'=>[255,255,255],'sub'=>[167,243,208],'pexels'=>['green forest calm','nature peaceful'],'img_style'=>'lush green forest, nature, peaceful, organic feel'],
        'neon'     => ['label'=>'⚡ Neon','desc'=>'Modern & technisch','bg'=>[2,6,23],'bg2'=>[30,27,75],'card'=>[15,23,42],'acc'=>[6,182,212],'acc2'=>[34,211,238],'txt'=>[255,255,255],'sub'=>[165,243,252],'pexels'=>['neon lights abstract','futuristic dark'],'img_style'=>'futuristic neon glow, dark background, cyan purple accents'],
        'rose'     => ['label'=>'🌸 Rosé','desc'=>'Elegant & feminin','bg'=>[26,15,30],'bg2'=>[88,28,75],'card'=>[50,25,55],'acc'=>[244,114,182],'acc2'=>[251,113,133],'txt'=>[255,255,255],'sub'=>[253,164,175],'pexels'=>['pink elegant abstract','soft rose'],'img_style'=>'soft pink rose tones, elegant, feminine, luxury feel'],
        'midnight' => ['label'=>'🌙 Midnight','desc'=>'Dunkel & Premium','bg'=>[17,24,39],'bg2'=>[30,41,59],'card'=>[30,41,59],'acc'=>[168,85,247],'acc2'=>[236,72,153],'txt'=>[255,255,255],'sub'=>[196,181,253],'pexels'=>['dark abstract luxury','midnight sky'],'img_style'=>'dark moody atmosphere, deep purple, luxury premium feel'],
    ];

    public static function resolve(int $webappId, float $price = 0, string $niche = '', bool $forceStandard = false): array
    {
        $tier = match (true) { $price >= 198 => 'premium', $price >= 50 || $forceStandard => 'standard', default => 'basic' };
        $hasPexels = !empty(IntegrationKeyHelper::getKeySafe('pexels', $webappId));
        $hasFal = !empty(IntegrationKeyHelper::getKeySafe('fal', $webappId));
        $nicheProfile = self::nicheProfile($niche);
        return ['tier'=>$tier,'slides_min'=>match($tier){'premium'=>8,'standard'=>6,default=>4},'slides_max'=>match($tier){'premium'=>12,'standard'=>8,default=>6},'use_broll'=>$hasPexels,'broll_clips'=>$hasPexels?match($tier){'premium'=>4,'standard'=>3,default=>2}:0,'use_ai_images'=>$hasFal,'ai_images'=>$hasFal?match($tier){'premium'=>4,'standard'=>3,default=>2}:0,'theme'=>$nicheProfile['theme'],'pexels_keywords'=>$nicheProfile['pexels'],'slide_style'=>$nicheProfile['style'],'niche_category'=>$nicheProfile['category']];
    }

    /** Design-Theme aus Wizard-Auswahl laden */
    public static function getDesignTheme(string $designId): ?array
    {
        $d = self::$designs[$designId] ?? null;
        if (!$d) return null;
        return ['bg'=>$d['bg'],'bg2'=>$d['bg2'],'card'=>$d['card'],'acc'=>$d['acc'],'acc2'=>$d['acc2'],'txt'=>$d['txt'],'sub'=>$d['sub']];
    }

    /** Design-spezifische Pexels-Keywords */
    public static function getDesignPexels(string $designId): array
    {
        return self::$designs[$designId]['pexels'] ?? ['abstract background'];
    }

    /** Design-spezifischer Bild-Stil */
    public static function getDesignImgStyle(string $designId): string
    {
        return self::$designs[$designId]['img_style'] ?? 'clean minimal abstract';
    }

    public static function nicheProfile(string $niche): array
    {
        $lower = mb_strtolower($niche);
        $profiles = [
            'fitness' => ['match'=>['fitness','sport','workout','gym','muskel','abnehm','weight','exercise','training'],'category'=>'fitness','theme'=>['bg'=>[15,23,42],'bg2'=>[30,58,138],'card'=>[30,41,59],'acc'=>[239,68,68],'acc2'=>[249,115,22],'txt'=>[255,255,255],'sub'=>[252,165,165]],'pexels'=>['fitness workout','gym training','healthy lifestyle'],'style'=>'energetic'],
            'meditation' => ['match'=>['meditation','achtsamkeit','mindful','yoga','entspann','relax','wellness','stress','angst','anxiety','calm'],'category'=>'wellness','theme'=>['bg'=>[15,23,42],'bg2'=>[30,58,138],'card'=>[30,27,75],'acc'=>[139,92,246],'acc2'=>[99,102,241],'txt'=>[255,255,255],'sub'=>[196,181,253]],'pexels'=>['meditation peaceful','nature calm','zen garden'],'style'=>'calm'],
            'business' => ['match'=>['business','geld','money','invest','finance','marketing','sales','funnel','ecommerce','entrepreneur','startup','income'],'category'=>'business','theme'=>['bg'=>[15,23,42],'bg2'=>[30,58,138],'card'=>[30,41,59],'acc'=>[59,130,246],'acc2'=>[14,165,233],'txt'=>[255,255,255],'sub'=>[147,197,253]],'pexels'=>['business meeting','laptop workspace','city skyline'],'style'=>'professional'],
            'cooking' => ['match'=>['kochen','cooking','rezept','recipe','food','ernaehr','nutrition','backen','baking','kitchen'],'category'=>'lifestyle','theme'=>['bg'=>[30,20,10],'bg2'=>[120,53,15],'card'=>[55,35,20],'acc'=>[245,158,11],'acc2'=>[251,191,36],'txt'=>[255,255,255],'sub'=>[253,230,138]],'pexels'=>['cooking kitchen','fresh ingredients'],'style'=>'warm'],
            'tech' => ['match'=>['programm','coding','ki ','ai ','tech','software','app','web','data','machine learning','automation','chatbot'],'category'=>'tech','theme'=>['bg'=>[2,6,23],'bg2'=>[30,27,75],'card'=>[15,23,42],'acc'=>[6,182,212],'acc2'=>[34,211,238],'txt'=>[255,255,255],'sub'=>[165,243,252]],'pexels'=>['technology abstract','digital network'],'style'=>'modern'],
            'creative' => ['match'=>['kreativ','creative','design','foto','photo','video','musik','music','kunst','art','schreib','writing'],'category'=>'creative','theme'=>['bg'=>[17,24,39],'bg2'=>[88,28,135],'card'=>[30,27,75],'acc'=>[168,85,247],'acc2'=>[236,72,153],'txt'=>[255,255,255],'sub'=>[232,121,249]],'pexels'=>['creative workspace','colorful abstract'],'style'=>'vibrant'],
            'relationships' => ['match'=>['beziehung','relationship','dating','liebe','love','partner','kommunik','social','selbstbewusst','confidence'],'category'=>'personal','theme'=>['bg'=>[26,15,30],'bg2'=>[88,28,75],'card'=>[50,25,55],'acc'=>[244,114,182],'acc2'=>[251,113,133],'txt'=>[255,255,255],'sub'=>[253,164,175]],'pexels'=>['people talking','sunset people'],'style'=>'warm'],
            'education' => ['match'=>['lern','learn','bildung','education','sprach','language','schule','study','wissen'],'category'=>'education','theme'=>['bg'=>[2,44,34],'bg2'=>[6,95,70],'card'=>[6,78,59],'acc'=>[16,185,129],'acc2'=>[34,197,94],'txt'=>[255,255,255],'sub'=>[167,243,208]],'pexels'=>['studying books','classroom learning'],'style'=>'clean'],
        ];
        foreach ($profiles as $p) { foreach ($p['match'] as $kw) { if (str_contains($lower, $kw)) return $p; } }
        return ['category'=>'general','theme'=>['bg'=>[15,23,42],'bg2'=>[30,58,138],'card'=>[30,41,59],'acc'=>[99,102,241],'acc2'=>[139,92,246],'txt'=>[255,255,255],'sub'=>[148,163,184]],'pexels'=>['abstract background','modern workspace'],'style'=>'professional'];
    }

    public static function lessonSearchTerms(string $lessonTitle, string $niche): array
    {
        $profile = self::nicheProfile($niche);
        return array_slice($profile['pexels'], 0, 4);
    }

    /**
     * v1.3: ★ KEIN Text im Bild — Titel wird NICHT in den Prompt geschrieben
     * Nur abstrakte visuelle Beschreibungen
     */
    public static function aiImagePrompts(string $title, string $scriptExcerpt, string $niche, string $style, int $count = 2, string $designId = ''): array
    {
        // Design-spezifischer Stil hat Priorität
        $imgStyle = $designId ? self::getDesignImgStyle($designId) : '';

        $styleMap = ['energetic'=>'vibrant dynamic energy, bold warm colors','calm'=>'serene peaceful tranquil, soft muted colors','professional'=>'clean elegant minimal, cool blue tones','warm'=>'warm golden ambient, cozy inviting atmosphere','modern'=>'futuristic sleek dark, neon accent glow','vibrant'=>'colorful artistic creative, bold expressive','clean'=>'minimal structured organized, fresh green tones'];
        $sd = $imgStyle ?: ($styleMap[$style] ?? $styleMap['professional']);

        // v1.3: KEIN Titel, KEIN Text — nur abstrakte Szenen
        $noText = 'ABSOLUTELY NO TEXT, NO WORDS, NO LETTERS, NO TYPOGRAPHY, NO WRITING';
        $types = [
            "Cinematic wide landscape photograph. {$sd}. Atmospheric, moody lighting, 16:9 aspect ratio, photorealistic. {$noText}.",
            "Abstract artistic background with geometric shapes and light particles. {$sd}. Dark gradient, glowing soft elements, 16:9. {$noText}.",
            "Beautiful nature scene, soft bokeh, golden hour lighting. {$sd}. Calm atmosphere, 16:9, photorealistic. {$noText}.",
            "Minimalist abstract gradient with subtle light orbs. {$sd}. Smooth color transitions, elegant, 16:9. {$noText}.",
        ];
        $prompts = [];
        for ($i = 0; $i < min($count, count($types)); $i++) { $prompts[] = $types[$i]; }
        return $prompts;
    }

    public static function aiImagePrompt(string $title, string $niche, string $style = 'professional'): string
    {
        return self::aiImagePrompts($title, '', $niche, $style, 1)[0] ?? '';
    }
}

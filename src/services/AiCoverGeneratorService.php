<?php
/**
 * glulando.de — AI Cover Generator Service v4.1
 * v4.1: Stile mit expliziter Lighting- + Background-Property (hell/dunkel klar getrennt)
 *       + 2 neue helle Stile: Pastel + Warm Sunset
 *       Beide primaer hellen (Minimal, Editorial, Natural, Pastel, Warm, Vibrant)
 *       Dunkel nur bei: Dark Premium, Elegant, Cinematic, Modern Tech (dunkelblau)
 * v4.0: Stil + Thema getrennt
 */

namespace Glulando\Services;

class AiCoverGeneratorService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/covers';
    private const FLUX_MODEL = 'fal-ai/flux/dev';
    private const REMBG      = 'fal-ai/birefnet';
    private const SMALL_SIZE = 400;

    /** Jeder Stil hat: colors, lighting, background, mood — klar definiert hell vs. dunkel */
    private static array $styles = [
        'minimal' => ['label'=>'Minimal Clean', 'tone'=>'light',
            'colors'=>'pure crisp white box with a single bold accent color (electric blue, coral, or mint)',
            'lighting'=>'bright even soft studio lighting, no harsh shadows',
            'background'=>'pure bright white seamless studio backdrop'],
        'editorial' => ['label'=>'Editorial Magazine', 'tone'=>'light',
            'colors'=>'sophisticated cream and off-white box with one bold accent color, premium paper texture',
            'lighting'=>'bright natural magazine photography lighting, soft diffused',
            'background'=>'clean bright neutral backdrop, fashion editorial studio'],
        'natural' => ['label'=>'Natur & Organisch', 'tone'=>'light',
            'colors'=>'warm beige, sage green, and terracotta box with natural organic textures',
            'lighting'=>'bright warm golden-hour natural daylight, soft shadows',
            'background'=>'light airy outdoor scene with softly blurred greenery and natural wooden surface'],
        'pastel' => ['label'=>'Pastel & Soft', 'tone'=>'light',
            'colors'=>'soft pastel palette: powder pink, baby blue, mint green, lavender, peach',
            'lighting'=>'bright soft diffused dreamy lighting, airy atmosphere',
            'background'=>'bright pastel gradient backdrop with floating soft shapes'],
        'warm' => ['label'=>'Warm Sunset', 'tone'=>'light',
            'colors'=>'warm gradient of terracotta, coral, amber gold, and cream',
            'lighting'=>'warm golden-hour glow, soft directional sunlight',
            'background'=>'bright warm gradient sunset atmosphere with subtle lens flare'],
        'vibrant' => ['label'=>'Vibrant & Bold', 'tone'=>'light',
            'colors'=>'vibrant high-saturation colors: electric magenta, cyan, yellow, bold gradients',
            'lighting'=>'bright pop-art lighting, energetic and crisp',
            'background'=>'bright clean white or bold gradient backdrop, high energy'],
        'modern_tech' => ['label'=>'Modern Tech', 'tone'=>'dark',
            'colors'=>'dark navy blue box with glowing cyan and electric-blue accents, metallic silver details',
            'lighting'=>'cinematic cyan rim light, glowing tech ambient',
            'background'=>'futuristic tech office with softly glowing network nodes and holographic interfaces, blurred depth of field'],
        'elegant' => ['label'=>'Elegant & Luxus', 'tone'=>'dark',
            'colors'=>'deep matte black box with rich gold foil, champagne highlights, embossed details',
            'lighting'=>'warm directional spotlight from upper left, dramatic',
            'background'=>'minimalistic luxury dark studio with subtle gold particles floating'],
        'dark_premium' => ['label'=>'Dark Premium', 'tone'=>'dark',
            'colors'=>'matte black box with glowing neon purple and electric pink accents, subtle glass',
            'lighting'=>'dramatic neon rim lighting, moody atmospheric',
            'background'=>'dark moody backdrop with subtle atmospheric smoke, cyberpunk aesthetic'],
        'cinematic' => ['label'=>'Cinematic', 'tone'=>'dark',
            'colors'=>'rich teal and warm orange box with deep cinematic contrast',
            'lighting'=>'dramatic film-like volumetric light rays, moody yet warm',
            'background'=>'cinematic dark scene with soft volumetric light beams and bokeh'],
    ];

    private static array $topics = [
        'auto'         => ['label'=>'Automatisch (aus Titel)', 'graphics'=>'relevant minimalist icons and visual elements that match the course topic'],
        'marketing'    => ['label'=>'Online Marketing', 'graphics'=>'bold marketing visuals: upward growth arrows, social media icons, digital interface mockups, conversion charts, email/smartphone silhouettes'],
        'fitness'      => ['label'=>'Fitness & Sport', 'graphics'=>'dynamic athletic visuals: stylized silhouettes in motion, dumbbells, stopwatch, energy lines, muscle anatomy line-art'],
        'esoteric'     => ['label'=>'Esoterik & Spiritualitaet', 'graphics'=>'mystical visuals: sacred geometry, moon phases, crystals, zodiac constellations, mandala patterns, third-eye symbolism, soft ethereal glow'],
        'finance'      => ['label'=>'Finanzen & Investments', 'graphics'=>'financial visuals: stock chart lines trending upward, gold coins, currency symbols, candlestick charts, percentage indicators'],
        'business'     => ['label'=>'Business & Unternehmertum', 'graphics'=>'business visuals: city skyline silhouette, growth graphs, handshake icon, briefcase, gears, strategic chess piece'],
        'health'       => ['label'=>'Gesundheit & Wellness', 'graphics'=>'wellness visuals: leaf motifs, healing hands, meditation silhouette, heart/pulse line, botanical elements, water droplets'],
        'beauty'       => ['label'=>'Beauty & Lifestyle', 'graphics'=>'beauty visuals: elegant florals, cosmetic product silhouettes, lipstick, mirror, golden compact, feminine line art'],
        'tech'         => ['label'=>'Tech, KI & Coding', 'graphics'=>'tech visuals: code brackets, neural network nodes, circuit lines, binary patterns, terminal cursor, futuristic UI elements'],
        'realestate'   => ['label'=>'Immobilien', 'graphics'=>'real estate visuals: modern house silhouette, floor plan lines, key, skyline, architectural blueprint elements'],
        'mindset'      => ['label'=>'Mindset & Persoenlichkeit', 'graphics'=>'personal growth visuals: mountain peak, rising sun, staircase, brain/lightbulb fusion, unfolding path'],
        'relationship' => ['label'=>'Partnerschaft & Dating', 'graphics'=>'relationship visuals: interlocking rings, delicate heart outlines, intertwined silhouettes, romantic soft florals, bokeh'],
        'food'         => ['label'=>'Ernaehrung & Kochen', 'graphics'=>'food visuals: fresh ingredients illustrated, cutlery icons, plate compositions, herbs and spices, culinary line-art'],
        'music'        => ['label'=>'Musik & Kunst', 'graphics'=>'artistic visuals: music notes, sound waves, paint strokes, creative instruments silhouette, abstract art splashes'],
        'pet'          => ['label'=>'Haustier & Training', 'graphics'=>'pet visuals: dog or cat silhouette, paw prints, playful line-art animals, training collar, bone/fish icons'],
        'kids_edu'     => ['label'=>'Kinder & Bildung', 'graphics'=>'educational visuals: book stack, graduation cap, playful geometric shapes, alphabet elements, bright friendly icons'],
    ];

    public static function styles(): array
    {
        $out = [];
        foreach (self::$styles as $id => $s) $out[] = ['id'=>$id, 'label'=>$s['label'], 'tone'=>$s['tone']];
        return $out;
    }

    public static function topics(): array
    {
        $out = [];
        foreach (self::$topics as $id => $t) $out[] = ['id'=>$id, 'label'=>$t['label']];
        return $out;
    }

    public static function generate(int $webappId, string $title, string $description = '',
                                    string $style = 'minimal', string $extraPrompt = '',
                                    bool $transparent = false, string $topic = 'auto'): array
    {
        if (!is_dir(self::OUT_DIR)) {
            if (!@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                return ['success'=>false, 'error'=>'Cover-Verzeichnis konnte nicht erstellt werden.'];
            }
        }

        $title = self::cleanTitle($title);
        $description = self::cleanTitle($description);

        $keys   = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt($title, $description, $style, $topic, $extraPrompt, $transparent);

        $imageData = null; $ext = 'png';

        if (!empty($keys->gemini_api_key)) {
            $imageData = self::callGemini($keys->gemini_api_key, $prompt);
            if ($imageData) error_log('[AiCoverGen] Gemini OK');
        }
        if (!$imageData && !empty($keys->openai_api_key)) {
            error_log('[AiCoverGen] Gemini failed, trying gpt-image-1');
            $imageData = self::callGptImage($keys->openai_api_key, $prompt);
        }
        if (!$imageData && !empty($keys->fal_api_key)) {
            error_log('[AiCoverGen] gpt-image-1 failed, trying Flux Dev');
            $fluxUrl = self::callFlux($keys->fal_api_key, $prompt);
            if ($fluxUrl) $imageData = self::downloadBinary($fluxUrl);
        }

        if (!$imageData) {
            return ['success'=>false, 'error'=>'Keine KI-Bild-API verfuegbar. Pruefe Gemini/OpenAI/fal.ai Keys in Integrationen.'];
        }

        if ($transparent && !empty($keys->fal_api_key)) {
            $tmpName = 'tmp_' . uniqid() . '.png';
            $tmpPath = self::OUT_DIR . '/' . $tmpName;
            @file_put_contents($tmpPath, $imageData);
            $tmpUrl  = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . '/uploads/covers/' . $tmpName;
            $bgRemoved = self::callRemBg($keys->fal_api_key, $tmpUrl);
            @unlink($tmpPath);
            if ($bgRemoved) {
                $transparentData = self::downloadBinary($bgRemoved);
                if ($transparentData) { $imageData = $transparentData; $ext = 'png'; }
            }
        }

        $paths = self::storeBinary($imageData, $title, $transparent, $ext);
        if (!$paths) return ['success'=>false, 'error'=>'Speichern fehlgeschlagen.'];

        return ['success'=>true, 'url'=>$paths['url'], 'url_small'=>$paths['url_small'], 'transparent'=>$transparent];
    }

    private static function cleanTitle(string $s): string
    {
        $s = preg_replace('/[-_]+/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    /** Prompt mit expliziter Tone-Steuerung (hell/dunkel) */
    private static function buildPrompt(string $title, string $desc, string $style, string $topic, string $extra, bool $transparent): string
    {
        $s   = self::$styles[$style] ?? self::$styles['minimal'];
        $top = self::$topics[$topic] ?? self::$topics['auto'];
        $t = self::escapeForPrompt(mb_substr($title, 0, 80));
        $d = self::escapeForPrompt(mb_substr($desc, 0, 120));
        $isLight = ($s['tone'] ?? 'light') === 'light';

        if ($transparent) {
            $p = "A premium 3D software product box mockup, isolated on pure solid plain white background (no environment, no floor, no shadow spill). ";
        } else {
            $p = "A premium 3D software product box mockup, professional commercial product photography. "
               . "The box stands upright on a " . ($isLight ? "clean bright" : "glossy reflective") . " surface. "
               . "Background: {$s['background']}, soft blurred depth of field. "
               . "Lighting: {$s['lighting']}. ";
        }

        $p .= "The box front cover prominently displays the exact title text: \"{$t}\" "
            . "in large bold modern sans-serif typography, centered, perfectly spelled, crystal clear and tack sharp. ";
        if ($d) $p .= "Below the title, a smaller subtitle line reads exactly: \"{$d}\" in clean readable secondary type. ";

        $p .= "Design quality: designed by an award-winning graphic designer, premium editorial layout, magazine-cover quality composition with clear visual hierarchy, grid-based alignment, generous whitespace, balanced negative space. ";
        $p .= "Box design colors: {$s['colors']}. ";
        $p .= "Include professional graphic design elements on the box cover: {$top['graphics']}. ";
        $p .= "These graphics should be integrated elegantly — not just one small icon, but a thoughtful layered composition featuring a hero illustration or visual motif, supporting secondary decorative elements, subtle geometric accents, and fine details that elevate the cover to professional studio-grade work. ";
        $p .= "Premium material finishes: subtle embossed textures, spot UV highlights on key elements, refined metallic or foil accents. ";
        $p .= "Inspired by top-tier design studios (Pentagram, Apple packaging, Aesop, premium book covers). ";

        // Explizite Helligkeits-Anforderung
        if ($isLight) {
            $p .= "IMPORTANT TONE: The overall composition must be BRIGHT AND LIGHT, with a luminous airy atmosphere. Avoid dark moody tones, avoid heavy shadows, avoid black backgrounds. The scene should feel open, fresh, and well-lit. ";
        } else {
            $p .= "TONE: The overall composition has a refined dark moody atmosphere with dramatic contrast and cinematic lighting. ";
        }

        $p .= "Photorealistic rendering, ultra-sharp focus on readable typography and graphic details, commercial studio photography, 8K resolution. ";
        if ($extra) $p .= "Additional user directions: " . self::escapeForPrompt(mb_substr($extra, 0, 300)) . ". ";
        $p .= "CRITICAL: (1) All visible text rendered with perfect spelling, exactly as written above, no gibberish. "
            . "(2) Cover must look professionally designed by a human graphic designer. "
            . "(3) No watermarks, no fictional brand logos, no distorted elements.";
        return $p;
    }

    private static function escapeForPrompt(string $s): string
    {
        return trim(str_replace(['"', "\n", "\r"], [' ', ' ', ' '], $s));
    }

    private static function callGemini(string $key, string $prompt): ?string
    {
        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image-preview:generateContent?key=' . urlencode($key);
        $body = self::curlPost($url, [
            'contents' => [['parts' => [['text' => $prompt]]]],
        ], ['Content-Type: application/json'], 120);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            $b64 = $part['inline_data']['data'] ?? $part['inlineData']['data'] ?? null;
            if ($b64) return base64_decode($b64);
        }
        error_log('[AiCoverGen] Gemini Fehler: ' . substr($body, 0, 400));
        return null;
    }

    private static function callGptImage(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model' => 'gpt-image-1', 'prompt' => $prompt,
            'size' => '1024x1024', 'quality' => 'high', 'n' => 1,
        ], ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 180);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $b64 = $data['data'][0]['b64_json'] ?? null;
        if ($b64) return base64_decode($b64);
        if (!empty($data['data'][0]['url'])) return self::downloadBinary($data['data'][0]['url']);
        error_log('[AiCoverGen] gpt-image-1 Fehler: ' . substr($body, 0, 400));
        return null;
    }

    private static function callFlux(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::FLUX_MODEL, [
            'prompt' => $prompt, 'image_size' => 'square_hd', 'num_images' => 1,
            'num_inference_steps' => 40, 'guidance_scale' => 5.5, 'enable_safety_checker' => true,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 120);
        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['images'][0]['url'] ?? null;
    }

    private static function callRemBg(string $key, string $imageUrl): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::REMBG, [
            'image_url' => $imageUrl,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 60);
        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['image']['url'] ?? $data['images'][0]['url'] ?? null;
    }

    private static function downloadBinary(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        ]);
        $data = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200 && !empty($data)) ? $data : null;
    }

    private static function storeBinary(string $binary, string $title, bool $transparent, string $ext = 'png'): ?array
    {
        try {
            if ($transparent) $ext = 'png';
            $base     = 'ai_' . substr(md5($title . microtime(true)), 0, 16);
            $filename = $base . '.' . $ext;
            $filepath = self::OUT_DIR . '/' . $filename;
            if (file_put_contents($filepath, $binary) === false) return null;

            $smallFilename = $base . '_sm.' . ($transparent ? 'png' : 'jpg');
            $smallPath     = self::OUT_DIR . '/' . $smallFilename;
            $smallOk       = self::createSmallVersion($filepath, $smallPath, $transparent);

            return [
                'url'       => '/uploads/covers/' . $filename,
                'url_small' => $smallOk ? '/uploads/covers/' . $smallFilename : '/uploads/covers/' . $filename,
            ];
        } catch (\Throwable $e) { error_log('[AiCoverGen] storeBinary: ' . $e->getMessage()); return null; }
    }

    private static function createSmallVersion(string $srcPath, string $dstPath, bool $transparent): bool
    {
        if (!function_exists('imagecreatetruecolor')) return false;
        try {
            $info = @getimagesize($srcPath);
            if (!$info) return false;
            [$w, $h, $imgType] = $info;
            $src = match ($imgType) {
                IMAGETYPE_PNG  => @imagecreatefrompng($srcPath),
                IMAGETYPE_JPEG => @imagecreatefromjpeg($srcPath),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
                default        => false,
            };
            if (!$src) return false;

            $sz = self::SMALL_SIZE;
            $dst = imagecreatetruecolor($sz, $sz);
            if ($transparent) {
                imagealphablending($dst, false); imagesavealpha($dst, true);
                imagefilledrectangle($dst, 0, 0, $sz, $sz, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            }
            $sqSize = min($w, $h);
            imagecopyresampled($dst, $src, 0, 0, (int)(($w-$sqSize)/2), (int)(($h-$sqSize)/2), $sz, $sz, $sqSize, $sqSize);
            $ok = $transparent ? imagepng($dst, $dstPath, 6) : imagejpeg($dst, $dstPath, 88);
            imagedestroy($src); imagedestroy($dst);
            return $ok && file_exists($dstPath);
        } catch (\Throwable $e) { return false; }
    }

    private static function curlPost(string $url, array $payload, array $headers, int $timeout = 60): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) { error_log('[AiCoverGen] cURL: ' . $err); return null; }
        return $body;
    }
}

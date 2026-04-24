<?php
/**
 * glulando.de — AI Cover Generator Service v3.0
 * v3.0: PRIMARY: Gemini 2.5 Flash Image (schnell, gut, $0.03)
 *       FALLBACK 1: gpt-image-1 (identisch zu ChatGPT-Bildgenerator, $0.07)
 *       FALLBACK 2: Flux Dev via fal.ai
 *       Beide Primary-Models liefern perfekten Text + passende Grafiken.
 * v2.1: Recraft v3 (entfernt — liefert schlechten Text)
 * v2.0: + Transparenz + Klein-Version
 */

namespace Glulando\Services;

class AiCoverGeneratorService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/covers';
    private const FLUX_MODEL = 'fal-ai/flux/dev';
    private const REMBG      = 'fal-ai/birefnet';
    private const SMALL_SIZE = 400;

    private static array $styles = [
        'modern_tech'  => ['label'=>'Modern Tech',
            'scene'=>'futuristic tech office with glowing blue network nodes, holographic dashboards',
            'colors'=>'dark navy blue with glowing cyan accents and metallic silver'],
        'elegant'      => ['label'=>'Elegant & Luxus',
            'scene'=>'minimalistic luxury dark studio with warm spotlight, subtle gold particles',
            'colors'=>'deep black with rich gold and champagne accents'],
        'minimal'      => ['label'=>'Minimal Clean',
            'scene'=>'pure clean white minimalist studio, subtle soft shadows',
            'colors'=>'white box with a single strong accent color'],
        'dark_premium' => ['label'=>'Dunkel & Premium',
            'scene'=>'dramatic dark moody backdrop with subtle smoke',
            'colors'=>'matte black with glowing neon purple and pink accents'],
        'vibrant'      => ['label'=>'Vibrant & Playful',
            'scene'=>'energetic colorful studio with vibrant gradient background',
            'colors'=>'vibrant multi-color bold energetic design'],
        'nature'       => ['label'=>'Natur & Wellness',
            'scene'=>'natural outdoor scene with soft daylight, green plants',
            'colors'=>'earthy green and warm beige with natural textures'],
        'fitness'      => ['label'=>'Fitness & Sport',
            'scene'=>'modern gym with training equipment blurred in background',
            'colors'=>'bold red and orange with metallic black accents'],
    ];

    public static function styles(): array
    {
        $out = [];
        foreach (self::$styles as $id => $s) $out[] = ['id'=>$id, 'label'=>$s['label']];
        return $out;
    }

    public static function generate(int $webappId, string $title, string $description = '',
                                    string $style = 'modern_tech', string $extraPrompt = '',
                                    bool $transparent = false): array
    {
        if (!is_dir(self::OUT_DIR)) {
            if (!@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                return ['success'=>false, 'error'=>'Cover-Verzeichnis konnte nicht erstellt werden.'];
            }
        }

        $title = self::cleanTitle($title);
        $description = self::cleanTitle($description);

        $keys   = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt($title, $description, $style, $extraPrompt, $transparent);

        $imageData = null; $ext = 'png';

        // 1) Gemini 2.5 Flash Image — PRIMARY
        if (!empty($keys->gemini_api_key)) {
            $imageData = self::callGemini($keys->gemini_api_key, $prompt);
            if ($imageData) error_log('[AiCoverGen] Gemini OK');
        }

        // 2) gpt-image-1 — FALLBACK 1 (premium, identisch zu ChatGPT)
        if (!$imageData && !empty($keys->openai_api_key)) {
            error_log('[AiCoverGen] Gemini failed, trying gpt-image-1');
            $imageData = self::callGptImage($keys->openai_api_key, $prompt);
        }

        // 3) Flux Dev — LAST FALLBACK (einfache Covers ohne Text)
        if (!$imageData && !empty($keys->fal_api_key)) {
            error_log('[AiCoverGen] gpt-image-1 failed, trying Flux Dev');
            $fluxUrl = self::callFlux($keys->fal_api_key, $prompt);
            if ($fluxUrl) {
                $imageData = self::downloadBinary($fluxUrl);
                if (str_contains((string)$fluxUrl, '.jpg') || str_contains((string)$fluxUrl, '.jpeg')) $ext = 'jpg';
            }
        }

        if (!$imageData) {
            return ['success'=>false, 'error'=>'Keine KI-Bild-API verfuegbar. Pruefe Gemini/OpenAI/fal.ai Keys in Integrationen.'];
        }

        // Transparenz via birefnet — braucht eine URL, also erst speichern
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

        return [
            'success'     => true,
            'url'         => $paths['url'],
            'url_small'   => $paths['url_small'],
            'transparent' => $transparent,
        ];
    }

    private static function cleanTitle(string $s): string
    {
        $s = preg_replace('/[-_]+/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    private static function buildPrompt(string $title, string $desc, string $style, string $extra, bool $transparent): string
    {
        $s = self::$styles[$style] ?? self::$styles['modern_tech'];
        $t = self::escapeForPrompt(mb_substr($title, 0, 80));
        $d = self::escapeForPrompt(mb_substr($desc, 0, 120));

        if ($transparent) {
            $p = "A premium 3D product software box mockup, isolated on a pure solid plain white background (no environment, no shadow spill). "
               . "The box front prominently displays the exact title text: \"{$t}\" in large bold modern sans-serif typography, centered, perfectly spelled, crystal clear and sharp. ";
        } else {
            $p = "A premium 3D product software box mockup, professional product photography. "
               . "The box stands on a glossy reflective surface with cinematic lighting. "
               . "The box front prominently displays the exact title text: \"{$t}\" in large bold modern sans-serif typography, centered, perfectly spelled, crystal clear and sharp. "
               . "Background: {$s['scene']}, soft depth of field. ";
        }

        if ($d) $p .= "Below the title, a smaller subtitle line reads exactly: \"{$d}\" in clean readable type. ";
        $p .= "Box design colors: {$s['colors']}. ";
        $p .= "Include a small minimalist thematic icon or graphic element on the box cover that visually represents the course topic. ";
        $p .= "Style: photorealistic, premium packaging design, ultra-sharp focus on the readable typography, studio commercial photography, 8K. ";
        if ($extra) $p .= "Extra details: " . self::escapeForPrompt(mb_substr($extra, 0, 300)) . ". ";
        $p .= "CRITICAL: Text must be rendered with perfect spelling, exactly as written above. No gibberish, no fake letters, no misspellings.";
        return $p;
    }

    private static function escapeForPrompt(string $s): string
    {
        return trim(str_replace(['"', "\n", "\r"], [' ', ' ', ' '], $s));
    }

    /** Gemini 2.5 Flash Image — "Nano Banana", exzellent fuer Text + Grafiken */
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

    /** OpenAI gpt-image-1 — dasselbe Model wie im ChatGPT-Bildgenerator */
    private static function callGptImage(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model'   => 'gpt-image-1',
            'prompt'  => $prompt,
            'size'    => '1024x1024',
            'quality' => 'medium',
            'n'       => 1,
        ], ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 180);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $b64 = $data['data'][0]['b64_json'] ?? null;
        if ($b64) return base64_decode($b64);

        // Fallback DALL-E 3 mit URL-Response (kompatibel)
        if (!empty($data['data'][0]['url'])) {
            return self::downloadBinary($data['data'][0]['url']);
        }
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

    /** @return array{url:string,url_small:string}|null */
    private static function storeBinary(string $binary, string $title, bool $transparent, string $ext = 'png'): ?array
    {
        try {
            if ($transparent) $ext = 'png';
            $base     = 'ai_' . substr(md5($title . microtime(true)), 0, 16);
            $filename = $base . '.' . $ext;
            $filepath = self::OUT_DIR . '/' . $filename;
            if (file_put_contents($filepath, $binary) === false) {
                error_log('[AiCoverGen] Schreibfehler: ' . $filepath); return null;
            }

            $smallFilename = $base . '_sm.' . ($transparent ? 'png' : 'jpg');
            $smallPath     = self::OUT_DIR . '/' . $smallFilename;
            $smallOk       = self::createSmallVersion($filepath, $smallPath, $transparent);

            return [
                'url'       => '/uploads/covers/' . $filename,
                'url_small' => $smallOk ? '/uploads/covers/' . $smallFilename : '/uploads/covers/' . $filename,
            ];
        } catch (\Throwable $e) {
            error_log('[AiCoverGen] storeBinary Exception: ' . $e->getMessage());
            return null;
        }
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

            $sz  = self::SMALL_SIZE;
            $dst = imagecreatetruecolor($sz, $sz);
            if ($transparent) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $sz, $sz, $trans);
            }

            $sqSize = min($w, $h);
            $srcX   = (int)(($w - $sqSize) / 2);
            $srcY   = (int)(($h - $sqSize) / 2);
            imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $sz, $sz, $sqSize, $sqSize);

            $ok = $transparent ? imagepng($dst, $dstPath, 6) : imagejpeg($dst, $dstPath, 88);
            imagedestroy($src); imagedestroy($dst);
            return $ok && file_exists($dstPath);
        } catch (\Throwable $e) {
            error_log('[AiCoverGen] Small-Version Fehler: ' . $e->getMessage());
            return false;
        }
    }

    private static function curlPost(string $url, array $payload, array $headers, int $timeout = 60): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) { error_log('[AiCoverGen] cURL: ' . $err); return null; }
        return $body;
    }
}

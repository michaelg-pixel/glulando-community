<?php
/**
 * glulando.de — AI Cover Generator Service v2.0
 * v2.0: + Transparenter Hintergrund (fal.ai birefnet)
 *       + Klein-Version 400x400 fuer Digistore-Thumbnail
 * v1.0: fal.ai Flux + DALL-E 3 Fallback
 */

namespace Glulando\Services;

class AiCoverGeneratorService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/covers';
    private const MODEL      = 'fal-ai/flux/dev';
    private const REMBG      = 'fal-ai/birefnet';
    private const SIZE       = 'landscape_4_3';
    private const SMALL_SIZE = 400;

    private static array $styles = [
        'modern_tech' => ['label'=>'Modern Tech',
            'scene'=>'futuristic tech office environment with glowing blue network nodes, holographic dashboards, circuit patterns in the blurred background',
            'light'=>'soft cyan and blue cinematic lighting, glowing accent highlights',
            'colors'=>'dark navy blue and glowing cyan box with metallic silver accents'],
        'elegant' => ['label'=>'Elegant & Luxus',
            'scene'=>'minimalistic luxury studio with warm spotlight, premium dark backdrop, subtle gold particles',
            'light'=>'soft warm directional studio lighting, gentle shadows',
            'colors'=>'deep black and rich gold box with champagne accents'],
        'minimal' => ['label'=>'Minimal Clean',
            'scene'=>'pure clean white minimalist studio background, subtle soft shadows, modern understated',
            'light'=>'bright even soft studio lighting',
            'colors'=>'white box with a single strong accent color, modern typography'],
        'dark_premium' => ['label'=>'Dunkel & Premium',
            'scene'=>'dramatic dark moody backdrop with subtle smoke, high-end product photography set',
            'light'=>'dramatic spotlight from above, strong rim light, deep shadows',
            'colors'=>'matte black box with glowing neon purple and pink accents'],
        'vibrant' => ['label'=>'Vibrant & Playful',
            'scene'=>'energetic colorful studio with vibrant gradient background, creative splash of color',
            'light'=>'bright cheerful lighting, saturated colors',
            'colors'=>'vibrant multi-color box with bold energetic design'],
        'nature' => ['label'=>'Natur & Wellness',
            'scene'=>'natural outdoor scene with soft daylight, green plants, organic wooden surface',
            'light'=>'warm natural daylight, golden hour',
            'colors'=>'earthy green and warm beige box with natural textures'],
        'fitness' => ['label'=>'Fitness & Sport',
            'scene'=>'modern gym environment with dumbbells and training equipment blurred in background',
            'light'=>'high-energy dramatic lighting, dynamic shadows',
            'colors'=>'bold red and orange box with metallic black accents'],
    ];

    public static function styles(): array
    {
        $out = [];
        foreach (self::$styles as $id => $s) $out[] = ['id'=>$id, 'label'=>$s['label']];
        return $out;
    }

    /**
     * @return array{success:bool,url?:string,url_small?:string,transparent?:bool,error?:string}
     */
    public static function generate(int $webappId, string $title, string $description = '',
                                    string $style = 'modern_tech', string $extraPrompt = '',
                                    bool $transparent = false): array
    {
        if (!is_dir(self::OUT_DIR)) {
            if (!@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                return ['success'=>false, 'error'=>'Cover-Verzeichnis konnte nicht erstellt werden.'];
            }
        }

        $keys = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt($title, $description, $style, $extraPrompt, $transparent);

        $imageUrl = null;
        if (!empty($keys->fal_api_key)) {
            $imageUrl = self::callFal($keys->fal_api_key, $prompt);
            // Optional: Background entfernen fuer echte Transparenz
            if ($imageUrl && $transparent) {
                $bgRemoved = self::callRemBg($keys->fal_api_key, $imageUrl);
                if ($bgRemoved) $imageUrl = $bgRemoved;
            }
        }

        // Fallback: DALL-E (keine Transparenz-Unterstuetzung)
        if (!$imageUrl && !empty($keys->openai_api_key)) {
            $imageUrl = self::callDalle($keys->openai_api_key, $prompt);
        }

        if (!$imageUrl) {
            return ['success'=>false, 'error'=>'Keine KI-Bild-API verfuegbar (fal.ai oder OpenAI Key unter SuperAdmin → Integrationen eintragen).'];
        }

        $paths = self::downloadAndStore($imageUrl, $title, $transparent);
        if (!$paths) {
            return ['success'=>false, 'error'=>'Download/Speichern fehlgeschlagen.'];
        }

        return [
            'success'     => true,
            'url'         => $paths['url'],
            'url_small'   => $paths['url_small'],
            'transparent' => $transparent,
        ];
    }

    private static function buildPrompt(string $title, string $desc, string $style, string $extra, bool $transparent): string
    {
        $s = self::$styles[$style] ?? self::$styles['modern_tech'];
        $t = self::escapeForPrompt(mb_substr($title, 0, 60));
        $d = self::escapeForPrompt(mb_substr($desc, 0, 120));

        if ($transparent) {
            // Fuer Transparenz: einfarbiger Hintergrund, den rembg zuverlaessig entfernen kann
            $p = "Professional 3D product box mockup, cinematic hyper-realistic render. "
               . "A premium software course product box stands upright, isolated on a pure solid plain white background with no environment, no floor, no shadow spill. "
               . "The box front prominently displays the main title \"{$t}\" in large bold modern typography, centered and highly legible. ";
            if ($d) $p .= "Below the title a smaller subtitle reads \"{$d}\". ";
            $p .= "Box design: {$s['colors']}. Ultra-sharp focus, 8K quality, studio product photography. ";
        } else {
            $p = "Professional 3D product box mockup photography, cinematic hyper-realistic render, "
               . "commercial marketing visual. A premium software course product box stands upright on a glossy reflective surface. "
               . "The box front prominently displays the main title \"{$t}\" in large bold modern typography, centered and highly legible. ";
            if ($d) $p .= "Below the title a smaller subtitle reads \"{$d}\". ";
            $p .= "Box design: {$s['colors']}. "
                . "Environment: {$s['scene']}. "
                . "Lighting: {$s['light']}. "
                . "Soft depth of field blurred background, subtle reflections, premium packaging design, "
                . "ultra-sharp focus on the box, 8K quality, photorealistic, studio product photography. ";
        }

        if ($extra) $p .= "Additional details: " . self::escapeForPrompt(mb_substr($extra, 0, 300)) . ". ";
        $p .= "No watermarks, no logos of real brands, no distorted text.";
        return $p;
    }

    private static function escapeForPrompt(string $s): string
    {
        return trim(str_replace(['"', "\n", "\r"], [' ', ' ', ' '], $s));
    }

    private static function callFal(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::MODEL, [
            'prompt' => $prompt, 'image_size' => self::SIZE, 'num_images' => 1,
            'num_inference_steps' => 28, 'guidance_scale' => 3.5, 'enable_safety_checker' => true,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 90);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
        error_log('[AiCoverGen] fal.ai Fehler: ' . substr($body, 0, 300));
        return null;
    }

    /** fal.ai birefnet: Background Removal → transparentes PNG */
    private static function callRemBg(string $key, string $imageUrl): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::REMBG, [
            'image_url' => $imageUrl,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 60);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['image']['url']))  return $data['image']['url'];
        if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
        error_log('[AiCoverGen] birefnet Fehler: ' . substr($body, 0, 300));
        return null;
    }

    private static function callDalle(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model' => 'dall-e-3', 'prompt' => $prompt, 'n' => 1, 'size' => '1792x1024', 'quality' => 'hd',
        ], ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 90);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['data'][0]['url'])) return $data['data'][0]['url'];
        error_log('[AiCoverGen] DALL-E Fehler: ' . substr($body, 0, 300));
        return null;
    }

    /** @return array{url:string,url_small:string}|null */
    private static function downloadAndStore(string $url, string $title, bool $transparent): ?array
    {
        try {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
                CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            ]);
            $data = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);

            if ($code !== 200 || empty($data)) {
                error_log('[AiCoverGen] Download fehlgeschlagen: HTTP ' . $code); return null;
            }

            // Bei transparent IMMER PNG (sonst verliert Alpha-Channel)
            $ext = $transparent ? 'png' : (match (true) {
                str_contains((string)$type, 'png')  => 'png',
                str_contains((string)$type, 'webp') => 'webp',
                default                              => 'jpg',
            });

            $base      = 'ai_' . substr(md5($title . microtime(true)), 0, 16);
            $filename  = $base . '.' . $ext;
            $filepath  = self::OUT_DIR . '/' . $filename;
            if (file_put_contents($filepath, $data) === false) {
                error_log('[AiCoverGen] Schreibfehler: ' . $filepath); return null;
            }

            // Klein-Version 400x400 (center-cropped) fuer Digistore-Thumbnail
            $smallFilename = $base . '_sm.' . ($transparent ? 'png' : 'jpg');
            $smallPath     = self::OUT_DIR . '/' . $smallFilename;
            $smallOk       = self::createSmallVersion($filepath, $smallPath, $transparent);

            return [
                'url'       => '/uploads/covers/' . $filename,
                'url_small' => $smallOk ? '/uploads/covers/' . $smallFilename : '/uploads/covers/' . $filename,
            ];
        } catch (\Throwable $e) {
            error_log('[AiCoverGen] Exception: ' . $e->getMessage());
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

            $sz = self::SMALL_SIZE;
            $dst = imagecreatetruecolor($sz, $sz);
            if ($transparent) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $sz, $sz, $trans);
            }

            // Center-Crop zu Quadrat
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

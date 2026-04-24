<?php
/**
 * glulando.de — AI Cover Generator Service v2.1
 * v2.1: PRIMARY: Recraft v3 (state-of-the-art fuer lesbare Typografie)
 *       Flux Dev nur noch als Fallback. Titel-Cleanup (Bindestriche -> Leerzeichen).
 * v2.0: + Transparenter Hintergrund + Klein-Version 400x400
 * v1.0: fal.ai Flux + DALL-E 3 Fallback
 */

namespace Glulando\Services;

class AiCoverGeneratorService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/covers';
    private const MODEL_TEXT = 'fal-ai/recraft-v3/text-to-image';  // Beste Text-Qualitaet
    private const MODEL_FLUX = 'fal-ai/flux/dev';                   // Fallback
    private const REMBG      = 'fal-ai/birefnet';
    private const SIZE       = 'square_hd';       // 1536x1536 — ideal fuer Covers + 400x400 Thumbs
    private const SMALL_SIZE = 400;

    private static array $styles = [
        'modern_tech'  => ['label'=>'Modern Tech',
            'scene'=>'futuristic tech office with glowing blue network nodes, holographic dashboards',
            'colors'=>'dark navy blue and glowing cyan box with metallic silver accents'],
        'elegant'      => ['label'=>'Elegant & Luxus',
            'scene'=>'minimalistic luxury dark studio with warm spotlight, subtle gold particles',
            'colors'=>'deep black and rich gold box with champagne accents'],
        'minimal'      => ['label'=>'Minimal Clean',
            'scene'=>'pure clean white minimalist studio background, subtle soft shadows',
            'colors'=>'white box with a single strong accent color, modern typography'],
        'dark_premium' => ['label'=>'Dunkel & Premium',
            'scene'=>'dramatic dark moody backdrop with subtle smoke, high-end product photography set',
            'colors'=>'matte black box with glowing neon purple and pink accents'],
        'vibrant'      => ['label'=>'Vibrant & Playful',
            'scene'=>'energetic colorful studio with vibrant gradient background',
            'colors'=>'vibrant multi-color box with bold energetic design'],
        'nature'       => ['label'=>'Natur & Wellness',
            'scene'=>'natural outdoor scene with soft daylight, green plants, organic wooden surface',
            'colors'=>'earthy green and warm beige box with natural textures'],
        'fitness'      => ['label'=>'Fitness & Sport',
            'scene'=>'modern gym with dumbbells and training equipment blurred in background',
            'colors'=>'bold red and orange box with metallic black accents'],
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

        // Titel cleanen — Bindestriche/Unterstriche zu Leerzeichen, damit KI's lesen
        $title = self::cleanTitle($title);
        $description = self::cleanTitle($description);

        $keys   = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt($title, $description, $style, $extraPrompt, $transparent);

        $imageUrl = null;

        // 1) Recraft v3 — PRIMARY (beste Text-Rendering-Qualitaet)
        if (!empty($keys->fal_api_key)) {
            $imageUrl = self::callRecraft($keys->fal_api_key, $prompt);
        }

        // 2) Flux Dev — Fallback (wenn Recraft failt)
        if (!$imageUrl && !empty($keys->fal_api_key)) {
            error_log('[AiCoverGen] Recraft failed, trying Flux Dev');
            $imageUrl = self::callFlux($keys->fal_api_key, $prompt);
        }

        // 3) DALL-E 3 — Last Fallback
        if (!$imageUrl && !empty($keys->openai_api_key)) {
            $imageUrl = self::callDalle($keys->openai_api_key, $prompt);
        }

        // Transparenz via birefnet (nur wenn erfolgreich generiert)
        if ($imageUrl && $transparent && !empty($keys->fal_api_key)) {
            $bgRemoved = self::callRemBg($keys->fal_api_key, $imageUrl);
            if ($bgRemoved) $imageUrl = $bgRemoved;
        }

        if (!$imageUrl) {
            return ['success'=>false, 'error'=>'Keine KI-Bild-API verfuegbar (fal.ai oder OpenAI Key unter SuperAdmin → Integrationen eintragen).'];
        }

        $paths = self::downloadAndStore($imageUrl, $title, $transparent);
        if (!$paths) return ['success'=>false, 'error'=>'Download/Speichern fehlgeschlagen.'];

        return [
            'success'     => true,
            'url'         => $paths['url'],
            'url_small'   => $paths['url_small'],
            'transparent' => $transparent,
        ];
    }

    private static function cleanTitle(string $s): string
    {
        // Bindestriche und Unterstriche zu Leerzeichen, doppelte Leerzeichen zusammenfassen
        $s = preg_replace('/[-_]+/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    private static function buildPrompt(string $title, string $desc, string $style, string $extra, bool $transparent): string
    {
        $s = self::$styles[$style] ?? self::$styles['modern_tech'];
        $t = self::escapeForPrompt(mb_substr($title, 0, 80));
        $d = self::escapeForPrompt(mb_substr($desc, 0, 120));

        // Bei kurzen Titeln Grossbuchstaben, bei langen normale Schreibweise
        $titleFormatted = mb_strlen($t) <= 20 ? mb_strtoupper($t) : $t;

        if ($transparent) {
            $p = "A premium 3D product box mockup, isolated on pure solid plain white background with no environment, no floor, no shadows. "
               . "The box front displays the text \"{$titleFormatted}\" in large bold sans-serif typography, perfectly legible, sharp and crisp, centered on the box. ";
            if ($d) $p .= "Below the main title, a smaller subtitle line reads \"{$d}\" in clean readable type. ";
            $p .= "Box colors: {$s['colors']}. Photorealistic product rendering, high quality, studio lighting, 8K. ";
        } else {
            $p = "A premium 3D product box mockup, commercial product photography. The box stands on a glossy reflective surface. "
               . "The box front displays the text \"{$titleFormatted}\" in large bold sans-serif typography, perfectly legible, sharp and crisp, centered on the box. ";
            if ($d) $p .= "Below the main title, a smaller subtitle line reads \"{$d}\" in clean readable type. ";
            $p .= "Box colors: {$s['colors']}. "
                . "Background: {$s['scene']}, blurred depth of field. "
                . "Cinematic studio lighting, premium packaging design, photorealistic, ultra-sharp focus on the box typography, 8K. ";
        }

        if ($extra) $p .= "Additional details: " . self::escapeForPrompt(mb_substr($extra, 0, 300)) . ". ";
        $p .= "Text must be spelled correctly and clearly readable. No gibberish text, no fake letters.";
        return $p;
    }

    private static function escapeForPrompt(string $s): string
    {
        return trim(str_replace(['"', "\n", "\r"], [' ', ' ', ' '], $s));
    }

    /** Recraft v3 — spezialisiert auf Typografie/Logo-Design */
    private static function callRecraft(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::MODEL_TEXT, [
            'prompt'     => $prompt,
            'image_size' => self::SIZE,
            'style'      => 'realistic_image',
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 120);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
        error_log('[AiCoverGen] Recraft Fehler: ' . substr($body, 0, 300));
        return null;
    }

    private static function callFlux(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::MODEL_FLUX, [
            'prompt' => $prompt, 'image_size' => 'square_hd', 'num_images' => 1,
            'num_inference_steps' => 40, 'guidance_scale' => 5.5, 'enable_safety_checker' => true,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 120);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
        error_log('[AiCoverGen] Flux Fehler: ' . substr($body, 0, 300));
        return null;
    }

    private static function callRemBg(string $key, string $imageUrl): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::REMBG, [
            'image_url' => $imageUrl,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 60);

        if ($body === null) return null;
        $data = json_decode($body, true);
        if (!empty($data['image']['url']))   return $data['image']['url'];
        if (!empty($data['images'][0]['url'])) return $data['images'][0]['url'];
        error_log('[AiCoverGen] birefnet Fehler: ' . substr($body, 0, 300));
        return null;
    }

    private static function callDalle(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model' => 'dall-e-3', 'prompt' => $prompt, 'n' => 1, 'size' => '1024x1024', 'quality' => 'hd',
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

            $ext = $transparent ? 'png' : (match (true) {
                str_contains((string)$type, 'png')  => 'png',
                str_contains((string)$type, 'webp') => 'webp',
                default                              => 'jpg',
            });

            $base     = 'ai_' . substr(md5($title . microtime(true)), 0, 16);
            $filename = $base . '.' . $ext;
            $filepath = self::OUT_DIR . '/' . $filename;
            if (file_put_contents($filepath, $data) === false) {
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

<?php
/**
 * glulando.de — WP-Plugin Cover Service v1.1 (20.05.2026)
 *
 * Generiert KI-3D-Produktcover fuer WordPress-Plugins im Hochformat.
 * v1.1: HELLER Style (clean & modern) + TRANSPARENTER Hintergrund (via fal.ai birefnet).
 *       DS24-Variante als PNG (statt JPG) damit Transparenz erhalten bleibt.
 *
 *  - Format: 768x1024 (3:4 Hochformat) — passt in DS24-Produktbox-Limits.
 *  - Hintergrund: transparent (via fal.ai birefnet background removal).
 *  - Style: hell, clean, premium — keine dunkle moody Atmosphaere mehr.
 *  - Provider: fal.ai Flux (primaer, ~10-20s), Gemini Imagen (fallback),
 *              OpenAI gpt-image-1 (letzter Fallback)
 *  - Nutzt AiKeyResolver mit webapp_id=1 (Platform-Keys)
 *  - set_time_limit(180) wegen langer KI-Generierungszeit
 *
 * Output:
 *  - /uploads/wp-plugin-covers/{slug}_full.png       (768x1024 transparent PNG)
 *  - /uploads/wp-plugin-covers/{slug}_ds24.png       (500x667 transparent PNG fuer DS24)
 */

namespace Glulando\Services;

class WpPluginCoverService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/wp-plugin-covers';
    private const FLUX_MODEL = 'fal-ai/flux/dev';
    private const REMBG      = 'fal-ai/birefnet';
    private const DS24_W = 500;
    private const DS24_H = 667;

    /**
     * Generiert ein Hochformat-Cover mit transparentem Hintergrund.
     *
     * @return array{success:bool, url?:string, url_ds24?:string, error?:string}
     */
    public static function generate(string $slug, string $name, string $description = ''): array
    {
        @set_time_limit(180);

        if (!is_dir(self::OUT_DIR)) {
            if (!@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                return ['success' => false, 'error' => 'Verzeichnis konnte nicht erstellt werden'];
            }
        }

        $keys   = AiKeyResolver::resolve(1);
        $prompt = self::buildPrompt($name, $description);

        $imageData = null;

        // 1) fal.ai Flux (primaer, Portrait 3:4, weisser Hintergrund fuer rembg)
        if (!empty($keys->fal_api_key)) {
            $url = self::callFlux($keys->fal_api_key, $prompt);
            if ($url) {
                $imageData = self::downloadBinary($url);
                if ($imageData) error_log('[WpPluginCover] fal.ai OK');
            }
        }

        // 2) Gemini (fallback)
        if (!$imageData && !empty($keys->gemini_api_key)) {
            $imageData = self::callGemini($keys->gemini_api_key, $prompt);
            if ($imageData) error_log('[WpPluginCover] Gemini OK');
        }

        // 3) OpenAI gpt-image-1 (letzter Fallback)
        if (!$imageData && !empty($keys->openai_api_key)) {
            $imageData = self::callGptImage($keys->openai_api_key, $prompt);
            if ($imageData) error_log('[WpPluginCover] gpt-image-1 OK');
        }

        if (!$imageData) {
            return ['success' => false, 'error' => 'Keine KI-Bild-API verfuegbar. Pruefe fal.ai/Gemini/OpenAI Keys in community.glulando.de Integrations.'];
        }

        // Speichern (zwischendurch fuer rembg-Upload)
        $sanitized = preg_replace('/[^a-z0-9\-]/i', '', $slug) ?: 'plugin';
        $base      = $sanitized . '_' . substr(md5(microtime(true)), 0, 8);
        $tmpPath   = self::OUT_DIR . '/' . $base . '_orig.png';

        if (file_put_contents($tmpPath, $imageData) === false) {
            return ['success' => false, 'error' => 'Speichern fehlgeschlagen'];
        }

        // Background Removal via fal.ai birefnet (nur wenn fal-Key vorhanden)
        $fullPath = self::OUT_DIR . '/' . $base . '_full.png';
        $ds24Path = self::OUT_DIR . '/' . $base . '_ds24.png';

        if (!empty($keys->fal_api_key)) {
            $tmpUrl = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . '/uploads/wp-plugin-covers/' . $base . '_orig.png';
            $transparentUrl = self::callRemBg($keys->fal_api_key, $tmpUrl);
            if ($transparentUrl) {
                $transparentData = self::downloadBinary($transparentUrl);
                if ($transparentData) {
                    file_put_contents($fullPath, $transparentData);
                    error_log('[WpPluginCover] Background removed (transparent)');
                }
            }
        }

        // Falls rembg nicht funktionierte: Original verwenden
        if (!file_exists($fullPath)) {
            @rename($tmpPath, $fullPath);
        } else {
            @unlink($tmpPath); // Original aufraeumen
        }

        // DS24-Version (500x667 PNG mit Transparenz)
        self::createDs24Version($fullPath, $ds24Path);

        return [
            'success'  => true,
            'url'      => '/uploads/wp-plugin-covers/' . $base . '_full.png',
            'url_ds24' => file_exists($ds24Path)
                ? '/uploads/wp-plugin-covers/' . $base . '_ds24.png'
                : '/uploads/wp-plugin-covers/' . $base . '_full.png',
        ];
    }

    /**
     * Heller, freundlicher Style — sauberer weisser Hintergrund fuer Background-Removal.
     */
    private static function buildPrompt(string $name, string $desc): string
    {
        $n = trim(str_replace(['"', "\n", "\r"], ' ', $name));
        $d = trim(str_replace(['"', "\n", "\r"], ' ', $desc));
        $n = mb_substr($n, 0, 80);
        $d = mb_substr($d, 0, 120);

        $p  = "A premium 3D software product box mockup in VERTICAL PORTRAIT orientation (3:4 aspect ratio), ";
        $p .= "professional commercial product photography for a WordPress plugin. ";
        $p .= "IMPORTANT: The box stands isolated on a pure plain solid WHITE background — no environment, no floor, no scenery, no shadows on background. ";
        $p .= "Just the product box centered on pure white. ";
        $p .= "Lighting: bright clean even soft studio lighting, soft natural shadow only directly beneath the box. ";
        $p .= "Box design: modern clean look with crisp white or soft cream base, with one bold vibrant accent color (electric blue, coral, or mint green), premium glossy finish. ";
        $p .= "The box front cover prominently displays the exact title text: \"{$n}\" ";
        $p .= "in large bold modern sans-serif typography, perfectly spelled, crystal clear and tack sharp, centered in upper third. ";
        if ($d !== '') {
            $p .= "A smaller subtitle line below reads exactly: \"{$d}\" in clean readable secondary type. ";
        }
        $p .= "Subtle WordPress-themed graphic elements: clean minimalist icons, a small 'W' mark or stylized code brackets, integrated tastefully on the lower half. ";
        $p .= "Design quality: award-winning premium tech product packaging, clean editorial layout, generous whitespace, magazine-cover quality. ";
        $p .= "Premium material finishes: subtle embossed textures, refined spot UV highlights. ";
        $p .= "TONE: BRIGHT, LIGHT, LUMINOUS, AIRY, FRIENDLY, MODERN. Avoid dark moody tones, avoid heavy shadows, avoid black backgrounds, avoid cinematic darkness. ";
        $p .= "Photorealistic 8K rendering, ultra-sharp focus on readable typography. ";
        $p .= "CRITICAL: (1) All visible text with perfect spelling. (2) Vertical PORTRAIT orientation, taller than wide. ";
        $p .= "(3) Pure white background only — this image will have its background removed. ";
        $p .= "(4) No watermarks, no fictional brand logos, no distorted elements.";
        return $p;
    }

    /** fal.ai Flux Dev mit Portrait 3:4 */
    private static function callFlux(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::FLUX_MODEL, [
            'prompt' => $prompt,
            'image_size' => 'portrait_4_3',
            'num_images' => 1,
            'num_inference_steps' => 40,
            'guidance_scale' => 5.5,
            'enable_safety_checker' => true,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 120);

        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['images'][0]['url'] ?? null;
    }

    /** Gemini mit Aspect-Ratio 3:4 */
    private static function callGemini(string $key, string $prompt): ?string
    {
        $url  = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-image-preview:generateContent?key=' . urlencode($key);
        $body = self::curlPost($url, [
            'contents' => [['parts' => [['text' => $prompt . ' Generate in vertical PORTRAIT aspect ratio 3:4.']]]],
        ], ['Content-Type: application/json'], 120);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        foreach ($parts as $part) {
            $b64 = $part['inline_data']['data'] ?? $part['inlineData']['data'] ?? null;
            if ($b64) return base64_decode($b64);
        }
        error_log('[WpPluginCover] Gemini error: ' . substr($body, 0, 300));
        return null;
    }

    /** OpenAI gpt-image-1 mit 1024x1536 Portrait */
    private static function callGptImage(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model' => 'gpt-image-1',
            'prompt' => $prompt,
            'size' => '1024x1536',
            'quality' => 'high',
            'n' => 1,
        ], ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 180);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $b64 = $data['data'][0]['b64_json'] ?? null;
        if ($b64) return base64_decode($b64);
        if (!empty($data['data'][0]['url'])) return self::downloadBinary($data['data'][0]['url']);
        error_log('[WpPluginCover] gpt-image-1 error: ' . substr($body, 0, 300));
        return null;
    }

    /** Background Removal via fal.ai birefnet */
    private static function callRemBg(string $key, string $imageUrl): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::REMBG, [
            'image_url' => $imageUrl,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 60);

        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['image']['url']
            ?? $data['images'][0]['url']
            ?? null;
    }

    /** Erzeugt DS24-Version 500x667 als PNG mit Transparenz */
    private static function createDs24Version(string $srcPath, string $dstPath): bool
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

            // Target: 500x667 mit Alpha-Channel
            $dst = imagecreatetruecolor(self::DS24_W, self::DS24_H);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, self::DS24_W, self::DS24_H, $transparent);

            // Source zentriert resamplen ohne croppen (Letterbox-Logik)
            // Verhaeltnis-passend skalieren, sodass komplettes Cover sichtbar bleibt
            $srcRatio = $w / $h;
            $dstRatio = self::DS24_W / self::DS24_H;
            if ($srcRatio > $dstRatio) {
                // Source breiter — auf Breite skalieren, vertikal zentrieren
                $newW = self::DS24_W;
                $newH = (int)(self::DS24_W / $srcRatio);
                $dstX = 0;
                $dstY = (int)((self::DS24_H - $newH) / 2);
            } else {
                // Source hoeher — auf Hoehe skalieren, horizontal zentrieren
                $newH = self::DS24_H;
                $newW = (int)(self::DS24_H * $srcRatio);
                $dstX = (int)((self::DS24_W - $newW) / 2);
                $dstY = 0;
            }
            imagecopyresampled($dst, $src, $dstX, $dstY, 0, 0, $newW, $newH, $w, $h);

            $ok = imagepng($dst, $dstPath, 6);
            imagedestroy($src);
            imagedestroy($dst);
            return $ok && file_exists($dstPath);
        } catch (\Throwable $e) {
            error_log('[WpPluginCover] DS24-Resize fehlgeschlagen: ' . $e->getMessage());
            return false;
        }
    }

    private static function downloadBinary(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        ]);
        $data = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200 && !empty($data)) ? $data : null;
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
        if ($body === false) { error_log('[WpPluginCover] cURL: ' . $err); return null; }
        return $body;
    }
}

<?php
/**
 * glulando.de — WP-Plugin Cover Service v1.2 (12.06.2026)
 *
 * Generiert KI-3D-Produktcover fuer WordPress-Plugins (Online-Business-Nische).
 *
 * v1.2 (12.06.2026):
 *   - PROMPT ueberarbeitet: hochwertiger, business-spezifischer 3D-Box-Look
 *     (Online-Business / Marketing / SaaS-Anmutung) statt generischer Software-Box.
 *   - AUTO-CROP: nach Background-Removal werden transparente Raender entfernt
 *     (Bounding-Box der sichtbaren Pixel + kleiner Sicherheitsrand). Dadurch
 *     fuellt das Cover die Flaeche deutlich besser aus (kein leerer Platz mehr).
 *   - DS24-Version skaliert das gecroppte Bild und laesst nur minimalen Rand.
 *
 * v1.1: HELLER Style (clean & modern) + TRANSPARENTER Hintergrund (fal.ai birefnet).
 *
 *  - Format: 768x1024 (3:4 Hochformat) — passt in DS24-Produktbox-Limits.
 *  - Hintergrund: transparent (via fal.ai birefnet background removal).
 *  - Provider: fal.ai Flux (primaer), Gemini Imagen (fallback),
 *              OpenAI gpt-image-1 (letzter Fallback)
 *  - Nutzt AiKeyResolver mit webapp_id=1 (Platform-Keys)
 *
 * Output:
 *  - /uploads/wp-plugin-covers/{slug}_full.png       (transparent PNG, gecroppt)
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
    // Sicherheitsrand in Prozent der Bildkante, der nach dem Auto-Crop bleibt.
    private const CROP_PADDING_PCT = 0.03;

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

        // v1.2: Transparente Raender wegschneiden, damit die Box die Flaeche fuellt.
        // Nur sinnvoll wenn das Bild tatsaechlich Transparenz hat (rembg lief).
        self::autoCrop($fullPath);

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
     * v1.2: Business-spezifischer, hochwertiger 3D-Box-Prompt.
     * Sauberer weisser Hintergrund bleibt Pflicht (fuer Background-Removal),
     * aber die Box selbst ist groesser im Bild und premium-online-business-ig.
     */
    private static function buildPrompt(string $name, string $desc): string
    {
        $n = trim(str_replace(['"', "\n", "\r"], ' ', $name));
        $d = trim(str_replace(['"', "\n", "\r"], ' ', $desc));
        $n = mb_substr($n, 0, 80);
        $d = mb_substr($d, 0, 120);

        $p  = "A premium 3D software product box mockup, VERTICAL PORTRAIT orientation (3:4 aspect ratio), ";
        $p .= "high-end commercial product photography for a professional WordPress plugin in the online-business and digital-marketing space. ";
        // Box soll gross im Frame stehen -> weniger Leerraum nach Crop
        $p .= "COMPOSITION: the product box is LARGE and fills most of the frame, shot slightly from the front at a subtle three-quarter angle so the spine is barely visible, giving a confident premium 3D depth. ";
        $p .= "BACKGROUND: pure plain solid WHITE only — no environment, no floor, no props, no scenery, no background shadows. Just the box on clean white (background will be removed). ";
        $p .= "LIGHTING: bright, clean, even soft studio light; a soft contact shadow only directly beneath the box. ";
        // Designsprache: online-business / SaaS / conversion
        $p .= "BOX DESIGN: modern SaaS / digital-product aesthetic — clean white or soft cream base with ONE bold vibrant accent (electric blue, emerald, coral or violet), tasteful gradient panel, premium glossy soft-touch finish, subtle spot-UV highlights, refined embossed edges. ";
        $p .= "The front cover prominently shows the EXACT title text: \"{$n}\" ";
        $p .= "in large bold modern sans-serif typography, perfectly spelled, crystal clear and tack sharp, in the upper third. ";
        if ($d !== '') {
            $p .= "A smaller subtitle line below reads exactly: \"{$d}\" in clean readable secondary type. ";
        }
        // Business-Motive statt generischer Code-Brackets
        $p .= "GRAPHIC LANGUAGE: tasteful minimalist online-business motifs integrated on the lower half — a small upward growth arrow or rising bar chart, a subtle conversion/funnel icon or rocket, plus a small stylized WordPress 'W' mark. Keep it clean and uncluttered, lots of whitespace. ";
        $p .= "STYLE: award-winning premium tech packaging, editorial magazine-cover quality, trustworthy and conversion-focused, like a top digital product on a marketplace. ";
        $p .= "TONE: BRIGHT, LIGHT, LUMINOUS, AIRY, MODERN, PROFESSIONAL. Avoid dark moody tones, avoid heavy shadows, avoid black backgrounds, avoid cinematic darkness, avoid clutter. ";
        $p .= "Photorealistic 8K rendering, ultra-sharp focus on perfectly readable typography. ";
        $p .= "CRITICAL: (1) all visible text perfectly spelled. (2) VERTICAL PORTRAIT, taller than wide. ";
        $p .= "(3) pure white background only. (4) box fills the frame (minimal empty margin around it). ";
        $p .= "(5) no watermarks, no fictional brand logos, no distorted geometry.";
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

    /**
     * v1.2: Schneidet transparente Raender eines PNG weg (Bounding-Box der
     * sichtbaren Pixel) und ueberschreibt die Datei. Laesst einen kleinen
     * Sicherheitsrand (CROP_PADDING_PCT). Bei Fehlern bleibt die Datei
     * unveraendert (no-op), sodass nichts kaputt geht.
     */
    private static function autoCrop(string $path): void
    {
        if (!function_exists('imagecreatefrompng') || !file_exists($path)) return;
        try {
            $info = @getimagesize($path);
            // Nur PNG (mit moeglicher Transparenz) sinnvoll croppen
            if (!$info || ($info[2] ?? null) !== IMAGETYPE_PNG) return;

            $src = @imagecreatefrompng($path);
            if (!$src) return;

            $w = imagesx($src);
            $h = imagesy($src);
            if ($w < 4 || $h < 4) { imagedestroy($src); return; }

            // Alpha-Schwelle: alles mit Alpha < ~10% gilt als transparent.
            // GD-Alpha: 0 = voll deckend, 127 = voll transparent.
            $alphaThreshold = 115;

            $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;

            // Performance: max. ~600 Samples pro Achse statt jedes Pixel.
            $stepX = max(1, (int)floor($w / 600));
            $stepY = max(1, (int)floor($h / 600));

            for ($y = 0; $y < $h; $y += $stepY) {
                for ($x = 0; $x < $w; $x += $stepX) {
                    $rgba = imagecolorat($src, $x, $y);
                    $alpha = ($rgba >> 24) & 0x7F;
                    if ($alpha < $alphaThreshold) {
                        if ($x < $minX) $minX = $x;
                        if ($x > $maxX) $maxX = $x;
                        if ($y < $minY) $minY = $y;
                        if ($y > $maxY) $maxY = $y;
                    }
                }
            }

            // Nichts Sichtbares gefunden -> nicht croppen (z.B. rembg lief nicht).
            if ($maxX < 0 || $maxY < 0 || $maxX <= $minX || $maxY <= $minY) {
                imagedestroy($src);
                return;
            }

            // Sicherheitsrand zur Bounding-Box addieren.
            $padX = (int)round($w * self::CROP_PADDING_PCT);
            $padY = (int)round($h * self::CROP_PADDING_PCT);
            $minX = max(0, $minX - $padX);
            $minY = max(0, $minY - $padY);
            $maxX = min($w - 1, $maxX + $padX);
            $maxY = min($h - 1, $maxY + $padY);

            $cropW = $maxX - $minX + 1;
            $cropH = $maxY - $minY + 1;

            // Wenn der Crop kaum etwas bringt (>95% der Flaeche), sparen wir uns das.
            if ($cropW >= (int)($w * 0.97) && $cropH >= (int)($h * 0.97)) {
                imagedestroy($src);
                return;
            }

            $dst = imagecreatetruecolor($cropW, $cropH);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);
            imagecopy($dst, $src, 0, 0, $minX, $minY, $cropW, $cropH);

            imagepng($dst, $path, 6);
            imagedestroy($src);
            imagedestroy($dst);
        } catch (\Throwable $e) {
            error_log('[WpPluginCover] autoCrop fehlgeschlagen: ' . $e->getMessage());
        }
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

            // Source verhaeltnis-passend skalieren, sodass komplettes Cover sichtbar
            // bleibt (kein Croppen). Da das Bild jetzt vor-gecroppt ist, fuellt es
            // die DS24-Box deutlich besser aus.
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

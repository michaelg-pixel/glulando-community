<?php
/**
 * glulando — ReferralShareImageService v1.0 (17.08.2026)
 *
 * Erzeugt teilbare Werbebilder fuer den Einladungslink: KI-Hintergrund
 * (fal.ai Flux) + Text-Overlay per GD.
 *
 * WARUM DER TEXT NICHT AUS DER KI KOMMT:
 * Bildmodelle schreiben deutsche Umlaute und laengere Saetze unzuverlaessig.
 * Ein Hook mit Rechtschreibfehler ist unbrauchbar — und die gesetzlich
 * noetige KI-Kennzeichnung darf erst recht nicht "meistens" korrekt sein.
 * Deshalb: Modell malt nur den Hintergrund (negative prompt gegen Text),
 * jeder Buchstabe wird per GD gesetzt. Font-Pfade wie in SocialMediaRenderer.
 *
 * KI-KENNZEICHNUNG: Wird IMMER eingebrannt (Pill oben rechts), unabhaengig
 * von Parametern. Kein Aufrufer kann sie abschalten.
 */

namespace Glulando\Services;

class ReferralShareImageService
{
    private const OUT_DIR   = '/home/glulando/htdocs/glulando.de/public/uploads/referral-share';
    private const OUT_URL   = '/uploads/referral-share';
    private const FONT_BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG  = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const AI_LABEL  = 'KI-generiert';

    /** Zielformate: [Breite, Hoehe, fal-Size] */
    private const FORMATS = [
        'story' => [1080, 1920, 'portrait_16_9'],
        'post'  => [1080, 1350, 'portrait_4_3'],
    ];

    public static function formats(): array
    {
        return ['story' => 'Story / Reel (9:16)', 'post' => 'Feed-Post (4:5)'];
    }

    /**
     * @param array|null $gift Ergebnis aus ReferralGiftService::sanitizeChoice()
     * @return array{success:bool, url?:string, width?:int, height?:int, error?:string}
     */
    public static function generate(
        int $webappId,
        string $format,
        string $hook,
        string $linkText,
        string $communityName,
        ?array $gift = null
    ): array {
        $spec = self::FORMATS[$format] ?? self::FORMATS['story'];
        [$w, $h, $falSize] = $spec;

        if (!is_dir(self::OUT_DIR) && !@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
            return ['success' => false, 'error' => 'Bild-Verzeichnis konnte nicht erstellt werden.'];
        }
        if (!function_exists('imagettftext') || !is_file(self::FONT_BOLD)) {
            return ['success' => false, 'error' => 'Schriftarten fuer die Bildbeschriftung fehlen auf dem Server.'];
        }

        $keys = AiKeyResolver::resolve($webappId);
        if (empty($keys->fal_api_key)) {
            return ['success' => false, 'error' => 'Fuer Bilder wird ein fal.ai-Key benoetigt (Integrationen).'];
        }

        $fal = new FalAiService($keys->fal_api_key, 90);
        $res = $fal->generateImage(self::buildPrompt($gift, $communityName), [
            'model'           => 'fal-ai/flux/schnell',
            'size'            => $falSize,
            'count'           => 1,
            'negative_prompt' => 'text, letters, words, typography, watermark, logo, signature, ui, caption',
        ]);
        if (empty($res['success'])) {
            return ['success' => false, 'error' => $res['error'] ?? 'Bild-Generierung fehlgeschlagen.'];
        }
        $imgUrl = $res['data']['images'][0]['url'] ?? null;
        if (!$imgUrl) return ['success' => false, 'error' => 'Kein Bild erhalten.'];

        $binary = self::download($imgUrl);
        if (!$binary) return ['success' => false, 'error' => 'Bild-Download fehlgeschlagen.'];

        $png = self::compose($binary, $w, $h, $hook, $linkText, $gift);
        if (!$png) return ['success' => false, 'error' => 'Text-Overlay fehlgeschlagen.'];

        $name = 'rs_' . substr(md5($hook . microtime(true)), 0, 16) . '.png';
        if (file_put_contents(self::OUT_DIR . '/' . $name, $png) === false) {
            return ['success' => false, 'error' => 'Speichern fehlgeschlagen.'];
        }

        return ['success' => true, 'url' => self::OUT_URL . '/' . $name, 'width' => $w, 'height' => $h];
    }

    /** Hintergrund-Prompt — bewusst abstrakt, damit kein falsches Versprechen entsteht. */
    private static function buildPrompt(?array $gift, string $communityName): string
    {
        $moods = [
            'deep navy to violet gradient with soft glowing geometric shapes',
            'dark teal and warm amber gradient with subtle light rays',
            'midnight blue backdrop with floating soft bokeh particles',
            'charcoal background with electric blue light streaks',
        ];
        $mood = $moods[array_rand($moods)];
        $topic = $gift['title'] ?? $communityName;
        $topic = trim(preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $topic));

        return 'Abstract premium marketing background image, no text anywhere. '
             . $mood . '. Subtle visual theme inspired by: ' . mb_substr($topic, 0, 60) . '. '
             . 'Clean composition with plenty of empty dark space in the lower half for a text overlay. '
             . 'Cinematic lighting, high contrast, modern, professional, 8K.';
    }

    /** Hintergrund zuschneiden, abdunkeln, beschriften. */
    private static function compose(string $binary, int $w, int $h, string $hook, string $linkText, ?array $gift): ?string
    {
        $src = @imagecreatefromstring($binary);
        if (!$src) return null;

        $canvas = imagecreatetruecolor($w, $h);
        $sw = imagesx($src); $sh = imagesy($src);
        $scale = max($w / $sw, $h / $sh);
        $nw = (int) round($sw * $scale); $nh = (int) round($sh * $scale);
        imagecopyresampled($canvas, $src, (int)(($w - $nw) / 2), (int)(($h - $nh) / 2), 0, 0, $nw, $nh, $sw, $sh);
        imagedestroy($src);

        // Verlauf von unten: sichert Lesbarkeit unabhaengig vom Motiv.
        $steps = 48;
        $bandH = (int) ceil(($h * 0.68) / $steps);
        $startY = $h - $bandH * $steps;
        for ($i = 0; $i < $steps; $i++) {
            $alpha = (int) round(115 - (110 * ($i / max(1, $steps - 1))));
            $col = imagecolorallocatealpha($canvas, 6, 10, 24, max(0, min(127, $alpha)));
            imagefilledrectangle($canvas, 0, $startY + $i * $bandH, $w, $startY + ($i + 1) * $bandH, $col);
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        $muted = imagecolorallocate($canvas, 205, 213, 230);
        $accent = imagecolorallocate($canvas, 16, 185, 129);
        $pad = (int) round($w * 0.075);
        $maxW = $w - 2 * $pad;

        // ── Hook (Hauptaussage) ─────────────────────────────────────
        $size = 92; $lines = [];
        for (; $size >= 44; $size -= 4) {
            $lines = self::wrap($hook, self::FONT_BOLD, $size, $maxW);
            if (count($lines) <= 4) break;
        }
        $lineH = (int) round($size * 1.28);

        $giftLine = null;
        if ($gift && !empty($gift['title'])) {
            $giftLine = (($gift['type'] ?? '') === 'preview' ? 'Gratis-Einblick: ' : 'Geschenk: ')
                      . mb_substr($gift['title'], 0, 44);
        }

        $blockH = count($lines) * $lineH + ($giftLine ? 90 : 0) + 70;
        $y = $h - (int) round($h * 0.10) - $blockH;

        foreach ($lines as $line) {
            $y += $lineH;
            self::text($canvas, self::FONT_BOLD, $size, $pad, $y, $line, $white, true);
        }

        // ── Geschenk-Zeile ──────────────────────────────────────────
        if ($giftLine) {
            $y += 78;
            self::text($canvas, self::FONT_BOLD, 34, $pad, $y, $giftLine, $accent, false);
        }

        // ── Link unten ──────────────────────────────────────────────
        $y += 62;
        self::text($canvas, self::FONT_REG, 30, $pad, $y, $linkText, $muted, false);

        // ── KI-Kennzeichnung (immer, nicht abschaltbar) ─────────────
        self::aiBadge($canvas, $w, $pad);

        ob_start();
        $ok = imagepng($canvas, null, 6);
        $out = ob_get_clean();
        imagedestroy($canvas);
        return ($ok && $out) ? $out : null;
    }

    /** Text mit leichtem Schatten — bleibt auch auf hellen Stellen lesbar. */
    private static function text($img, string $font, int $size, int $x, int $y, string $s, int $color, bool $shadow): void
    {
        if ($shadow) {
            $sh = imagecolorallocatealpha($img, 0, 0, 0, 70);
            imagettftext($img, $size, 0, $x + 3, $y + 3, $sh, $font, $s);
        }
        imagettftext($img, $size, 0, $x, $y, $color, $font, $s);
    }

    /** Pill oben rechts: Pflichtkennzeichnung nach EU AI Act. */
    private static function aiBadge($img, int $w, int $pad): void
    {
        $size = 26;
        $box = imagettfbbox($size, 0, self::FONT_BOLD, self::AI_LABEL);
        $tw = $box[2] - $box[0];
        $bw = $tw + 44; $bh = 56;
        $x1 = $w - $pad - $bw; $y1 = $pad;

        $bg = imagecolorallocatealpha($img, 0, 0, 0, 45);
        imagefilledrectangle($img, $x1, $y1, $x1 + $bw, $y1 + $bh, $bg);
        $border = imagecolorallocatealpha($img, 255, 255, 255, 90);
        imagerectangle($img, $x1, $y1, $x1 + $bw, $y1 + $bh, $border);

        $fg = imagecolorallocate($img, 255, 255, 255);
        imagettftext($img, $size, 0, $x1 + 22, $y1 + 38, $fg, self::FONT_BOLD, self::AI_LABEL);
    }

    /** Wortweiser Umbruch anhand der echten Textbreite. */
    private static function wrap(string $text, string $font, int $size, int $maxW): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = []; $cur = '';
        foreach ($words as $word) {
            $try = $cur === '' ? $word : $cur . ' ' . $word;
            $b = imagettfbbox($size, 0, $font, $try);
            if (($b[2] - $b[0]) <= $maxW || $cur === '') {
                $cur = $try;
            } else {
                $lines[] = $cur;
                $cur = $word;
            }
        }
        if ($cur !== '') $lines[] = $cur;
        return $lines;
    }

    private static function download(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 40,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
        ]);
        $data = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200 && !empty($data)) ? $data : null;
    }

    /** Aufraeumen: Dateien aelter als 14 Tage entfernen. */
    public static function cleanup(): int
    {
        $n = 0; $cut = time() - 1209600;
        foreach (glob(self::OUT_DIR . '/rs_*.png') ?: [] as $f) {
            if (@filemtime($f) < $cut && @unlink($f)) $n++;
        }
        return $n;
    }
}

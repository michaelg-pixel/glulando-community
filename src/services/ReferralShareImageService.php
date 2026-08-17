<?php
/**
 * glulando — ReferralShareImageService v1.3 (17.08.2026)
 *
 * v1.3: KEIN LINK MEHR IM BILD. Ein Link auf einem Story-Bild ist nicht
 *       klickbar und niemand tippt ihn ab — er kostete nur Platz und machte
 *       das Motiv unruhig. Der Link gehoert in Bio, Caption oder Sticker.
 *       Dafuer: groessere Hook-Typografie (bis 120px) und ein deutlich
 *       kraftvollerer, abstrakterer Hintergrund-Prompt (Kunstwerk statt
 *       Stock-Grafik).
 * v1.2: UEBERLAUF-FIX. wrap() zwang ein zu breites Wort in eine Zeile, und
 *       die Groessen-Schleife prueft nur die Zeilenzahl — lange Woerter wie
 *       "Geschaeftsideen" liefen dadurch rechts aus dem Bild. Jetzt wird
 *       zusaetzlich die BREITESTE Zeile gemessen und so lange verkleinert,
 *       bis sie passt.
 *
 * v1.1: Bild-Provider als Kette Gemini → OpenAI → fal.ai, aufgeloest
 *       ueber die Keys des jeweiligen Admins (AiKeyResolver). v1.0 verlangte
 *       zwingend fal.ai — Tenants mit nur Gemini- oder OpenAI-Key konnten
 *       gar kein Bild erzeugen. Reihenfolge wie im Cover-Generator.
 * v1.0: KI-Hintergrund + GD-Overlay.
 *
 * WARUM DER TEXT NICHT AUS DER KI KOMMT:
 * Bildmodelle schreiben deutsche Umlaute und laengere Saetze unzuverlaessig.
 * Ein Hook mit Rechtschreibfehler ist unbrauchbar — und die gesetzlich
 * noetige KI-Kennzeichnung darf erst recht nicht "meistens" korrekt sein.
 * Deshalb: Modell malt nur den Hintergrund, jeder Buchstabe kommt per GD.
 *
 * KI-KENNZEICHNUNG: Wird IMMER eingebrannt (Pill oben rechts). Kein
 * Aufrufer kann sie abschalten.
 */

namespace Glulando\Services;

class ReferralShareImageService
{
    private const OUT_DIR   = '/home/glulando/htdocs/glulando.de/public/uploads/referral-share';
    private const OUT_URL   = '/uploads/referral-share';
    private const FONT_BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const FONT_REG  = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const AI_LABEL  = 'KI-generiert';
    private const GEMINI_MODEL = 'gemini-2.5-flash-image';

    /** Format => [Breite, Hoehe, gemini-ratio, openai-size, fal-size] */
    private const FORMATS = [
        'story' => [1080, 1920, '9:16', '1024x1536', 'portrait_16_9'],
        'post'  => [1080, 1350, '3:4',  '1024x1536', 'portrait_4_3'],
    ];

    public static function formats(): array
    {
        return ['story' => 'Story / Reel (9:16)', 'post' => 'Feed-Post (4:5)'];
    }

    /**
     * @param array|null $gift Ergebnis aus ReferralGiftService::sanitizeChoice()
     * @return array{success:bool, url?:string, width?:int, height?:int, provider?:string, error?:string}
     */
    public static function generate(
        int $webappId,
        string $format,
        string $hook,
        ?array $gift = null
    ): array {
        $spec = self::FORMATS[$format] ?? self::FORMATS['story'];
        [$w, $h] = $spec;

        if (!is_dir(self::OUT_DIR) && !@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
            return ['success' => false, 'error' => 'Bild-Verzeichnis konnte nicht erstellt werden.'];
        }
        if (!function_exists('imagettftext') || !is_file(self::FONT_BOLD)) {
            return ['success' => false, 'error' => 'Schriftarten fuer die Bildbeschriftung fehlen auf dem Server.'];
        }

        $keys   = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt();
        $bg     = self::fetchBackground($keys, $prompt, $spec);

        if (!$bg['data']) {
            return ['success' => false, 'error' => $bg['error']
                ?: 'Kein Bild-Anbieter verfuegbar. Hinterlege einen Gemini-, OpenAI- oder fal.ai-Key in den Integrationen.'];
        }

        $png = self::compose($bg['data'], $w, $h, $hook, $gift);
        if (!$png) return ['success' => false, 'error' => 'Text-Overlay fehlgeschlagen.'];

        $name = 'rs_' . substr(md5($hook . microtime(true)), 0, 16) . '.png';
        if (file_put_contents(self::OUT_DIR . '/' . $name, $png) === false) {
            return ['success' => false, 'error' => 'Speichern fehlgeschlagen.'];
        }

        return ['success' => true, 'url' => self::OUT_URL . '/' . $name,
                'width' => $w, 'height' => $h, 'provider' => $bg['provider']];
    }

    /** Provider-Kette: Gemini → OpenAI → fal.ai. Erster Treffer gewinnt. */
    private static function fetchBackground($keys, string $prompt, array $spec): array
    {
        [, , $ratio, $oaSize, $falSize] = $spec;
        $err = null;

        if (!empty($keys->gemini_api_key)) {
            $d = self::callGemini($keys->gemini_api_key, $prompt, $ratio);
            if ($d) return ['data' => $d, 'provider' => 'gemini', 'error' => null];
            $err = 'Gemini lieferte kein Bild.';
        }
        if (!empty($keys->openai_api_key)) {
            $d = self::callOpenAi($keys->openai_api_key, $prompt, $oaSize);
            if ($d) return ['data' => $d, 'provider' => 'openai', 'error' => null];
            $err = 'OpenAI lieferte kein Bild.';
        }
        if (!empty($keys->fal_api_key)) {
            $fal = new FalAiService($keys->fal_api_key, 90);
            $res = $fal->generateImage($prompt, [
                'model' => 'fal-ai/flux/schnell', 'size' => $falSize, 'count' => 1,
                'negative_prompt' => 'text, letters, words, typography, watermark, logo, caption',
            ]);
            $url = $res['data']['images'][0]['url'] ?? null;
            $d = $url ? self::download($url) : null;
            if ($d) return ['data' => $d, 'provider' => 'fal', 'error' => null];
            $err = $res['error'] ?? 'fal.ai lieferte kein Bild.';
        }

        return ['data' => null, 'provider' => null, 'error' => $err];
    }

    private static function callGemini(string $key, string $prompt, string $ratio): ?string
    {
        $body = self::curlPost(
            'https://generativelanguage.googleapis.com/v1beta/models/' . self::GEMINI_MODEL . ':generateContent',
            ['contents' => [['parts' => [['text' => $prompt]]]],
             'generationConfig' => ['imageConfig' => ['aspectRatio' => $ratio]]],
            ['Content-Type: application/json', 'x-goog-api-key: ' . $key], 90
        );
        if ($body === null) return null;
        $data = json_decode($body, true);
        foreach (($data['candidates'][0]['content']['parts'] ?? []) as $p) {
            $b64 = $p['inline_data']['data'] ?? $p['inlineData']['data'] ?? null;
            if ($b64) return base64_decode($b64);
        }
        error_log('[ReferralShareImage] Gemini ohne Bild: ' . substr($body, 0, 200));
        return null;
    }

    private static function callOpenAi(string $key, string $prompt, string $size): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations',
            ['model' => 'gpt-image-1', 'prompt' => $prompt, 'size' => $size, 'quality' => 'medium', 'n' => 1],
            ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 120
        );
        if ($body === null) return null;
        $data = json_decode($body, true);
        $b64 = $data['data'][0]['b64_json'] ?? null;
        if ($b64) return base64_decode($b64);
        if (!empty($data['data'][0]['url'])) return self::download($data['data'][0]['url']);
        error_log('[ReferralShareImage] OpenAI ohne Bild: ' . substr($body, 0, 200));
        return null;
    }

    /**
     * Hintergrund-Prompt — bewusst ABSTRAKT (keine Icons, keine Objekte, keine
     * Menschen): konkrete Motive erzeugen Erwartungen, die das Angebot nicht
     * einloest, und sehen nach Stock-Grafik aus. Ein starkes abstraktes
     * Kunstwerk laesst dem Hook die Buehne und wirkt hochwertiger.
     */
    private static function buildPrompt(): string
    {
        $moods = [
            'explosive burst of liquid ink in electric violet and deep magenta suspended in black space',
            'massive sweeping wave of molten gold and amber light against pure black',
            'shattered crystalline shards refracting cyan and blue light in the dark',
            'dense volumetric smoke pierced by sharp beams of neon teal light',
            'swirling vortex of iridescent oil-slick colour on a black background',
            'fractured obsidian surface with glowing orange lava veins',
        ];

        return 'Abstract fine-art background, gallery quality, extremely bold and striking. '
             . 'ABSOLUTELY NO TEXT, no letters, no numbers, no icons, no symbols, no objects, '
             . 'no people, no watermark, no logo anywhere. '
             . 'Subject: ' . $moods[array_rand($moods)] . '. '
             . 'The energy and detail are concentrated in the UPPER HALF. '
             . 'The LOWER HALF fades into deep near-black empty space for a text overlay. '
             . 'Dramatic high contrast, deep blacks, luminous highlights, cinematic, '
             . 'ultra sharp, 8K, editorial poster aesthetic.';
    }

    /** Hintergrund zuschneiden, abdunkeln, beschriften. */
    private static function compose(string $binary, int $w, int $h, string $hook, ?array $gift): ?string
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

        $white  = imagecolorallocate($canvas, 255, 255, 255);
        $accent = imagecolorallocate($canvas, 16, 185, 129);
        $pad  = (int) round($w * 0.075);
        $maxW = $w - 2 * $pad;

        // Verkleinern, bis Zeilenzahl UND Zeilenbreite passen. Nur die
        // Zeilenzahl zu pruefen reichte nicht: ein einzelnes langes Wort
        // bleibt in seiner Zeile und lief rechts aus dem Bild (v1.2).
        $size = 120; $lines = [];
        for (; $size >= 34; $size -= 4) {
            $lines = self::wrap($hook, self::FONT_BOLD, $size, $maxW);
            if (count($lines) <= 4 && self::widest($lines, self::FONT_BOLD, $size) <= $maxW) break;
        }
        $lineH = (int) round($size * 1.28);

        $giftLine = null;
        if ($gift && !empty($gift['title'])) {
            $giftLine = ((($gift['type'] ?? '') === 'preview') ? 'Gratis-Einblick: ' : 'Geschenk: ')
                      . mb_substr($gift['title'], 0, 44);
        }

        $blockH = count($lines) * $lineH + ($giftLine ? 96 : 0);
        $y = $h - (int) round($h * 0.11) - $blockH;

        foreach ($lines as $line) {
            $y += $lineH;
            self::text($canvas, self::FONT_BOLD, $size, $pad, $y, $line, $white, true);
        }
        if ($giftLine) {
            $y += 86;
            self::text($canvas, self::FONT_BOLD, 38, $pad, $y, $giftLine, $accent, false);
        }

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
        $bw = ($box[2] - $box[0]) + 44; $bh = 56;
        $x1 = $w - $pad - $bw; $y1 = $pad;

        imagefilledrectangle($img, $x1, $y1, $x1 + $bw, $y1 + $bh, imagecolorallocatealpha($img, 0, 0, 0, 45));
        imagerectangle($img, $x1, $y1, $x1 + $bw, $y1 + $bh, imagecolorallocatealpha($img, 255, 255, 255, 90));
        imagettftext($img, $size, 0, $x1 + 22, $y1 + 38, imagecolorallocate($img, 255, 255, 255), self::FONT_BOLD, self::AI_LABEL);
    }

    /** Breiteste gerenderte Zeile — Grundlage fuer den Ueberlauf-Schutz. */
    private static function widest(array $lines, string $font, int $size): int
    {
        $max = 0;
        foreach ($lines as $l) {
            $b = imagettfbbox($size, 0, $font, $l);
            $w = $b[2] - $b[0];
            if ($w > $max) $max = $w;
        }
        return $max;
    }

    /** Wortweiser Umbruch anhand der echten Textbreite. */
    private static function wrap(string $text, string $font, int $size, int $maxW): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = []; $cur = '';
        foreach ($words as $word) {
            $try = $cur === '' ? $word : $cur . ' ' . $word;
            $b = imagettfbbox($size, 0, $font, $try);
            if (($b[2] - $b[0]) <= $maxW || $cur === '') { $cur = $try; }
            else { $lines[] = $cur; $cur = $word; }
        }
        if ($cur !== '') $lines[] = $cur;
        return $lines;
    }

    private static function curlPost(string $url, array $payload, array $headers, int $timeout): ?string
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
        if ($body === false) { error_log('[ReferralShareImage] cURL: ' . $err); return null; }
        return $body;
    }

    private static function download(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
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

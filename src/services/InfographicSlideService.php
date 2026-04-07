<?php
/**
 * glulando.de — Infographic Slide Service v1.0
 * Erzeugt saubere Infografik-PNGs per PHP GD (kein KI-Text!)
 * Slide-Typen: title, keypoints, steps, quote
 */

namespace Glulando\Services;

class InfographicSlideService
{
    private const W = 1920;
    private const H = 1080;
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const FONT_BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    /** Farbpaletten pro Slide-Typ */
    private static array $palettes = [
        ['bg1'=>[15,23,42], 'bg2'=>[30,64,175], 'accent'=>[99,102,241], 'text'=>[255,255,255], 'muted'=>[148,163,184]],
        ['bg1'=>[17,24,39], 'bg2'=>[88,28,135], 'accent'=>[168,85,247], 'text'=>[255,255,255], 'muted'=>[196,181,253]],
        ['bg1'=>[6,78,59],  'bg2'=>[21,128,61], 'accent'=>[34,197,94],  'text'=>[255,255,255], 'muted'=>[187,247,208]],
        ['bg1'=>[30,41,59], 'bg2'=>[14,116,144],'accent'=>[6,182,212],  'text'=>[255,255,255], 'muted'=>[165,243,252]],
    ];

    /**
     * Alle Slides fuer eine Lektion generieren
     * @return string[] Array von Dateipfaden
     */
    public static function generateForLesson(array $slideData, int $chapNum, int $totalChaps, int $paletteIdx = -1): array
    {
        if (!is_dir(self::OUT_DIR)) @mkdir(self::OUT_DIR, 0755, true);
        if ($paletteIdx < 0) $paletteIdx = $chapNum % count(self::$palettes);
        $pal = self::$palettes[$paletteIdx];
        $files = [];

        // 1. Titel-Slide
        $files[] = self::renderTitle(
            $slideData['title'] ?? 'Lektion ' . $chapNum,
            "Kapitel {$chapNum} von {$totalChaps}",
            $pal
        );

        // 2. Key-Points-Slide
        $points = $slideData['key_points'] ?? [];
        if (!empty($points)) {
            $files[] = self::renderKeyPoints($points, 'Kernpunkte', $pal);
        }

        // 3. Steps-Slide (wenn vorhanden)
        $steps = $slideData['steps'] ?? [];
        if (!empty($steps)) {
            $files[] = self::renderSteps($steps, 'Schritt fuer Schritt', $pal);
        }

        // 4. Quote/Highlight-Slide
        $quote = $slideData['highlight'] ?? '';
        if (!empty($quote)) {
            $files[] = self::renderQuote($quote, $slideData['title'] ?? '', $pal);
        }

        // Mindestens 3 Slides sicherstellen
        if (count($files) < 3) {
            $files[] = self::renderTitle(
                $slideData['summary'] ?? $slideData['title'] ?? '',
                'Zusammenfassung', $pal
            );
        }

        return array_filter($files);
    }

    /** Extrahiert Slide-Daten aus Skript via Gemini */
    public static function extractFromScript(string $script, string $title, string $lang = 'de'): array
    {
        $fallback = [
            'title' => $title,
            'key_points' => [],
            'steps' => [],
            'highlight' => '',
            'summary' => '',
        ];
        if (mb_strlen($script) < 100) return $fallback;

        // Einfache Extraktion ohne KI-Call (schnell + kostenlos)
        $sentences = preg_split('/[.!?]+/', $script);
        $sentences = array_filter($sentences, fn($s) => mb_strlen(trim($s)) > 20);
        $sentences = array_values($sentences);

        // Key-Points: erste 4 substanzielle Saetze
        $points = [];
        foreach (array_slice($sentences, 1, 8) as $s) {
            $s = trim($s);
            if (mb_strlen($s) > 30 && mb_strlen($s) < 120 && count($points) < 4) {
                $points[] = $s;
            }
        }

        // Highlight: laengster Satz aus der Mitte
        $mid = array_slice($sentences, (int)(count($sentences)*0.3), (int)(count($sentences)*0.4));
        usort($mid, fn($a,$b) => mb_strlen($b) - mb_strlen($a));
        $highlight = !empty($mid) ? trim($mid[0]) : '';
        if (mb_strlen($highlight) > 150) $highlight = mb_substr($highlight, 0, 147) . '...';

        // Summary: letzter substanzieller Satz
        $summary = '';
        for ($i = count($sentences)-1; $i > 0; $i--) {
            if (mb_strlen(trim($sentences[$i])) > 30) { $summary = trim($sentences[$i]); break; }
        }

        return [
            'title' => $title,
            'key_points' => $points,
            'steps' => [], // Steps brauchen KI — spaeter
            'highlight' => $highlight,
            'summary' => $summary,
        ];
    }

    // ════════════════════════════════════════════════
    // SLIDE RENDERER
    // ════════════════════════════════════════════════

    private static function renderTitle(string $title, string $sub, array $pal): ?string
    {
        $img = self::createGradient($pal['bg1'], $pal['bg2']);
        // Akzent-Linie
        $acc = imagecolorallocate($img, ...$pal['accent']);
        imagefilledrectangle($img, 0, self::H/2 - 3, self::W, self::H/2 + 3, $acc);
        // Titel
        self::drawTextCentered($img, $title, self::FONT_BOLD, 52, $pal['text'], self::H/2 - 80, 80);
        // Untertitel
        self::drawTextCentered($img, $sub, self::FONT, 28, $pal['muted'], self::H/2 + 40, 0);
        return self::save($img);
    }

    private static function renderKeyPoints(array $points, string $heading, array $pal): ?string
    {
        $img = self::createGradient($pal['bg1'], $pal['bg2'], 'vertical');
        $white = imagecolorallocate($img, ...$pal['text']);
        $muted = imagecolorallocate($img, ...$pal['muted']);
        $acc = imagecolorallocate($img, ...$pal['accent']);
        // Heading
        imagettftext($img, 32, 0, 120, 140, $muted, self::FONT, mb_strtoupper($heading));
        imagefilledrectangle($img, 120, 160, 320, 164, $acc);
        // Points
        $y = 230;
        foreach (array_slice($points, 0, 5) as $i => $pt) {
            // Bullet-Kreis
            imagefilledellipse($img, 150, $y + 12, 20, 20, $acc);
            imagettftext($img, 13, 0, 143, $y + 18, imagecolorallocate($img, 15, 23, 42), self::FONT_BOLD, (string)($i+1));
            // Text (umbrechen wenn zu lang)
            $wrapped = self::wrapText($pt, self::FONT, 26, self::W - 340);
            imagettftext($img, 26, 0, 190, $y + 20, $white, self::FONT, $wrapped);
            $lines = substr_count($wrapped, "\n") + 1;
            $y += 50 + ($lines * 35);
        }
        return self::save($img);
    }

    private static function renderSteps(array $steps, string $heading, array $pal): ?string
    {
        $img = self::createGradient($pal['bg2'], $pal['bg1']);
        $white = imagecolorallocate($img, ...$pal['text']);
        $acc = imagecolorallocate($img, ...$pal['accent']);
        $muted = imagecolorallocate($img, ...$pal['muted']);
        imagettftext($img, 32, 0, 120, 140, $muted, self::FONT, mb_strtoupper($heading));
        $y = 220;
        foreach (array_slice($steps, 0, 5) as $i => $step) {
            // Nummer-Box
            imagefilledrectangle($img, 120, $y-20, 170, $y+30, $acc);
            imagettftext($img, 22, 0, 133, $y+18, imagecolorallocate($img,255,255,255), self::FONT_BOLD, (string)($i+1));
            // Verbindungslinie
            if ($i < count($steps)-1) imagefilledrectangle($img, 143, $y+30, 147, $y+90, imagecolorallocatealpha($img, ...$pal['accent'], 80));
            // Text
            $wrapped = self::wrapText($step, self::FONT, 24, self::W - 360);
            imagettftext($img, 24, 0, 200, $y + 14, $white, self::FONT, $wrapped);
            $y += 90 + (substr_count($wrapped, "\n") * 30);
        }
        return self::save($img);
    }

    private static function renderQuote(string $quote, string $source, array $pal): ?string
    {
        $img = self::createGradient($pal['bg1'], $pal['bg2'], 'diagonal');
        $acc = imagecolorallocate($img, ...$pal['accent']);
        // Grosses Anfuehrungszeichen
        imagettftext($img, 180, 0, 120, 380, imagecolorallocatealpha($img, ...$pal['accent'], 90), self::FONT_BOLD, "\xe2\x80\x9c");
        // Quote-Text
        $wrapped = self::wrapText($quote, self::FONT, 36, self::W - 400);
        self::drawTextCentered($img, $wrapped, self::FONT, 36, $pal['text'], self::H/2 - 40, 0);
        // Source
        if ($source) self::drawTextCentered($img, "— " . $source, self::FONT, 22, $pal['muted'], self::H - 180, 0);
        // Akzent-Linie unten
        imagefilledrectangle($img, self::W/2 - 60, self::H - 120, self::W/2 + 60, self::H - 116, $acc);
        return self::save($img);
    }

    // ════════════════════════════════════════════════
    // HELPERS
    // ════════════════════════════════════════════════

    private static function createGradient(array $c1, array $c2, string $dir = 'horizontal'): \GdImage
    {
        $img = imagecreatetruecolor(self::W, self::H);
        for ($i = 0; $i < ($dir === 'vertical' ? self::H : self::W); $i++) {
            $max = $dir === 'vertical' ? self::H : self::W;
            $r = $c1[0] + ($c2[0]-$c1[0]) * $i / $max;
            $g = $c1[1] + ($c2[1]-$c1[1]) * $i / $max;
            $b = $c1[2] + ($c2[2]-$c1[2]) * $i / $max;
            $col = imagecolorallocate($img, (int)$r, (int)$g, (int)$b);
            if ($dir === 'vertical') imageline($img, 0, $i, self::W, $i, $col);
            else imageline($img, $i, 0, $i, self::H, $col);
        }
        return $img;
    }

    private static function drawTextCentered(\GdImage $img, string $text, string $font, int $size, array $rgb, int $y, int $maxW): void
    {
        $col = imagecolorallocate($img, ...$rgb);
        if ($maxW > 0) $text = self::wrapText($text, $font, $size, $maxW);
        $lines = explode("\n", $text);
        foreach ($lines as $i => $line) {
            $box = imagettfbbox($size, 0, $font, $line);
            $tw = abs($box[2] - $box[0]);
            $x = (self::W - $tw) / 2;
            imagettftext($img, $size, 0, (int)$x, $y + ($i * ($size + 14)), $col, $font, $line);
        }
    }

    private static function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text);
        $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = imagettfbbox($size, 0, $font, $test);
            if (abs($box[2]-$box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; }
            else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }

    private static function save(\GdImage $img): ?string
    {
        $path = self::OUT_DIR . '/' . uniqid('slide_') . '.png';
        $ok = imagepng($img, $path, 5);
        imagedestroy($img);
        return $ok ? $path : null;
    }
}

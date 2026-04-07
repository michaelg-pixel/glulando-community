<?php
/**
 * glulando.de — Infographic Slide Service v1.2
 * v1.2: FIX PHP 8.5 Fatal — kein positionales Arg nach ...$arr (imagecolorallocatealpha)
 * v1.1: FIX Font-Autodetektion (kein hardcoded Pfad), Auflösung 1280x720, try-catch
 * v1.0: PHP GD Infografik-PNGs
 */

namespace Glulando\Services;

class InfographicSlideService
{
    private const W = 1280;
    private const H = 720;
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';

    private static array $fontCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-R.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
    ];
    private static array $fontBoldCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
        '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
    ];

    private static ?string $_font = null;
    private static ?string $_fontBold = null;
    private static bool $_gdOk = false;
    private static bool $_gdChecked = false;

    private static array $palettes = [
        ['bg1'=>[15,23,42],  'bg2'=>[30,64,175],  'accent'=>[99,102,241], 'text'=>[255,255,255], 'muted'=>[148,163,184]],
        ['bg1'=>[17,24,39],  'bg2'=>[88,28,135],  'accent'=>[168,85,247], 'text'=>[255,255,255], 'muted'=>[196,181,253]],
        ['bg1'=>[6,78,59],   'bg2'=>[21,128,61],  'accent'=>[34,197,94],  'text'=>[255,255,255], 'muted'=>[187,247,208]],
        ['bg1'=>[30,41,59],  'bg2'=>[14,116,144], 'accent'=>[6,182,212],  'text'=>[255,255,255], 'muted'=>[165,243,252]],
    ];

    /** v1.2: Helper — imagecolorallocatealpha ohne ...-Unpacking-Problem */
    private static function allocAlpha(\GdImage $img, array $rgb, int $alpha): int
    {
        return imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $alpha);
    }

    /** v1.2: Helper — imagecolorallocate ohne ...-Unpacking-Problem */
    private static function alloc(\GdImage $img, array $rgb): int
    {
        return imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]);
    }

    private static function isAvailable(): bool
    {
        if (self::$_gdChecked) return self::$_gdOk;
        self::$_gdChecked = true;
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) {
            return self::$_gdOk = false;
        }
        foreach (self::$fontCandidates as $f) {
            if (file_exists($f)) { self::$_font = $f; break; }
        }
        foreach (self::$fontBoldCandidates as $f) {
            if (file_exists($f)) { self::$_fontBold = $f; break; }
        }
        if (!self::$_font) return self::$_gdOk = false;
        if (!self::$_fontBold) self::$_fontBold = self::$_font;
        return self::$_gdOk = true;
    }

    public static function generateForLesson(array $slideData, int $chapNum, int $totalChaps, int $paletteIdx = -1): array
    {
        if (!self::isAvailable()) return [];
        if (!is_dir(self::OUT_DIR)) @mkdir(self::OUT_DIR, 0755, true);
        $pal = self::$palettes[($paletteIdx < 0 ? $chapNum : $paletteIdx) % count(self::$palettes)];
        $files = [];
        try {
            $f = self::renderTitle($slideData['title'] ?? 'Lektion ' . $chapNum, "Kapitel {$chapNum} von {$totalChaps}", $pal);
            if ($f) $files[] = $f;
            if (!empty($slideData['key_points'])) { $f = self::renderKeyPoints($slideData['key_points'], 'Kernpunkte', $pal); if ($f) $files[] = $f; }
            if (!empty($slideData['steps']))      { $f = self::renderSteps($slideData['steps'], 'Schritt fuer Schritt', $pal); if ($f) $files[] = $f; }
            if (!empty($slideData['highlight']))  { $f = self::renderQuote($slideData['highlight'], $slideData['title'] ?? '', $pal); if ($f) $files[] = $f; }
            if (count($files) < 2) {
                $f = self::renderTitle($slideData['summary'] ?? $slideData['title'] ?? '', 'Zusammenfassung', $pal);
                if ($f) $files[] = $f;
            }
        } catch (\Throwable $e) {
            error_log("InfographicSlideService error for chapter {$chapNum}: " . $e->getMessage());
            return [];
        }
        return array_filter($files);
    }

    public static function extractFromScript(string $script, string $title, string $lang = 'de'): array
    {
        $fallback = ['title'=>$title,'key_points'=>[],'steps'=>[],'highlight'=>'','summary'=>''];
        if (mb_strlen($script) < 100) return $fallback;
        $sentences = preg_split('/[.!?]+/', $script);
        $sentences = array_values(array_filter($sentences, fn($s) => mb_strlen(trim($s)) > 20));
        $points = [];
        foreach (array_slice($sentences, 1, 8) as $s) {
            $s = trim($s);
            if (mb_strlen($s) > 30 && mb_strlen($s) < 120 && count($points) < 4) $points[] = $s;
        }
        $mid = array_slice($sentences, (int)(count($sentences)*0.3), (int)(count($sentences)*0.4));
        usort($mid, fn($a,$b) => mb_strlen($b) - mb_strlen($a));
        $highlight = !empty($mid) ? trim($mid[0]) : '';
        if (mb_strlen($highlight) > 150) $highlight = mb_substr($highlight, 0, 147) . '...';
        $summary = '';
        for ($i = count($sentences)-1; $i > 0; $i--) { if (mb_strlen(trim($sentences[$i])) > 30) { $summary = trim($sentences[$i]); break; } }
        return ['title'=>$title,'key_points'=>$points,'steps'=>[],'highlight'=>$highlight,'summary'=>$summary];
    }

    private static function renderTitle(string $title, string $sub, array $pal): ?string
    {
        $img = self::grad($pal['bg1'], $pal['bg2']);
        $acc = self::alloc($img, $pal['accent']);
        imagefilledrectangle($img, 0, self::H/2-2, self::W, self::H/2+2, $acc);
        self::txtCenter($img, $title, self::$_fontBold, 42, $pal['text'], self::H/2-60, 60);
        self::txtCenter($img, $sub, self::$_font, 22, $pal['muted'], self::H/2+30, 0);
        return self::save($img);
    }

    private static function renderKeyPoints(array $points, string $heading, array $pal): ?string
    {
        $img = self::grad($pal['bg1'], $pal['bg2'], 'vertical');
        $white = self::alloc($img, $pal['text']);
        $muted = self::alloc($img, $pal['muted']);
        $acc   = self::alloc($img, $pal['accent']);
        imagettftext($img, 26, 0, 90, 110, $muted, self::$_font, mb_strtoupper($heading));
        imagefilledrectangle($img, 90, 126, 260, 130, $acc);
        $y = 175;
        foreach (array_slice($points, 0, 4) as $i => $pt) {
            imagefilledellipse($img, 115, $y+10, 18, 18, $acc);
            $numCol = imagecolorallocate($img, 15, 23, 42);
            imagettftext($img, 11, 0, 108, $y+15, $numCol, self::$_fontBold, (string)($i+1));
            $wrapped = self::wrap($pt, self::$_font, 22, self::W-280);
            imagettftext($img, 22, 0, 148, $y+17, $white, self::$_font, $wrapped);
            $y += 44 + (substr_count($wrapped,"\n") * 30);
        }
        return self::save($img);
    }

    private static function renderSteps(array $steps, string $heading, array $pal): ?string
    {
        $img = self::grad($pal['bg2'], $pal['bg1']);
        $white = self::alloc($img, $pal['text']);
        $acc   = self::alloc($img, $pal['accent']);
        $muted = self::alloc($img, $pal['muted']);
        imagettftext($img, 26, 0, 90, 110, $muted, self::$_font, mb_strtoupper($heading));
        $y = 170;
        foreach (array_slice($steps, 0, 4) as $i => $step) {
            imagefilledrectangle($img, 90, $y-16, 130, $y+24, $acc);
            $stepNumCol = imagecolorallocate($img, 255, 255, 255);
            imagettftext($img, 18, 0, 100, $y+14, $stepNumCol, self::$_fontBold, (string)($i+1));
            $wrapped = self::wrap($step, self::$_font, 20, self::W-300);
            imagettftext($img, 20, 0, 155, $y+11, $white, self::$_font, $wrapped);
            $y += 74 + (substr_count($wrapped,"\n") * 26);
        }
        return self::save($img);
    }

    private static function renderQuote(string $quote, string $source, array $pal): ?string
    {
        $img = self::grad($pal['bg1'], $pal['bg2'], 'diagonal');
        $acc = self::alloc($img, $pal['accent']);
        $quoteCol = self::allocAlpha($img, $pal['accent'], 90);
        imagettftext($img, 140, 0, 80, 300, $quoteCol, self::$_fontBold, "\xe2\x80\x9c");
        self::txtCenter($img, self::wrap($quote, self::$_font, 30, self::W-300), self::$_font, 30, $pal['text'], self::H/2-30, 0);
        if ($source) self::txtCenter($img, "— " . $source, self::$_font, 18, $pal['muted'], self::H-140, 0);
        imagefilledrectangle($img, self::W/2-50, self::H-96, self::W/2+50, self::H-92, $acc);
        return self::save($img);
    }

    private static function grad(array $c1, array $c2, string $dir = 'horizontal'): \GdImage
    {
        $img = imagecreatetruecolor(self::W, self::H);
        $max = $dir === 'vertical' ? self::H : self::W;
        for ($i = 0; $i < $max; $i++) {
            $col = imagecolorallocate($img,
                (int)($c1[0] + ($c2[0]-$c1[0]) * $i / $max),
                (int)($c1[1] + ($c2[1]-$c1[1]) * $i / $max),
                (int)($c1[2] + ($c2[2]-$c1[2]) * $i / $max));
            if ($dir === 'vertical') imageline($img, 0, $i, self::W, $i, $col);
            else imageline($img, $i, 0, $i, self::H, $col);
        }
        return $img;
    }

    private static function txtCenter(\GdImage $img, string $text, string $font, int $sz, array $rgb, int $y, int $maxW): void
    {
        $col = self::alloc($img, $rgb);
        if ($maxW > 0) $text = self::wrap($text, $font, $sz, $maxW);
        foreach (explode("\n", $text) as $i => $line) {
            $box = imagettfbbox($sz, 0, $font, $line);
            $x = (self::W - abs($box[2]-$box[0])) / 2;
            imagettftext($img, $sz, 0, (int)$x, $y + ($i*($sz+12)), $col, $font, $line);
        }
    }

    private static function wrap(string $text, string $font, int $sz, int $maxW): string
    {
        $words = explode(' ', $text); $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = imagettfbbox($sz, 0, $font, $test);
            if (abs($box[2]-$box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; }
            else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }

    private static function save(\GdImage $img): ?string
    {
        $path = self::OUT_DIR . '/' . uniqid('slide_') . '.png';
        $ok = imagepng($img, $path, 6);
        imagedestroy($img);
        return $ok ? $path : null;
    }
}

<?php
/**
 * glulando.de — Infographic Slide Service v2.0
 * v2.0: REDESIGN — Professionelle Slides mit Deko-Elementen, Cards, Icons, bessere Typografie
 * v1.2: FIX PHP 8.5 Fatal
 */

namespace Glulando\Services;

class InfographicSlideService
{
    private const W = 1280;
    private const H = 720;
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const PAD = 80;

    private static ?string $font = null;
    private static ?string $fontB = null;
    private static bool $ok = false;
    private static bool $checked = false;

    private static array $themes = [
        ['bg'=>[15,23,42],   'card'=>[30,41,59],   'acc'=>[99,102,241],  'acc2'=>[139,92,246], 'txt'=>[255,255,255], 'sub'=>[148,163,184]],
        ['bg'=>[17,24,39],   'card'=>[30,27,75],   'acc'=>[168,85,247],  'acc2'=>[236,72,153], 'txt'=>[255,255,255], 'sub'=>[196,181,253]],
        ['bg'=>[2,44,34],    'card'=>[6,78,59],     'acc'=>[16,185,129],  'acc2'=>[34,197,94],  'txt'=>[255,255,255], 'sub'=>[167,243,208]],
        ['bg'=>[15,23,42],   'card'=>[30,58,82],    'acc'=>[6,182,212],   'acc2'=>[14,165,233], 'txt'=>[255,255,255], 'sub'=>[165,243,252]],
        ['bg'=>[30,20,10],   'card'=>[55,35,20],    'acc'=>[245,158,11],  'acc2'=>[251,191,36], 'txt'=>[255,255,255], 'sub'=>[253,230,138]],
    ];

    private static function init(): bool
    {
        if (self::$checked) return self::$ok;
        self::$checked = true;
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) return self::$ok = false;
        $reg = ['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/dejavu/DejaVuSans.ttf','/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf'];
        $bold = ['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf','/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf','/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf'];
        foreach ($reg as $f) { if (file_exists($f)) { self::$font = $f; break; } }
        foreach ($bold as $f) { if (file_exists($f)) { self::$fontB = $f; break; } }
        if (!self::$font) return self::$ok = false;
        if (!self::$fontB) self::$fontB = self::$font;
        return self::$ok = true;
    }

    private static function c(\GdImage $img, array $rgb): int { return imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]); }
    private static function ca(\GdImage $img, array $rgb, int $a): int { return imagecolorallocatealpha($img, $rgb[0], $rgb[1], $rgb[2], $a); }

    public static function generateForLesson(array $d, int $ch, int $tot, int $ti = -1): array
    {
        if (!self::init()) return [];
        if (!is_dir(self::OUT_DIR)) @mkdir(self::OUT_DIR, 0755, true);
        $t = self::$themes[($ti < 0 ? $ch : $ti) % count(self::$themes)];
        $files = [];
        try {
            $f = self::slideTitle($d['title'] ?? "Lektion {$ch}", $ch, $tot, $t); if ($f) $files[] = $f;
            if (!empty($d['key_points'])) { $f = self::slidePoints($d['key_points'], $d['title'] ?? '', $t); if ($f) $files[] = $f; }
            if (!empty($d['highlight'])) { $f = self::slideHighlight($d['highlight'], $t); if ($f) $files[] = $f; }
            if (count($files) < 2) { $f = self::slideSummary($d['summary'] ?? $d['title'] ?? '', $ch, $tot, $t); if ($f) $files[] = $f; }
        } catch (\Throwable $e) { error_log("InfographicSlideService: " . $e->getMessage()); }
        return array_filter($files);
    }

    public static function extractFromScript(string $script, string $title, string $lang = 'de'): array
    {
        $fall = ['title'=>$title,'key_points'=>[],'steps'=>[],'highlight'=>'','summary'=>''];
        if (mb_strlen($script) < 100) return $fall;
        $sents = preg_split('/(?<=[.!?])\s+/', $script);
        $sents = array_values(array_filter($sents, fn($s) => mb_strlen(trim($s)) > 25));
        $pts = [];
        foreach (array_slice($sents, 1, 10) as $s) {
            $s = trim($s);
            if (mb_strlen($s) > 35 && mb_strlen($s) < 140 && count($pts) < 5) $pts[] = $s;
        }
        $mid = array_slice($sents, (int)(count($sents)*0.3), (int)(count($sents)*0.35));
        usort($mid, fn($a,$b) => mb_strlen($b) - mb_strlen($a));
        $hl = !empty($mid) ? trim($mid[0]) : '';
        if (mb_strlen($hl) > 150) $hl = mb_substr($hl, 0, 147) . '...';
        $sum = '';
        for ($i = count($sents)-1; $i > 0; $i--) { if (mb_strlen(trim($sents[$i])) > 30) { $sum = trim($sents[$i]); break; } }
        return ['title'=>$title,'key_points'=>$pts,'steps'=>[],'highlight'=>$hl,'summary'=>$sum];
    }

    // === SLIDE RENDERERS ===

    private static function slideTitle(string $title, int $ch, int $tot, array $t): ?string
    {
        $img = self::bg($t);
        $acc = self::c($img, $t['acc']);
        $acc2 = self::ca($img, $t['acc2'], 60);

        // Deko-Kreise
        imagefilledellipse($img, self::W - 120, 100, 200, 200, $acc2);
        imagefilledellipse($img, 100, self::H - 80, 140, 140, $acc2);
        imagefilledellipse($img, self::W - 300, self::H - 50, 80, 80, self::ca($img, $t['acc'], 80));

        // Kapitel-Badge
        $badge = "KAPITEL {$ch} VON {$tot}";
        $bw = self::txtW($badge, self::$font, 14) + 30;
        self::roundRect($img, self::PAD, 180, self::PAD + $bw, 215, 16, $acc);
        imagettftext($img, 14, 0, self::PAD + 15, 207, self::c($img, [255,255,255]), self::$fontB, $badge);

        // Akzent-Linie
        imagefilledrectangle($img, self::PAD, 235, self::PAD + 60, 239, $acc);

        // Titel
        $wrapped = self::wrap($title, self::$fontB, 44, self::W - self::PAD * 2 - 60);
        $lines = explode("\n", $wrapped);
        $y = 290;
        foreach ($lines as $line) {
            imagettftext($img, 44, 0, self::PAD, $y, self::c($img, $t['txt']), self::$fontB, $line);
            $y += 62;
        }

        // Untere Deko-Linie
        $gx = self::PAD;
        for ($i = 0; $i < 6; $i++) {
            imagefilledrectangle($img, $gx, self::H - 60, $gx + 30, self::H - 56, $i % 2 === 0 ? $acc : self::ca($img, $t['acc2'], 40));
            $gx += 45;
        }

        return self::save($img);
    }

    private static function slidePoints(array $pts, string $heading, array $t): ?string
    {
        $img = self::bg($t);

        // Deko
        imagefilledellipse($img, self::W - 60, self::H - 60, 160, 160, self::ca($img, $t['acc2'], 70));

        // Header
        imagettftext($img, 14, 0, self::PAD, 80, self::c($img, $t['sub']), self::$font, mb_strtoupper(mb_substr($heading, 0, 50)));
        $acc = self::c($img, $t['acc']);
        imagefilledrectangle($img, self::PAD, 92, self::PAD + 50, 96, $acc);

        $label = count($pts) > 3 ? 'WICHTIGE ERKENNTNISSE' : 'KERNPUNKTE';
        imagettftext($img, 28, 0, self::PAD, 140, self::c($img, $t['txt']), self::$fontB, $label);

        // Point-Cards
        $y = 175;
        $cardW = self::W - self::PAD * 2;
        foreach (array_slice($pts, 0, 4) as $i => $pt) {
            $wrapped = self::wrap($pt, self::$font, 18, $cardW - 90);
            $lineCount = substr_count($wrapped, "\n") + 1;
            $cardH = max(55, 25 + $lineCount * 28);

            // Card-BG
            self::roundRect($img, self::PAD, $y, self::PAD + $cardW, $y + $cardH, 10, self::c($img, $t['card']));

            // Nummer-Circle
            $cx = self::PAD + 32;
            $cy = $y + (int)($cardH / 2);
            imagefilledellipse($img, $cx, $cy, 36, 36, $acc);
            $numStr = (string)($i + 1);
            $nw = self::txtW($numStr, self::$fontB, 16);
            imagettftext($img, 16, 0, $cx - (int)($nw/2), $cy + 6, self::c($img, [255,255,255]), self::$fontB, $numStr);

            // Text
            imagettftext($img, 18, 0, self::PAD + 62, $y + 32, self::c($img, $t['txt']), self::$font, $wrapped);

            $y += $cardH + 14;
        }
        return self::save($img);
    }

    private static function slideHighlight(string $quote, array $t): ?string
    {
        $img = self::bg($t);
        $acc = self::c($img, $t['acc']);

        // Großes Anführungszeichen
        imagettftext($img, 160, 0, self::PAD - 10, 300, self::ca($img, $t['acc'], 80), self::$fontB, "\xe2\x80\x9c");

        // Vertikale Akzent-Linie
        imagefilledrectangle($img, self::PAD + 10, 220, self::PAD + 14, self::H - 200, $acc);

        // Zitat-Text
        $wrapped = self::wrap($quote, self::$font, 28, self::W - self::PAD * 2 - 80);
        $lines = explode("\n", $wrapped);
        $totalH = count($lines) * 42;
        $startY = (int)((self::H - $totalH) / 2) + 20;
        foreach ($lines as $i => $line) {
            imagettftext($img, 28, 0, self::PAD + 40, $startY + $i * 42, self::c($img, $t['txt']), self::$font, $line);
        }

        // Dekorative Punkte unten
        for ($i = 0; $i < 3; $i++) {
            imagefilledellipse($img, self::W / 2 - 30 + $i * 30, self::H - 70, 8, 8, $i === 1 ? $acc : self::c($img, $t['sub']));
        }
        return self::save($img);
    }

    private static function slideSummary(string $text, int $ch, int $tot, array $t): ?string
    {
        $img = self::bg($t);
        $acc = self::c($img, $t['acc']);

        // Deko-Kreise
        imagefilledellipse($img, self::W - 100, 80, 180, 180, self::ca($img, $t['acc2'], 60));

        // Label
        self::roundRect($img, self::PAD, 240, self::PAD + 200, 272, 14, $acc);
        imagettftext($img, 14, 0, self::PAD + 14, 264, self::c($img, [255,255,255]), self::$fontB, 'ZUSAMMENFASSUNG');

        // Text
        $wrapped = self::wrap($text, self::$font, 26, self::W - self::PAD * 2 - 40);
        $lines = explode("\n", $wrapped);
        $y = 320;
        foreach ($lines as $line) {
            imagettftext($img, 26, 0, self::PAD, $y, self::c($img, $t['txt']), self::$font, $line);
            $y += 40;
        }

        // Progress-Dots
        $dotX = (int)(self::W / 2) - ($tot * 12);
        for ($i = 1; $i <= $tot; $i++) {
            $col = $i <= $ch ? $acc : self::c($img, $t['sub']);
            imagefilledellipse($img, $dotX + $i * 24, self::H - 65, 12, 12, $col);
        }
        return self::save($img);
    }

    // === HELPERS ===

    private static function bg(array $t): \GdImage
    {
        $img = imagecreatetruecolor(self::W, self::H);
        imagesavealpha($img, true);
        $bg = $t['bg'];
        $card = $t['card'];
        // Diagonaler Gradient
        for ($y = 0; $y < self::H; $y++) {
            $r = $y / self::H;
            $col = imagecolorallocate($img,
                (int)($bg[0] + ($card[0] - $bg[0]) * $r * 0.5),
                (int)($bg[1] + ($card[1] - $bg[1]) * $r * 0.5),
                (int)($bg[2] + ($card[2] - $bg[2]) * $r * 0.5));
            imageline($img, 0, $y, self::W, $y, $col);
        }
        // Subtiles Raster-Pattern
        $grid = self::ca($img, $t['card'], 110);
        for ($x = 0; $x < self::W; $x += 60) imageline($img, $x, 0, $x, self::H, $grid);
        for ($y = 0; $y < self::H; $y += 60) imageline($img, 0, $y, self::W, $y, $grid);
        return $img;
    }

    private static function roundRect(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $col): void
    {
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $col);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $col);
        imagefilledellipse($img, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $col);
        imagefilledellipse($img, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $col);
    }

    private static function wrap(string $text, string $font, int $sz, int $maxW): string
    {
        $words = explode(' ', $text); $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = imagettfbbox($sz, 0, $font, $test);
            if (abs($box[2] - $box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; } else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }

    private static function txtW(string $text, string $font, int $sz): int
    {
        $box = imagettfbbox($sz, 0, $font, $text);
        return abs($box[2] - $box[0]);
    }

    private static function save(\GdImage $img): ?string
    {
        $path = self::OUT_DIR . '/' . uniqid('slide_') . '.png';
        $ok = imagepng($img, $path, 6);
        imagedestroy($img);
        return $ok ? $path : null;
    }
}

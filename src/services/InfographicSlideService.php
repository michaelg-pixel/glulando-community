<?php
/**
 * glulando.de — Infographic Slide Service v3.0
 * v3.0: ★ Gamma.app-Style — Glaseffekt-Cards, weiche Gradients, moderne Typografie
 *        Kein Grid-Overlay, saubere Layouts, Orb-Dekos, Accent-Lines
 */

namespace Glulando\Services;

class InfographicSlideService
{
    private const W = 1920;
    private const H = 1080;
    private const OUT = '/home/glulando/htdocs/glulando.de/storage/videos';
    private const PAD = 120;

    private static ?string $f = null;
    private static ?string $fb = null;
    private static bool $ok = false;
    private static bool $chk = false;

    private static array $themes = [
        ['bg'=>[15,23,42], 'bg2'=>[30,58,138], 'card'=>[30,41,59], 'acc'=>[99,102,241], 'acc2'=>[139,92,246], 'txt'=>[255,255,255], 'sub'=>[148,163,184]],
        ['bg'=>[17,24,39], 'bg2'=>[88,28,135], 'card'=>[30,27,75],  'acc'=>[168,85,247], 'acc2'=>[236,72,153], 'txt'=>[255,255,255], 'sub'=>[196,181,253]],
        ['bg'=>[2,44,34],  'bg2'=>[6,95,70],   'card'=>[6,78,59],   'acc'=>[16,185,129], 'acc2'=>[34,197,94],  'txt'=>[255,255,255], 'sub'=>[167,243,208]],
        ['bg'=>[15,23,42], 'bg2'=>[12,74,110],  'card'=>[30,58,82],  'acc'=>[6,182,212],  'acc2'=>[14,165,233], 'txt'=>[255,255,255], 'sub'=>[165,243,252]],
        ['bg'=>[30,20,10], 'bg2'=>[120,53,15],  'card'=>[55,35,20],  'acc'=>[245,158,11], 'acc2'=>[251,191,36], 'txt'=>[255,255,255], 'sub'=>[253,230,138]],
    ];

    private static function init(): bool
    {
        if (self::$chk) return self::$ok; self::$chk = true;
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagettftext')) return self::$ok = false;
        foreach (['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf'] as $p) if (file_exists($p)) { self::$f = $p; break; }
        foreach (['/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf'] as $p) if (file_exists($p)) { self::$fb = $p; break; }
        if (!self::$f) return self::$ok = false;
        if (!self::$fb) self::$fb = self::$f;
        return self::$ok = true;
    }

    public static function extractFromScript(string $script, string $title, string $lang = 'de'): array
    {
        if (mb_strlen($script) < 100) return ['title'=>$title,'key_points'=>[],'highlight'=>'','summary'=>''];
        $sents = preg_split('/(?<=[.!?])\s+/', $script);
        $sents = array_values(array_filter($sents, fn($s) => mb_strlen(trim($s)) > 25));
        $pts = [];
        foreach (array_slice($sents, 1, 10) as $s) { $s = trim($s); if (mb_strlen($s) > 35 && mb_strlen($s) < 140 && count($pts) < 5) $pts[] = $s; }
        $mid = array_slice($sents, (int)(count($sents)*0.3), (int)(count($sents)*0.35));
        usort($mid, fn($a,$b) => mb_strlen($b) - mb_strlen($a));
        $hl = !empty($mid) ? mb_substr(trim($mid[0]), 0, 150) : '';
        $sum = '';
        for ($i = count($sents)-1; $i > 0; $i--) { if (mb_strlen(trim($sents[$i])) > 30) { $sum = trim($sents[$i]); break; } }
        return ['title'=>$title,'key_points'=>$pts,'highlight'=>$hl,'summary'=>$sum];
    }

    public static function generateForLesson(array $d, int $ch, int $tot, int $ti = -1, ?array $theme = null): array
    {
        if (!self::init()) return [];
        if (!is_dir(self::OUT)) @mkdir(self::OUT, 0755, true);
        $t = $theme ?? self::$themes[($ti < 0 ? $ch : $ti) % count(self::$themes)];
        if (!isset($t['bg2'])) $t['bg2'] = $t['card'];
        $files = [];
        try {
            $f = self::slideTitle($d['title'] ?? "Kapitel {$ch}", $ch, $tot, $t); if ($f) $files[] = $f;
            if (!empty($d['key_points'])) { $f = self::slidePoints($d['key_points'], $d['title'] ?? '', $t); if ($f) $files[] = $f; }
            if (!empty($d['highlight'])) { $f = self::slideQuote($d['highlight'], $t); if ($f) $files[] = $f; }
            if (count($files) < 2 && !empty($d['summary'])) { $f = self::slideSummary($d['summary'], $ch, $tot, $t); if ($f) $files[] = $f; }
        } catch (\Throwable $e) {}
        return array_filter($files);
    }

    // ═══ GAMMA-STYLE SLIDES ═══

    private static function slideTitle(string $title, int $ch, int $tot, array $t): ?string
    {
        $img = self::canvas($t);
        // Große Orbs
        self::orb($img, self::W - 200, 180, 300, $t['acc'], 40);
        self::orb($img, 150, self::H - 150, 200, $t['acc2'], 50);
        self::orb($img, self::W - 400, self::H - 100, 120, $t['acc'], 60);
        // Badge
        $badge = "KAPITEL {$ch} VON {$tot}";
        $bw = self::tw($badge, self::$fb, 16) + 40;
        self::pill($img, self::PAD, 320, $bw, 42, $t['acc']);
        imagettftext($img, 16, 0, self::PAD + 20, 348, self::c($img, [255,255,255]), self::$fb, $badge);
        // Accent line
        imagefilledrectangle($img, self::PAD, 385, self::PAD + 80, 389, self::c($img, $t['acc']));
        // Title
        $wrapped = self::wrap($title, self::$fb, 54, self::W - self::PAD * 2 - 200);
        $y = 460;
        foreach (explode("\n", $wrapped) as $line) {
            imagettftext($img, 54, 0, self::PAD, $y, self::c($img, $t['txt']), self::$fb, $line);
            $y += 76;
        }
        // Progress dots
        self::dots($img, $ch, $tot, $t);
        return self::save($img);
    }

    private static function slidePoints(array $pts, string $heading, array $t): ?string
    {
        $img = self::canvas($t);
        self::orb($img, self::W - 80, self::H - 80, 220, $t['acc2'], 55);
        // Section label
        $label = mb_strtoupper(mb_substr($heading, 0, 60));
        imagettftext($img, 15, 0, self::PAD, 100, self::c($img, $t['sub']), self::$f, $label);
        imagefilledrectangle($img, self::PAD, 115, self::PAD + 60, 119, self::c($img, $t['acc']));
        // Heading
        imagettftext($img, 36, 0, self::PAD, 175, self::c($img, $t['txt']), self::$fb, 'WICHTIGE ERKENNTNISSE');
        // Cards
        $y = 220; $cw = self::W - self::PAD * 2;
        foreach (array_slice($pts, 0, 4) as $i => $pt) {
            $wrapped = self::wrap($pt, self::$f, 22, $cw - 110);
            $lc = substr_count($wrapped, "\n") + 1;
            $ch2 = max(75, 30 + $lc * 34);
            // Glass card
            self::glass($img, self::PAD, $y, self::PAD + $cw, $y + $ch2, $t);
            // Number circle
            $cx = self::PAD + 42; $cy = $y + (int)($ch2 / 2);
            imagefilledellipse($img, $cx, $cy, 44, 44, self::c($img, $t['acc']));
            $nw = self::tw((string)($i+1), self::$fb, 18);
            imagettftext($img, 18, 0, $cx - (int)($nw/2), $cy + 7, self::c($img, [255,255,255]), self::$fb, (string)($i+1));
            // Text
            $ty = $y + 38;
            foreach (explode("\n", $wrapped) as $line) {
                imagettftext($img, 22, 0, self::PAD + 80, $ty, self::c($img, $t['txt']), self::$f, $line);
                $ty += 34;
            }
            $y += $ch2 + 18;
        }
        return self::save($img);
    }

    private static function slideQuote(string $quote, array $t): ?string
    {
        $img = self::canvas($t);
        self::orb($img, self::W / 2, self::H / 2, 500, $t['acc'], 80);
        self::orb($img, 200, 200, 200, $t['acc2'], 70);
        // Big quote mark
        imagettftext($img, 200, 0, self::PAD, 420, self::c($img, $t['acc']), self::$fb, "\xe2\x80\x9c");
        // Vertical accent
        imagefilledrectangle($img, self::PAD + 20, 320, self::PAD + 25, self::H - 320, self::c($img, $t['acc']));
        // Quote text centered
        $wrapped = self::wrap($quote, self::$f, 34, self::W - self::PAD * 2 - 120);
        $lines = explode("\n", $wrapped);
        $startY = (int)((self::H - count($lines) * 52) / 2) + 30;
        foreach ($lines as $i => $line) {
            imagettftext($img, 34, 0, self::PAD + 60, $startY + $i * 52, self::c($img, $t['txt']), self::$f, $line);
        }
        // Dots decoration
        for ($i = 0; $i < 3; $i++) {
            imagefilledellipse($img, (int)(self::W/2) - 30 + $i * 30, self::H - 100, 10, 10, $i === 1 ? self::c($img, $t['acc']) : self::c($img, $t['sub']));
        }
        return self::save($img);
    }

    private static function slideSummary(string $text, int $ch, int $tot, array $t): ?string
    {
        $img = self::canvas($t);
        self::orb($img, self::W - 200, 150, 250, $t['acc2'], 50);
        // Badge
        self::pill($img, self::PAD, 360, 280, 42, $t['acc']);
        imagettftext($img, 16, 0, self::PAD + 20, 388, self::c($img, [255,255,255]), self::$fb, 'ZUSAMMENFASSUNG');
        // Glass card for summary
        $wrapped = self::wrap($text, self::$f, 30, self::W - self::PAD * 2 - 100);
        $lines = explode("\n", $wrapped);
        $cardH = max(120, count($lines) * 46 + 60);
        self::glass($img, self::PAD, 430, self::W - self::PAD, 430 + $cardH, $t);
        $y = 480;
        foreach ($lines as $line) {
            imagettftext($img, 30, 0, self::PAD + 40, $y, self::c($img, $t['txt']), self::$f, $line);
            $y += 46;
        }
        self::dots($img, $ch, $tot, $t);
        return self::save($img);
    }

    // ═══ GAMMA-STYLE HELPERS ═══

    /** Smooth gradient canvas — kein Grid */
    private static function canvas(array $t): \GdImage
    {
        $img = imagecreatetruecolor(self::W, self::H);
        imagesavealpha($img, true);
        $bg = $t['bg']; $bg2 = $t['bg2'] ?? $t['card'];
        // Diagonaler Gradient
        for ($y = 0; $y < self::H; $y++) {
            $r = $y / self::H;
            $xShift = $r * 0.3;
            for ($x = 0; $x < self::W; $x += 4) {
                $xr = $x / self::W;
                $mix = ($r * 0.7 + $xr * 0.3);
                $cr = (int)($bg[0] + ($bg2[0] - $bg[0]) * $mix);
                $cg = (int)($bg[1] + ($bg2[1] - $bg[1]) * $mix);
                $cb = (int)($bg[2] + ($bg2[2] - $bg[2]) * $mix);
                imagefilledrectangle($img, $x, $y, $x + 3, $y, imagecolorallocate($img, max(0,min(255,$cr)), max(0,min(255,$cg)), max(0,min(255,$cb))));
            }
        }
        return $img;
    }

    /** Glaseffekt-Card — halbtransparent mit hellem Rand */
    private static function glass(\GdImage $img, int $x1, int $y1, int $x2, int $y2, array $t): void
    {
        // Card body (semi-transparent)
        $card = imagecolorallocatealpha($img, $t['card'][0], $t['card'][1], $t['card'][2], 40);
        self::rr($img, $x1, $y1, $x2, $y2, 16, $card);
        // Top border glow
        $glow = imagecolorallocatealpha($img, $t['acc'][0], $t['acc'][1], $t['acc'][2], 80);
        imagefilledrectangle($img, $x1 + 16, $y1, $x2 - 16, $y1 + 2, $glow);
        // Subtle inner border
        $border = imagecolorallocatealpha($img, 255, 255, 255, 110);
        imagerectangle($img, $x1 + 1, $y1 + 1, $x2 - 1, $y2 - 1, $border);
    }

    /** Weicher Orb — Gamma-typisch */
    private static function orb(\GdImage $img, int $cx, int $cy, int $size, array $col, int $alpha): void
    {
        for ($r = $size; $r > 10; $r -= 4) {
            $a = (int)($alpha + (127 - $alpha) * (1 - $r / $size));
            $c = imagecolorallocatealpha($img, $col[0], $col[1], $col[2], min(126, $a));
            imagefilledellipse($img, $cx, $cy, $r, $r, $c);
        }
    }

    /** Pill-Badge */
    private static function pill(\GdImage $img, int $x, int $y, int $w, int $h, array $col): void
    {
        self::rr($img, $x, $y, $x + $w, $y + $h, (int)($h / 2), self::c($img, $col));
    }

    /** Progress dots */
    private static function dots(\GdImage $img, int $ch, int $tot, array $t): void
    {
        $dx = (int)(self::W / 2) - ($tot * 14);
        for ($i = 1; $i <= $tot; $i++) {
            imagefilledellipse($img, $dx + $i * 28, self::H - 80, 14, 14, $i <= $ch ? self::c($img, $t['acc']) : self::c($img, $t['sub']));
        }
    }

    private static function rr(\GdImage $img, int $x1, int $y1, int $x2, int $y2, int $r, int $col): void
    {
        imagefilledrectangle($img, $x1+$r, $y1, $x2-$r, $y2, $col); imagefilledrectangle($img, $x1, $y1+$r, $x2, $y2-$r, $col);
        imagefilledellipse($img, $x1+$r, $y1+$r, $r*2, $r*2, $col); imagefilledellipse($img, $x2-$r, $y1+$r, $r*2, $r*2, $col);
        imagefilledellipse($img, $x1+$r, $y2-$r, $r*2, $r*2, $col); imagefilledellipse($img, $x2-$r, $y2-$r, $r*2, $r*2, $col);
    }

    private static function c(\GdImage $img, array $rgb): int { return imagecolorallocate($img, $rgb[0], $rgb[1], $rgb[2]); }
    private static function wrap(string $t, string $f, int $s, int $mw): string
    {
        $words = explode(' ', $t); $lines = []; $line = '';
        foreach ($words as $w) { $test = $line ? "$line $w" : $w; $box = imagettfbbox($s, 0, $f, $test); if (abs($box[2]-$box[0]) > $mw && $line) { $lines[] = $line; $line = $w; } else $line = $test; }
        if ($line) $lines[] = $line; return implode("\n", $lines);
    }
    private static function tw(string $t, string $f, int $s): int { $b = imagettfbbox($s, 0, $f, $t); return abs($b[2]-$b[0]); }
    private static function save(\GdImage $img): ?string
    {
        $p = self::OUT . '/' . uniqid('slide_') . '.png';
        $ok = imagepng($img, $p, 6); imagedestroy($img); return $ok ? $p : null;
    }
}

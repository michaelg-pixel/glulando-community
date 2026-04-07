<?php
/**
 * glulando.de — Course Box Cover Service v1.1
 * v1.1: FIX crc32 negativ, robustere Font-Fallbacks
 * v1.0: 3D-Produktbox-Cover fuer Kurse (PHP GD)
 */
namespace Glulando\Services;

class CourseBoxCoverService
{
    private const W = 800;
    private const H = 1000;
    private const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
    private const FONT_BOLD = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/public/uploads/covers';

    private static array $palettes = [
        ['front1'=>[30,64,175],  'front2'=>[99,102,241], 'side'=>[20,44,120],  'top'=>[120,130,230], 'accent'=>[250,204,21]],
        ['front1'=>[88,28,135],  'front2'=>[168,85,247], 'side'=>[60,18,95],   'top'=>[190,130,255], 'accent'=>[52,211,153]],
        ['front1'=>[6,78,59],    'front2'=>[34,197,94],  'side'=>[4,55,42],    'top'=>[80,220,140],  'accent'=>[251,191,36]],
        ['front1'=>[153,27,27],  'front2'=>[239,68,68],  'side'=>[110,20,20],  'top'=>[255,120,120], 'accent'=>[253,224,71]],
        ['front1'=>[30,41,59],   'front2'=>[14,116,144], 'side'=>[20,28,42],   'top'=>[60,170,200],  'accent'=>[249,115,22]],
        ['front1'=>[55,48,163],  'front2'=>[129,140,248],'side'=>[40,35,120],  'top'=>[160,170,255], 'accent'=>[244,114,182]],
    ];

    public static function generate(string $title, string $subtitle = '', int $paletteIdx = -1): array
    {
        if (!is_dir(self::OUT_DIR)) @mkdir(self::OUT_DIR, 0755, true);

        // v1.1 FIX: abs() — crc32 kann negativ sein
        if ($paletteIdx < 0) $paletteIdx = abs(crc32($title)) % count(self::$palettes);
        $pal = self::$palettes[$paletteIdx];

        // v1.1: Font-Existenz pruefen
        $font = file_exists(self::FONT_BOLD) ? self::FONT_BOLD : self::FONT;
        $fontRegular = file_exists(self::FONT) ? self::FONT : $font;

        $img = imagecreatetruecolor(self::W, self::H);
        imagesavealpha($img, true);
        imagealphablending($img, true);

        $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $transparent);

        $boxW = 460; $boxH = 620; $depth = 70;
        $boxX = 140; $boxY = 180;
        $skewY = 40;

        // Schatten
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 100);
        imagefilledpolygon($img, [
            $boxX + 15, $boxY + $boxH + 15,
            $boxX + $boxW + 15, $boxY + $boxH + 15,
            $boxX + $boxW + $depth + 15, $boxY + $boxH - $skewY + 15,
            $boxX + $depth + 15, $boxY + $boxH - $skewY + 15,
        ], $shadow);

        // Seite (rechts)
        $sideColor = imagecolorallocate($img, ...$pal['side']);
        imagefilledpolygon($img, [
            $boxX + $boxW, $boxY,
            $boxX + $boxW + $depth, $boxY - $skewY,
            $boxX + $boxW + $depth, $boxY + $boxH - $skewY,
            $boxX + $boxW, $boxY + $boxH,
        ], $sideColor);
        $edgeColor = imagecolorallocatealpha($img, 255, 255, 255, 110);
        imageline($img, $boxX+$boxW, $boxY, $boxX+$boxW+$depth, $boxY-$skewY, $edgeColor);
        imageline($img, $boxX+$boxW+$depth, $boxY-$skewY, $boxX+$boxW+$depth, $boxY+$boxH-$skewY, $edgeColor);

        // Oberseite
        $topColor = imagecolorallocate($img, ...$pal['top']);
        imagefilledpolygon($img, [
            $boxX, $boxY, $boxX + $depth, $boxY - $skewY,
            $boxX + $boxW + $depth, $boxY - $skewY, $boxX + $boxW, $boxY,
        ], $topColor);

        // Vorderseite (Gradient)
        for ($y = 0; $y < $boxH; $y++) {
            $ratio = $y / $boxH;
            $r = (int)($pal['front1'][0] + ($pal['front2'][0] - $pal['front1'][0]) * $ratio);
            $g = (int)($pal['front1'][1] + ($pal['front2'][1] - $pal['front1'][1]) * $ratio);
            $b = (int)($pal['front1'][2] + ($pal['front2'][2] - $pal['front1'][2]) * $ratio);
            $col = imagecolorallocate($img, $r, $g, $b);
            imageline($img, $boxX, $boxY + $y, $boxX + $boxW - 1, $boxY + $y, $col);
        }

        // Rand
        $border = imagecolorallocatealpha($img, 255, 255, 255, 90);
        imagerectangle($img, $boxX, $boxY, $boxX + $boxW, $boxY + $boxH, $border);

        // Akzent-Streifen
        $accentColor = imagecolorallocate($img, ...$pal['accent']);
        imagefilledrectangle($img, $boxX, $boxY, $boxX + $boxW, $boxY + 8, $accentColor);

        // Badge
        $badgeY = $boxY + 40;
        imagefilledrectangle($img, $boxX + 25, $badgeY, $boxX + 195, $badgeY + 36, $accentColor);
        $badgeText = imagecolorallocate($img, 20, 20, 20);
        imagettftext($img, 13, 0, $boxX + 38, $badgeY + 25, $badgeText, $font, 'VIDEO KURS');

        // Titel
        $white = imagecolorallocate($img, 255, 255, 255);
        $titleLines = self::wrapText($title, $font, 30, $boxW - 60);
        $titleY = $boxY + 140;
        foreach (explode("\n", $titleLines) as $line) {
            $box = imagettfbbox(30, 0, $font, $line);
            $tw = abs($box[2] - $box[0]);
            $tx = $boxX + ($boxW - $tw) / 2;
            imagettftext($img, 30, 0, (int)$tx, $titleY, $white, $font, $line);
            $titleY += 44;
        }

        // Trennlinie
        $lineY = $titleY + 15;
        imagefilledrectangle($img, $boxX + 60, $lineY, $boxX + $boxW - 60, $lineY + 2, $accentColor);

        // Subtitle
        if ($subtitle) {
            $muted = imagecolorallocatealpha($img, 220, 220, 230, 30);
            $subLines = self::wrapText($subtitle, $fontRegular, 16, $boxW - 80);
            $subY = $lineY + 30;
            foreach (explode("\n", $subLines) as $sl) {
                $box2 = imagettfbbox(16, 0, $fontRegular, $sl);
                $sw = abs($box2[2] - $box2[0]);
                $sx = $boxX + ($boxW - $sw) / 2;
                imagettftext($img, 16, 0, (int)$sx, $subY, $muted, $fontRegular, $sl);
                $subY += 24;
            }
        }

        // Branding
        $bottomY = $boxY + $boxH - 50;
        $brandColor = imagecolorallocatealpha($img, 200, 200, 210, 50);
        imagettftext($img, 12, 0, $boxX + 25, $bottomY, $brandColor, $fontRegular, 'glulando.de');

        // Glanzeffekt
        for ($y = 0; $y < 120; $y++) {
            $alpha = (int)(115 + ($y / 120) * 12);
            $gloss = imagecolorallocatealpha($img, 255, 255, 255, min(127, $alpha));
            imageline($img, $boxX + 1, $boxY + $y + 1, $boxX + $boxW - 1, $boxY + $y + 1, $gloss);
        }

        $filename = 'cover_' . md5($title . time()) . '.png';
        $filepath = self::OUT_DIR . '/' . $filename;
        imagepng($img, $filepath, 5);
        imagedestroy($img);

        return ['success' => true, 'file' => $filepath, 'url' => '/uploads/covers/' . $filename, 'filename' => $filename];
    }

    public static function generateForCourse(int $courseId): ?string
    {
        $db = \Glulando\Core\Database::getInstance();
        $course = $db->queryOne("SELECT title, description FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return null;
        $result = self::generate($course->title, $course->description ?? '');
        if (!$result['success']) return null;
        $db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$result['url'], $courseId]);
        return $result['url'];
    }

    private static function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text);
        $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = imagettfbbox($size, 0, $font, $test);
            if (abs($box[2] - $box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; }
            else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }
}

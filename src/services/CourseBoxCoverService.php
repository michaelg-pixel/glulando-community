<?php
/**
 * glulando.de — Course Box Cover Service v1.2
 * v1.2: Fallback auf imagestring() wenn FreeType/Fonts fehlen; Directory-Check; Exception-safe
 * v1.1: FIX crc32 negativ, robustere Font-Fallbacks
 * v1.0: 3D-Produktbox-Cover fuer Kurse (PHP GD)
 */
namespace Glulando\Services;

class CourseBoxCoverService
{
    private const W = 800;
    private const H = 1000;
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/public/uploads/covers';

    // Moegliche Font-Pfade (erster existierende wird genutzt)
    private static array $fontCandidates = [
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
        '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-B.ttf',
        '/usr/share/fonts/truetype/ubuntu/Ubuntu-R.ttf',
        '/usr/share/fonts/TTF/DejaVuSans-Bold.ttf',
        '/usr/share/fonts/TTF/DejaVuSans.ttf',
    ];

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
        // Verzeichnis sicherstellen
        if (!is_dir(self::OUT_DIR)) {
            if (!mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                throw new \RuntimeException('Cover-Verzeichnis konnte nicht erstellt werden: ' . self::OUT_DIR);
            }
        }
        if (!is_writable(self::OUT_DIR)) {
            throw new \RuntimeException('Cover-Verzeichnis nicht beschreibbar: ' . self::OUT_DIR);
        }

        if ($paletteIdx < 0) $paletteIdx = abs(crc32($title)) % count(self::$palettes);
        $pal = self::$palettes[$paletteIdx];

        // Font suchen
        $font = null;
        foreach (self::$fontCandidates as $f) {
            if (file_exists($f)) { $font = $f; break; }
        }
        $hasTtf = $font !== null && function_exists('imagettftext');

        $img = imagecreatetruecolor(self::W, self::H);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        // Hintergrund transparent
        $bg = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $bg);

        $boxW = 460; $boxH = 620; $depth = 70;
        $boxX = 140; $boxY = 180; $skewY = 40;

        // Schatten
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 100);
        imagefilledpolygon($img, [$boxX+15,$boxY+$boxH+15, $boxX+$boxW+15,$boxY+$boxH+15, $boxX+$boxW+$depth+15,$boxY+$boxH-$skewY+15, $boxX+$depth+15,$boxY+$boxH-$skewY+15], $shadow);

        // Seite
        $sideColor = imagecolorallocate($img, ...$pal['side']);
        imagefilledpolygon($img, [$boxX+$boxW,$boxY, $boxX+$boxW+$depth,$boxY-$skewY, $boxX+$boxW+$depth,$boxY+$boxH-$skewY, $boxX+$boxW,$boxY+$boxH], $sideColor);

        // Oberseite
        $topColor = imagecolorallocate($img, ...$pal['top']);
        imagefilledpolygon($img, [$boxX,$boxY, $boxX+$depth,$boxY-$skewY, $boxX+$boxW+$depth,$boxY-$skewY, $boxX+$boxW,$boxY], $topColor);

        // Vorderseite Gradient
        for ($y = 0; $y < $boxH; $y++) {
            $r = $pal['front1'][0]; $g = $pal['front1'][1]; $b = $pal['front1'][2];
            $r2 = $pal['front2'][0]; $g2 = $pal['front2'][1]; $b2 = $pal['front2'][2];
            $ratio = $y / $boxH;
            $col = imagecolorallocate($img, (int)($r+($r2-$r)*$ratio), (int)($g+($g2-$g)*$ratio), (int)($b+($b2-$b)*$ratio));
            imageline($img, $boxX, $boxY+$y, $boxX+$boxW-1, $boxY+$y, $col);
        }

        $accentColor = imagecolorallocate($img, ...$pal['accent']);
        imagefilledrectangle($img, $boxX, $boxY, $boxX+$boxW, $boxY+8, $accentColor);

        // Badge
        $badgeY = $boxY + 40;
        imagefilledrectangle($img, $boxX+25, $badgeY, $boxX+185, $badgeY+32, $accentColor);
        $white  = imagecolorallocate($img, 255, 255, 255);
        $dark   = imagecolorallocate($img, 20, 20, 20);

        if ($hasTtf) {
            imagettftext($img, 12, 0, $boxX+36, $badgeY+23, $dark, $font, 'VIDEO KURS');
        } else {
            imagestring($img, 4, $boxX+36, $badgeY+8, 'VIDEO KURS', $dark);
        }

        // Titel (zentriert)
        $titleText = mb_substr($title, 0, 40);
        $titleY = $boxY + 140;
        if ($hasTtf) {
            $lines = self::wrapText($titleText, $font, 28, $boxW - 60);
            foreach (explode("\n", $lines) as $line) {
                $bbox = imagettfbbox(28, 0, $font, $line);
                $tw   = abs($bbox[2] - $bbox[0]);
                imagettftext($img, 28, 0, (int)($boxX+($boxW-$tw)/2), $titleY, $white, $font, $line);
                $titleY += 42;
            }
        } else {
            // imagestring Fallback — kein Wrapping noetig
            $cx = (int)($boxX + ($boxW - strlen($titleText) * 9) / 2);
            imagestring($img, 5, max($boxX+10, $cx), $titleY, $titleText, $white);
            $titleY += 28;
        }

        // Trennlinie
        $lineY = $titleY + 10;
        imagefilledrectangle($img, $boxX+60, $lineY, $boxX+$boxW-60, $lineY+2, $accentColor);

        // Subtitle
        if ($subtitle) {
            $subText = mb_substr($subtitle, 0, 60);
            $muted   = imagecolorallocate($img, 200, 200, 220);
            if ($hasTtf) {
                $subLines = self::wrapText($subText, $font, 14, $boxW - 80);
                $subY = $lineY + 24;
                foreach (explode("\n", $subLines) as $sl) {
                    $b2 = imagettfbbox(14, 0, $font, $sl);
                    $sw = abs($b2[2]-$b2[0]);
                    imagettftext($img, 14, 0, (int)($boxX+($boxW-$sw)/2), $subY, $muted, $font, $sl);
                    $subY += 20;
                }
            } else {
                imagestring($img, 3, $boxX+20, $lineY+20, $subText, $muted);
            }
        }

        // Branding
        $brand = imagecolorallocate($img, 180, 180, 200);
        if ($hasTtf) {
            imagettftext($img, 11, 0, $boxX+20, $boxY+$boxH-30, $brand, $font, 'glulando.de');
        } else {
            imagestring($img, 2, $boxX+20, $boxY+$boxH-30, 'glulando.de', $brand);
        }

        // Glanzeffekt
        for ($y = 0; $y < 100; $y++) {
            $gloss = imagecolorallocatealpha($img, 255, 255, 255, min(127, 120 + $y));
            imageline($img, $boxX+1, $boxY+$y+1, $boxX+$boxW-1, $boxY+$y+1, $gloss);
        }

        $filename = 'cover_' . md5($title . microtime()) . '.png';
        $filepath = self::OUT_DIR . '/' . $filename;
        $saved    = imagepng($img, $filepath, 6);
        imagedestroy($img);

        if (!$saved || !file_exists($filepath)) {
            throw new \RuntimeException('imagepng() konnte Datei nicht schreiben: ' . $filepath);
        }

        return ['success' => true, 'file' => $filepath, 'url' => '/uploads/covers/' . $filename, 'filename' => $filename];
    }

    public static function generateForCourse(int $courseId): ?string
    {
        $db     = \Glulando\Core\Database::getInstance();
        $course = $db->queryOne("SELECT title, description FROM courses WHERE id = ?", [$courseId]);
        if (!$course) return null;
        try {
            $result = self::generate($course->title, $course->description ?? '');
            $db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$result['url'], $courseId]);
            return $result['url'];
        } catch (\Throwable $e) {
            error_log("CourseBoxCoverService::generateForCourse: " . $e->getMessage());
            return null;
        }
    }

    private static function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text); $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box  = imagettfbbox($size, 0, $font, $test);
            if ($box && abs($box[2]-$box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; }
            else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }
}

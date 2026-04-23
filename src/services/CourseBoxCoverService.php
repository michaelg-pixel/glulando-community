<?php
/**
 * glulando.de — Course Box Cover Service v2.0
 * v2.0: Theme-Detection (13 Kategorien) + passende Farbpaletten + kontextuelle Badges + Thema-Icons
 * v1.2: Fallback imagestring() / Directory-Check / Exception-safe
 * v1.1: FIX crc32 negativ, robustere Font-Fallbacks
 * v1.0: 3D-Produktbox-Cover fuer Kurse (PHP GD)
 */
namespace Glulando\Services;

class CourseBoxCoverService
{
    private const W = 800;
    private const H = 1000;
    private const OUT_DIR = '/home/glulando/htdocs/glulando.de/public/uploads/covers';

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

    /** Theme-Mapping: Keywords -> Palette, Badge, Icon */
    private static array $themes = [
        'fitness'   => ['k'=>['fitness','workout','sport','muskel','training','abnehmen','body','cardio','yoga','gym','kraft'],
            'p'=>['f1'=>[185,28,28],'f2'=>[249,115,22],'s'=>[120,20,20],'t'=>[255,150,100],'a'=>[253,224,71]], 'b'=>'FITNESS KURS', 'i'=>'bolt'],
        'business'  => ['k'=>['business','geld','umsatz','unternehmer','startup','finanz','money','investment','freelance','gehalt'],
            'p'=>['f1'=>[30,58,138],'f2'=>[59,130,246],'s'=>[20,42,100],'t'=>[100,160,255],'a'=>[250,204,21]], 'b'=>'BUSINESS KURS', 'i'=>'chart'],
        'marketing' => ['k'=>['marketing','ads','facebook','instagram','social','content','werbung','verkauf','sales','funnel','reichweite'],
            'p'=>['f1'=>[157,23,77],'f2'=>[236,72,153],'s'=>[110,15,55],'t'=>[255,130,190],'a'=>[250,204,21]], 'b'=>'MARKETING', 'i'=>'rocket'],
        'tech'      => ['k'=>['code','programm','python','javascript',' ai ','ki ','tech','software','web','develop','react'],
            'p'=>['f1'=>[15,23,42],'f2'=>[14,165,233],'s'=>[8,12,24],'t'=>[80,180,220],'a'=>[34,197,94]], 'b'=>'TECH KURS', 'i'=>'code'],
        'health'    => ['k'=>['gesundheit','heil','therapie','wellness','ernaehrung','ernährung','nutrition','health','immun','vital'],
            'p'=>['f1'=>[6,78,59],'f2'=>[34,197,94],'s'=>[4,55,42],'t'=>[80,220,140],'a'=>[251,191,36]], 'b'=>'GESUNDHEIT', 'i'=>'leaf'],
        'mindset'   => ['k'=>['mindset','erfolg','motivation','ziel','persoenlich','persönlich','personal','coach','success','selbstbewusst'],
            'p'=>['f1'=>[55,48,163],'f2'=>[129,140,248],'s'=>[40,35,120],'t'=>[160,170,255],'a'=>[244,114,182]], 'b'=>'COACHING', 'i'=>'star'],
        'spiritual' => ['k'=>['spirit','seele','energie','chakra','manifest','bewusst','meditation','achtsam','engel','tarot'],
            'p'=>['f1'=>[88,28,135],'f2'=>[168,85,247],'s'=>[60,18,95],'t'=>[190,130,255],'a'=>[52,211,153]], 'b'=>'SPIRITUELL', 'i'=>'sparkle'],
        'food'      => ['k'=>['kochen','rezept','backen','essen','kueche','küche','food','diet','vegan'],
            'p'=>['f1'=>[154,52,18],'f2'=>[251,146,60],'s'=>[100,30,10],'t'=>[255,180,120],'a'=>[250,204,21]], 'b'=>'KOCH KURS', 'i'=>'plate'],
        'relation'  => ['k'=>['liebe','beziehung','partner','dating','flirt','love','ehe','single'],
            'p'=>['f1'=>[190,24,93],'f2'=>[244,114,182],'s'=>[140,15,65],'t'=>[255,160,200],'a'=>[253,224,71]], 'b'=>'LIEBE', 'i'=>'heart'],
        'pet'       => ['k'=>['hund','katze','haustier','welpe','dog ','cat ','pet','pferd'],
            'p'=>['f1'=>[120,53,15],'f2'=>[217,119,6],'s'=>[85,35,10],'t'=>[255,170,80],'a'=>[34,197,94]], 'b'=>'HAUSTIER', 'i'=>'paw'],
        'music'     => ['k'=>['musik','singen','gitarre','klavier','instrument','music','gesang','komponist'],
            'p'=>['f1'=>[30,64,175],'f2'=>[124,58,237],'s'=>[20,44,120],'t'=>[160,120,230],'a'=>[250,204,21]], 'b'=>'MUSIK KURS', 'i'=>'note'],
        'art'       => ['k'=>['kunst','malen','zeichnen','design','kreativ','art ','foto','illustr'],
            'p'=>['f1'=>[192,38,211],'f2'=>[236,72,153],'s'=>[130,25,140],'t'=>[255,140,210],'a'=>[52,211,153]], 'b'=>'KREATIV KURS', 'i'=>'palette'],
        'realestate'=> ['k'=>['immobilien','haus','wohnung','vermiet','estate','makler'],
            'p'=>['f1'=>[30,41,59],'f2'=>[71,85,105],'s'=>[15,22,30],'t'=>[140,160,180],'a'=>[250,204,21]], 'b'=>'IMMOBILIEN', 'i'=>'house'],
        'default'   => ['k'=>[],
            'p'=>['f1'=>[30,64,175],'f2'=>[99,102,241],'s'=>[20,44,120],'t'=>[120,130,230],'a'=>[250,204,21]], 'b'=>'VIDEO KURS', 'i'=>'play'],
    ];

    public static function generate(string $title, string $subtitle = '', int $paletteIdx = -1): array
    {
        if (!is_dir(self::OUT_DIR)) {
            if (!mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                throw new \RuntimeException('Cover-Verzeichnis konnte nicht erstellt werden: ' . self::OUT_DIR);
            }
        }
        if (!is_writable(self::OUT_DIR)) {
            throw new \RuntimeException('Cover-Verzeichnis nicht beschreibbar: ' . self::OUT_DIR);
        }

        [$themeName, $theme] = self::detectTheme($title . ' ' . $subtitle);
        $pal = $theme['p'];

        $font = null;
        foreach (self::$fontCandidates as $f) {
            if (file_exists($f)) { $font = $f; break; }
        }
        $hasTtf = $font !== null && function_exists('imagettftext');

        $img = imagecreatetruecolor(self::W, self::H);
        imagealphablending($img, true);
        imagesavealpha($img, true);
        $bg = imagecolorallocatealpha($img, 0, 0, 0, 127);
        imagefill($img, 0, 0, $bg);

        $boxW = 460; $boxH = 620; $depth = 70;
        $boxX = 140; $boxY = 180; $skewY = 40;

        // Schatten
        $shadow = imagecolorallocatealpha($img, 0, 0, 0, 100);
        imagefilledpolygon($img, [$boxX+15,$boxY+$boxH+15, $boxX+$boxW+15,$boxY+$boxH+15, $boxX+$boxW+$depth+15,$boxY+$boxH-$skewY+15, $boxX+$depth+15,$boxY+$boxH-$skewY+15], $shadow);

        // Seite
        $sideColor = imagecolorallocate($img, ...$pal['s']);
        imagefilledpolygon($img, [$boxX+$boxW,$boxY, $boxX+$boxW+$depth,$boxY-$skewY, $boxX+$boxW+$depth,$boxY+$boxH-$skewY, $boxX+$boxW,$boxY+$boxH], $sideColor);

        // Oberseite
        $topColor = imagecolorallocate($img, ...$pal['t']);
        imagefilledpolygon($img, [$boxX,$boxY, $boxX+$depth,$boxY-$skewY, $boxX+$boxW+$depth,$boxY-$skewY, $boxX+$boxW,$boxY], $topColor);

        // Vorderseite Gradient
        for ($y = 0; $y < $boxH; $y++) {
            $ratio = $y / $boxH;
            $col = imagecolorallocate($img,
                (int)($pal['f1'][0]+($pal['f2'][0]-$pal['f1'][0])*$ratio),
                (int)($pal['f1'][1]+($pal['f2'][1]-$pal['f1'][1])*$ratio),
                (int)($pal['f1'][2]+($pal['f2'][2]-$pal['f1'][2])*$ratio)
            );
            imageline($img, $boxX, $boxY+$y, $boxX+$boxW-1, $boxY+$y, $col);
        }

        $accentColor = imagecolorallocate($img, ...$pal['a']);
        imagefilledrectangle($img, $boxX, $boxY, $boxX+$boxW, $boxY+8, $accentColor);

        // Kontextueller Badge
        $white = imagecolorallocate($img, 255, 255, 255);
        $dark  = imagecolorallocate($img, 20, 20, 20);
        $badgeY = $boxY + 40;
        $badgeText = $theme['b'];
        $badgeW = max(140, mb_strlen($badgeText) * ($hasTtf ? 10 : 9) + 30);
        imagefilledrectangle($img, $boxX+25, $badgeY, $boxX+25+$badgeW, $badgeY+32, $accentColor);
        if ($hasTtf) {
            imagettftext($img, 12, 0, $boxX+36, $badgeY+23, $dark, $font, $badgeText);
        } else {
            imagestring($img, 4, $boxX+36, $badgeY+8, $badgeText, $dark);
        }

        // Thema-Icon oben rechts
        self::drawIcon($img, $theme['i'], $boxX+$boxW-90, $boxY+40, 55, $white, $accentColor);

        // Titel zentriert
        $titleText = mb_substr($title, 0, 40);
        $titleY = $boxY + 200;
        if ($hasTtf) {
            $lines = self::wrapText($titleText, $font, 28, $boxW - 60);
            foreach (explode("\n", $lines) as $line) {
                $bbox = imagettfbbox(28, 0, $font, $line);
                $tw = abs($bbox[2] - $bbox[0]);
                imagettftext($img, 28, 0, (int)($boxX+($boxW-$tw)/2), $titleY, $white, $font, $line);
                $titleY += 42;
            }
        } else {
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
            $muted = imagecolorallocate($img, 220, 220, 240);
            if ($hasTtf) {
                $subLines = self::wrapText($subText, $font, 14, $boxW - 80);
                $subY = $lineY + 26;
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
        $brand = imagecolorallocate($img, 200, 200, 220);
        if ($hasTtf) {
            imagettftext($img, 11, 0, $boxX+20, $boxY+$boxH-30, $brand, $font, 'glulando.de');
        } else {
            imagestring($img, 2, $boxX+20, $boxY+$boxH-30, 'glulando.de', $brand);
        }

        // Glanz
        for ($y = 0; $y < 100; $y++) {
            $gloss = imagecolorallocatealpha($img, 255, 255, 255, min(127, 120 + $y));
            imageline($img, $boxX+1, $boxY+$y+1, $boxX+$boxW-1, $boxY+$y+1, $gloss);
        }

        $filename = 'cover_' . md5($title . microtime()) . '.png';
        $filepath = self::OUT_DIR . '/' . $filename;
        $saved = imagepng($img, $filepath, 6);
        imagedestroy($img);

        if (!$saved || !file_exists($filepath)) {
            throw new \RuntimeException('imagepng() konnte Datei nicht schreiben: ' . $filepath);
        }

        return ['success' => true, 'file' => $filepath, 'url' => '/uploads/covers/' . $filename, 'filename' => $filename, 'theme' => $themeName];
    }

    public static function generateForCourse(int $courseId): ?string
    {
        $db = \Glulando\Core\Database::getInstance();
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

    /** @return array{0:string,1:array} */
    private static function detectTheme(string $text): array
    {
        $lower = mb_strtolower(' ' . $text . ' ');
        $best = 'default'; $bestScore = 0;
        foreach (self::$themes as $name => $cfg) {
            if ($name === 'default') continue;
            $score = 0;
            foreach ($cfg['k'] as $k) {
                if (str_contains($lower, $k)) $score++;
            }
            if ($score > $bestScore) { $bestScore = $score; $best = $name; }
        }
        return [$best, self::$themes[$best]];
    }

    private static function drawIcon($img, string $type, int $x, int $y, int $size, int $main, int $accent): void
    {
        $cx = $x + (int)($size/2); $cy = $y + (int)($size/2);
        switch ($type) {
            case 'bolt':
                imagefilledpolygon($img, [$cx-3,$y+3, $cx+12,$cy-3, $cx+2,$cy-3, $cx+8,$y+$size-3, $cx-12,$cy+5, $cx-2,$cy+5], $main); break;
            case 'chart':
                imagefilledrectangle($img, $x+5,$cy+8, $x+14,$y+$size-5, $main);
                imagefilledrectangle($img, $cx-4,$cy-4, $cx+5,$y+$size-5, $main);
                imagefilledrectangle($img, $x+$size-14,$y+10, $x+$size-5,$y+$size-5, $main); break;
            case 'rocket':
                imagefilledpolygon($img, [$cx,$y+3, $cx+13,$cy+5, $cx-13,$cy+5], $main);
                imagefilledrectangle($img, $cx-9,$cy+5, $cx+9,$y+$size-10, $main);
                imagefilledellipse($img, $cx, $y+$size-5, 20, 10, $accent); break;
            case 'code':
                imagefilledpolygon($img, [$x+4,$cy, $x+17,$y+6, $x+17,$y+$size-6], $main);
                imagefilledpolygon($img, [$x+$size-4,$cy, $x+$size-17,$y+6, $x+$size-17,$y+$size-6], $main); break;
            case 'leaf':
                imagefilledellipse($img, $cx, $cy-3, $size-12, $size-6, $main);
                imageline($img, $cx, $cy, $cx, $y+$size-3, $accent);
                imageline($img, $cx+1, $cy, $cx+1, $y+$size-3, $accent); break;
            case 'star':
                self::drawStar($img, $cx, $cy, (int)($size/2)-3, $main); break;
            case 'sparkle':
                self::drawStar($img, $cx, $cy, (int)($size/2)-4, $main);
                imagefilledellipse($img, $x+6, $y+6, 7, 7, $accent);
                imagefilledellipse($img, $x+$size-6, $y+$size-6, 7, 7, $accent); break;
            case 'plate':
                imagefilledellipse($img, $cx, $cy, $size-5, $size-5, $main);
                imagefilledellipse($img, $cx, $cy, $size-18, $size-18, $accent); break;
            case 'heart':
                imagefilledellipse($img, $cx-8, $cy-3, 20, 20, $main);
                imagefilledellipse($img, $cx+8, $cy-3, 20, 20, $main);
                imagefilledpolygon($img, [$cx-17,$cy, $cx+17,$cy, $cx,$y+$size-3], $main); break;
            case 'paw':
                imagefilledellipse($img, $cx-10, $cy-6, 11, 13, $main);
                imagefilledellipse($img, $cx+10, $cy-6, 11, 13, $main);
                imagefilledellipse($img, $cx-19, $cy+7, 10, 11, $main);
                imagefilledellipse($img, $cx+19, $cy+7, 10, 11, $main);
                imagefilledellipse($img, $cx, $cy+10, 20, 17, $main); break;
            case 'note':
                imagefilledellipse($img, $cx-5, $y+$size-8, 15, 11, $main);
                imagefilledrectangle($img, $cx+1, $y+5, $cx+5, $y+$size-8, $main);
                imagefilledrectangle($img, $cx+1, $y+5, $cx+19, $y+10, $main); break;
            case 'palette':
                imagefilledellipse($img, $cx, $cy, $size-6, $size-6, $main);
                imagefilledellipse($img, $cx-11, $cy-9, 7, 7, $accent);
                imagefilledellipse($img, $cx+11, $cy-9, 7, 7, $accent);
                imagefilledellipse($img, $cx-11, $cy+9, 7, 7, $accent); break;
            case 'house':
                imagefilledpolygon($img, [$cx,$y+3, $x+3,$cy+3, $x+$size-3,$cy+3], $main);
                imagefilledrectangle($img, $x+9, $cy+3, $x+$size-9, $y+$size-3, $main); break;
            default: // play
                imagefilledellipse($img, $cx, $cy, $size-5, $size-5, $main);
                imagefilledpolygon($img, [$cx-5,$cy-10, $cx-5,$cy+10, $cx+10,$cy], $accent);
        }
    }

    private static function drawStar($img, int $cx, int $cy, int $r, int $color): void
    {
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $angle = -M_PI/2 + $i * M_PI/5;
            $dist = $i % 2 === 0 ? $r : (int)($r * 0.5);
            $points[] = (int)($cx + cos($angle) * $dist);
            $points[] = (int)($cy + sin($angle) * $dist);
        }
        imagefilledpolygon($img, $points, $color);
    }

    private static function wrapText(string $text, string $font, int $size, int $maxW): string
    {
        $words = explode(' ', $text); $lines = []; $line = '';
        foreach ($words as $w) {
            $test = $line ? "$line $w" : $w;
            $box = imagettfbbox($size, 0, $font, $test);
            if ($box && abs($box[2]-$box[0]) > $maxW && $line) { $lines[] = $line; $line = $w; }
            else $line = $test;
        }
        if ($line) $lines[] = $line;
        return implode("\n", $lines);
    }
}

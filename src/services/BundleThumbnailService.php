<?php
/**
 * glulando.de — BundleThumbnailService v1.0 (Jul 2026)
 *
 * Erzeugt automatisch ein Bundle-Cover als Collage aus den Thumbnails der
 * enthaltenen Kurse (GD). Layout je nach Anzahl:
 *   1 Kurs  -> Vollbild
 *   2 Kurse -> 2 nebeneinander
 *   3 Kurse -> 1 gross links + 2 gestapelt rechts
 *   4+      -> 2x2 Raster (erste 4)
 * Ausgabe: 800x450 (16:9) JPG unter /uploads/{wid}/bundles/.
 *
 * Kurs-Thumbnails koennen relativ (/uploads/...) ODER absolute glulando-URLs
 * sein. Beide werden nach Moeglichkeit lokal via DOCUMENT_ROOT gelesen, sonst
 * per HTTP nachgeladen (Fallback). Fail-safe: liefert null wenn nichts geht —
 * der Aufrufer darf dann einfach ohne Auto-Cover speichern.
 */

namespace Glulando\Services;

class BundleThumbnailService
{
    private const W = 800;
    private const H = 450;

    /**
     * @param int   $wid       WebApp-ID (fuer Upload-Pfad)
     * @param array $thumbUrls Liste von Kurs-Thumbnail-URLs (relativ oder absolut)
     * @return string|null     oeffentliche URL (/uploads/{wid}/bundles/xxx.jpg) oder null
     */
    public static function generate(int $wid, array $thumbUrls): ?string
    {
        if (!function_exists('imagecreatetruecolor')) return null;

        // Bilder laden (max. 4), leere/kaputte ueberspringen
        $imgs = [];
        foreach ($thumbUrls as $u) {
            if (count($imgs) >= 4) break;
            $u = trim((string)$u);
            if ($u === '') continue;
            $im = self::loadImage($u);
            if ($im) $imgs[] = $im;
        }
        if (!$imgs) return null;

        try {
            $canvas = imagecreatetruecolor(self::W, self::H);
            // Heller Letterbox-Hintergrund
            $bg = imagecolorallocate($canvas, 248, 250, 252);
            imagefilledrectangle($canvas, 0, 0, self::W, self::H, $bg);

            $cells = self::cells(count($imgs));
            foreach ($cells as $i => $c) {
                if (!isset($imgs[$i])) break;
                self::drawCover($canvas, $imgs[$i], $c[0], $c[1], $c[2], $c[3]);
            }

            // duenne Trennlinien fuer sauberes Raster
            $line = imagecolorallocate($canvas, 255, 255, 255);
            imagesetthickness($canvas, 4);
            if (count($imgs) >= 2) {
                // grobe Rahmen zwischen Zellen (optisch, nicht exakt pro Layout)
                foreach ($cells as $i => $c) {
                    if (!isset($imgs[$i])) break;
                    imagerectangle($canvas, $c[0], $c[1], $c[0] + $c[2] - 1, $c[1] + $c[3] - 1, $line);
                }
            }

            foreach ($imgs as $im) { @imagedestroy($im); }

            $dir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/{$wid}/bundles";
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                imagedestroy($canvas);
                return null;
            }
            $file = 'bundle_' . time() . '_' . bin2hex(random_bytes(4)) . '.jpg';
            imagejpeg($canvas, "{$dir}/{$file}", 88);
            imagedestroy($canvas);

            return "/uploads/{$wid}/bundles/{$file}";
        } catch (\Throwable $e) {
            error_log('[BundleThumbnail] ' . $e->getMessage());
            return null;
        }
    }

    /** Zell-Layout [x,y,w,h] je nach Bildanzahl. */
    private static function cells(int $n): array
    {
        $W = self::W; $H = self::H; $hw = intdiv($W, 2); $hh = intdiv($H, 2);
        if ($n <= 1) return [[0, 0, $W, $H]];
        if ($n === 2) return [[0, 0, $hw, $H], [$hw, 0, $hw, $H]];
        if ($n === 3) return [[0, 0, $hw, $H], [$hw, 0, $hw, $hh], [$hw, $hh, $hw, $hh]];
        return [[0, 0, $hw, $hh], [$hw, 0, $hw, $hh], [0, $hh, $hw, $hh], [$hw, $hh, $hw, $hh]];
    }

    /** Bild formatfuellend (cover) in die Zielzelle zeichnen. */
    private static function drawCover($canvas, $src, int $dx, int $dy, int $dw, int $dh): void
    {
        $sw = imagesx($src); $sh = imagesy($src);
        if ($sw < 1 || $sh < 1) return;
        $scale = max($dw / $sw, $dh / $sh);
        $cw = (int)round($dw / $scale);
        $ch = (int)round($dh / $scale);
        $sx = (int)max(0, ($sw - $cw) / 2);
        $sy = (int)max(0, ($sh - $ch) / 2);
        imagecopyresampled($canvas, $src, $dx, $dy, $sx, $sy, $dw, $dh, $cw, $ch);
    }

    /** URL -> GD-Resource. Erst lokal (DOCUMENT_ROOT), sonst HTTP. */
    private static function loadImage(string $url)
    {
        $data = self::readBytes($url);
        if ($data === null || strlen($data) < 200) return null;
        $im = @imagecreatefromstring($data);
        return $im ?: null;
    }

    /** Bytes lesen: relativer Pfad oder glulando-URL -> lokal; sonst cURL. */
    private static function readBytes(string $url): ?string
    {
        $root = $_SERVER['DOCUMENT_ROOT'] ?? '';

        // 1) Relativer Pfad -> direkt lokal
        if ($url[0] === '/' && strncmp($url, '//', 2) !== 0) {
            $local = $root . $url;
            if (is_file($local)) { $b = @file_get_contents($local); if ($b !== false) return $b; }
        }

        // 2) Absolute URL -> Pfad extrahieren, lokal versuchen
        $path = parse_url($url, PHP_URL_PATH);
        if ($path && $root) {
            $local = $root . $path;
            if (is_file($local)) { $b = @file_get_contents($local); if ($b !== false) return $b; }
        }

        // 3) HTTP-Fallback (nur echte URLs)
        if (preg_match('#^https?://#i', $url)) {
            try {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12,
                    CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                    CURLOPT_SSL_VERIFYPEER => false,
                ]);
                $b = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($code === 200 && $b !== false && $b !== '') return $b;
            } catch (\Throwable $e) {
                error_log('[BundleThumbnail] fetch: ' . $e->getMessage());
            }
        }
        return null;
    }
}

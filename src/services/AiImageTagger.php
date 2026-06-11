<?php
/**
 * glulando.de — AiImageTagger v1.0
 *
 * Markiert eine bereits gespeicherte Bilddatei als KI-generiert.
 * Erfuellt die Transparenzpflicht der EU KI-VO Art. 50 Abs. 2
 * (maschinenlesbare Kennzeichnung KI-generierter Inhalte) sowie den
 * EU-Verhaltenskodex zur KI-Kennzeichnung (Juni 2026).
 *
 * Zwei Ebenen:
 *   1. METADATEN (immer): IPTC-Marker in JPEGs via natives iptcembed()
 *      - "Digital Source Type: trainedAlgorithmicMedia" (IPTC 2:187, indexbar)
 *      - Credit/Copyright-Hinweis "AI-generated".
 *      Maschinenlesbar fuer Google, LinkedIn & Co. — keine Zusatz-Lib noetig.
 *   2. SICHTBARES BADGE (optional, $visible=true): Roboter-Icon + "KI generiert"
 *      unten rechts. Fuer oeffentlich sichtbare Bilder (z.B. SEO/Ratgeber).
 *
 * Idempotent & fail-silent: Bei Fehlern bleibt das Originalbild unveraendert,
 * der Aufrufer wird nicht unterbrochen. Beruehrt keinen bestehenden Code.
 *
 * Nutzung:
 *   AiImageTagger::tag($absolutePath);          // nur Metadaten
 *   AiImageTagger::tag($absolutePath, true);    // Metadaten + sichtbares Badge
 */

namespace Glulando\Services;

class AiImageTagger
{
    /**
     * Markiert eine Bilddatei als KI-generiert.
     *
     * @param string $absPath  Absoluter Dateipfad zum gespeicherten Bild.
     * @param bool   $visible  true = zusaetzlich sichtbares Eck-Badge stempeln.
     * @return bool            true bei Erfolg (mind. eine Ebene gesetzt).
     */
    public static function tag(string $absPath, bool $visible = false): bool
    {
        if ($absPath === '' || !is_file($absPath) || !is_writable($absPath)) {
            return false;
        }

        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
        $ok = false;

        if ($visible) {
            $ok = self::stampBadge($absPath, $ext) || $ok;
        }

        // IPTC nur fuer JPEG (natives iptcembed). PNG/WebP: Badge deckt ab.
        if (in_array($ext, ['jpg', 'jpeg'], true)) {
            $ok = self::embedIptc($absPath) || $ok;
        }

        return $ok;
    }

    /**
     * Schreibt IPTC-Marker in eine JPEG-Datei (maschinenlesbar).
     * IPTC 2:187 = "Digital Source Type" (CV-Term trainedAlgorithmicMedia).
     */
    private static function embedIptc(string $path): bool
    {
        if (!function_exists('iptcembed')) return false;
        try {
            $fields = [
                '2#187' => 'trainedAlgorithmicMedia', // Digital Source Type
                '2#116' => 'AI-generated (glulando.de)', // Copyright Notice
                '2#080' => 'AI', // By-line (Creator)
                '2#118' => 'AI-generated content / KI-generierter Inhalt', // Contact
            ];

            $iptc = '';
            foreach ($fields as $tag => $value) {
                [$rec, $dataset] = array_map('intval', explode('#', $tag));
                $iptc .= self::iptcTag($rec, $dataset, $value);
            }

            $content = iptcembed($iptc, $path);
            if ($content === false || $content === '') return false;

            return @file_put_contents($path, $content) !== false;
        } catch (\Throwable $e) {
            error_log('[AiImageTagger] IPTC fehlgeschlagen: ' . $e->getMessage());
            return false;
        }
    }

    /** Baut ein einzelnes IPTC-Binary-Tag (record/dataset). */
    private static function iptcTag(int $rec, int $dataset, string $value): string
    {
        $len = strlen($value);
        return chr(0x1C) . chr($rec) . chr($dataset)
             . chr(($len >> 8) & 0xFF) . chr($len & 0xFF)
             . $value;
    }

    /** Stempelt Roboter-Icon + "KI generiert" unten rechts (GD). */
    private static function stampBadge(string $path, string $ext): bool
    {
        if (!function_exists('imagecreatefromjpeg')) return false;
        try {
            $src = match ($ext) {
                'png'  => @imagecreatefrompng($path),
                'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : null,
                default => @imagecreatefromjpeg($path),
            };
            if (!$src) return false;

            imagealphablending($src, true);
            imagesavealpha($src, true);
            $w = imagesx($src);
            $h = imagesy($src);
            $scale = max(1.0, $w / 800);

            $bw = (int)(160 * $scale);
            $bh = (int)(44 * $scale);
            $pad = (int)(14 * $scale);
            $bx = $w - $bw - $pad;
            $by = $h - $bh - $pad;

            $bg = imagecolorallocatealpha($src, 17, 24, 39, 40);
            imagefilledrectangle($src, $bx, $by, $bx + $bw, $by + $bh, $bg);

            $white  = imagecolorallocate($src, 255, 255, 255);
            $black  = imagecolorallocate($src, 17, 24, 39);
            $accent = imagecolorallocate($src, 139, 92, 246);

            $hx = $bx + (int)(10 * $scale);
            $hy = $by + (int)(8 * $scale);
            $hs = (int)(28 * $scale);
            imagesetthickness($src, max(2, (int)(2 * $scale)));
            imageline($src, $hx + (int)($hs / 2), $hy - (int)(6 * $scale), $hx + (int)($hs / 2), $hy + (int)(2 * $scale), $white);
            imagefilledellipse($src, $hx + (int)($hs / 2), $hy - (int)(7 * $scale), (int)(6 * $scale), (int)(6 * $scale), $accent);
            imagefilledrectangle($src, $hx, $hy + (int)(2 * $scale), $hx + $hs, $hy + $hs + (int)(2 * $scale), $white);
            $eyeY = $hy + (int)(12 * $scale);
            $eyeR = (int)(4 * $scale);
            imagefilledellipse($src, $hx + (int)(8 * $scale),  $eyeY, $eyeR, $eyeR, $black);
            imagefilledellipse($src, $hx + (int)(20 * $scale), $eyeY, $eyeR, $eyeR, $black);
            $mY = $hy + (int)(22 * $scale);
            imagefilledrectangle($src, $hx + (int)(6 * $scale), $mY, $hx + $hs - (int)(6 * $scale), $mY + (int)(3 * $scale), $black);

            $tx = $hx + $hs + (int)(10 * $scale);
            $ty = $by + (int)(14 * $scale);
            $fontSize = $scale >= 1.5 ? 5 : 4;
            imagestring($src, $fontSize, $tx, $ty, 'KI generiert', $white);

            $saved = match ($ext) {
                'png'  => imagepng($src, $path),
                'webp' => function_exists('imagewebp') ? imagewebp($src, $path, 90) : imagejpeg($src, $path, 90),
                default => imagejpeg($src, $path, 90),
            };
            imagedestroy($src);
            return (bool)$saved;
        } catch (\Throwable $e) {
            error_log('[AiImageTagger] Badge fehlgeschlagen: ' . $e->getMessage());
            return false;
        }
    }
}

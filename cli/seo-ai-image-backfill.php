<?php
/**
 * glulando.de — SEO AI-Image Backfill CLI v1.0
 *
 * Versieht alle bereits gespeicherten SEO-Titelbilder nachtraeglich mit der
 * KI-Kennzeichnung gemaess EU KI-VO Art. 50:
 *   - sichtbares Badge (Roboter-Icon + "KI generiert") unten rechts
 *   - maschinenlesbare IPTC-Metadaten (Digital Source Type = trainedAlgorithmicMedia)
 *
 * Idempotent genug fuer den Praxisgebrauch: das Badge wird beim erneuten Lauf
 * ein zweites Mal gestempelt (gleiche Position, kaum sichtbarer Unterschied).
 * Darum standardmaessig nur Bilder OHNE bestehenden IPTC-Marker bearbeiten
 * (Marker-Check). Mit --force werden ALLE neu gestempelt.
 *
 * AUFRUF (auf VPS):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/seo-ai-image-backfill.php --dry        # nur zeigen, nichts aendern
 *   php cli/seo-ai-image-backfill.php              # nur ungetaggte Bilder
 *   php cli/seo-ai-image-backfill.php --limit=100  # max. N Bilder
 *   php cli/seo-ai-image-backfill.php --force      # ALLE neu stempeln
 *
 * Kein DB-Schreibzugriff. Bearbeitet ausschliesslich Dateien in
 * public/uploads/seo/. Fail-silent pro Datei.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Services\AiImageTagger;

$args  = getopt('', ['limit::', 'dry', 'force']);
$limit = isset($args['limit']) ? max(1, (int)$args['limit']) : 0; // 0 = alle
$dry   = isset($args['dry']);
$force = isset($args['force']);

$dir = __DIR__ . '/../public/uploads/seo';

echo "================================================\n";
echo "  SEO AI-Image Backfill v1.0  " . date('Y-m-d H:i:s') . "\n";
echo "================================================\n\n";

if (!is_dir($dir)) {
    echo "FEHLER: Verzeichnis nicht gefunden: {$dir}\n";
    exit(1);
}

$files = glob($dir . '/*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
sort($files);

$total = count($files);
if ($total === 0) { echo "Keine SEO-Bilder gefunden.\n"; exit(0); }

echo "Gefunden: {$total} Bild(er) in public/uploads/seo/\n";
echo $dry ? "Modus: DRY-RUN (keine Aenderung)\n" : "Modus: SCHREIBEND\n";
echo $force ? "Force: AN (alle neu stempeln)\n" : "Force: AUS (nur ungetaggte)\n";
echo "\n";

$tagged = 0; $skipped = 0; $failed = 0; $done = 0;

foreach ($files as $path) {
    $name = basename($path);

    // Bereits getaggt? IPTC-Marker im JPEG suchen (PNG/WebP: kein Marker -> immer taggen).
    $already = false;
    if (!$force) {
        $head = @file_get_contents($path);
        if ($head !== false && str_contains($head, 'trainedAlgorithmicMedia')) {
            $already = true;
        }
    }

    if ($already) {
        $skipped++;
        continue;
    }

    if ($dry) {
        echo "  ~ wuerde taggen: {$name}\n";
        $done++;
        if ($limit > 0 && $done >= $limit) break;
        continue;
    }

    $ok = AiImageTagger::tag($path, true); // sichtbares Badge + Metadaten (oeffentlich)
    if ($ok) {
        $tagged++;
        echo "  ✓ {$name}\n";
    } else {
        $failed++;
        echo "  ✗ {$name} (Tag fehlgeschlagen)\n";
    }

    $done++;
    if ($limit > 0 && $done >= $limit) break;
    usleep(50000); // 0,05s Drossel — schont I/O
}

echo "\n------------------------------------------------\n";
if ($dry) {
    echo "  DRY-RUN: {$done} Bild(er) wuerden getaggt, {$skipped} bereits getaggt.\n";
} else {
    echo "  Getaggt: {$tagged}   Uebersprungen: {$skipped}   Fehler: {$failed}\n";
}
echo "------------------------------------------------\n";
exit($failed > 0 && $tagged === 0 ? 1 : 0);

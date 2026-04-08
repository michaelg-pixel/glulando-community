<?php
/**
 * VSL Render Diagnose — testet EnhancedVideoRenderer mit 4 farbigen Slides
 * Aufruf: php scripts/vsl-render-test.php
 */
require __DIR__ . '/../vendor/autoload.php';

$dir = '/tmp/vsl_render_test';
if (!is_dir($dir)) mkdir($dir, 0755, true);

echo "=== VSL Render Test ===\n\n";

// 1) 4 deutlich verschiedene Slides erstellen
$colors = [
    ['ROT - HOOK', 200, 30, 30],
    ['GRUEN - PROBLEM', 30, 200, 30],
    ['BLAU - LOESUNG', 30, 30, 200],
    ['GELB - CTA', 200, 200, 30],
];
$slideFiles = [];
foreach ($colors as $i => $c) {
    $img = imagecreatetruecolor(1280, 720);
    $bg = imagecolorallocate($img, $c[1], $c[2], $c[3]);
    imagefill($img, 0, 0, $bg);
    $white = imagecolorallocate($img, 255, 255, 255);
    imagettftext($img, 48, 0, 300, 380, $white, '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf', $c[0]);
    $path = $dir . '/slide_' . $i . '.png';
    imagepng($img, $path);
    imagedestroy($img);
    $slideFiles[] = $path;
    echo "Slide {$i}: {$c[0]} (" . filesize($path) . " bytes)\n";
}

// 2) 12s stilles Audio
exec('ffmpeg -y -f lavfi -i anullsrc=r=44100:cl=mono -t 12 ' . $dir . '/silence.wav 2>&1');
echo "Audio: silence.wav\n\n";

// 3) EnhancedVideoRenderer testen
echo "--- EnhancedVideoRenderer Test ---\n";
$renderer = new \Glulando\Services\EnhancedVideoRenderer(1, 'de');
$result = $renderer->render($dir . '/silence.wav', [
    'title' => 'Test VSL',
    'topic' => 'test',
    'images' => $slideFiles,
    'visual' => ['use_broll' => false, 'broll_clips' => 0],
    'chapter_number' => 1,
    'total_chapters' => 1,
]);

echo "Success: " . ($result['success'] ? 'YES' : 'NO') . "\n";
echo "Mode: " . ($result['render_mode'] ?? '?') . "\n";
echo "File: " . ($result['file'] ?? 'none') . "\n";
echo "Duration: " . ($result['duration_seconds'] ?? 0) . "s\n";
echo "Error: " . ($result['error'] ?? 'none') . "\n\n";

if (!empty($result['file']) && file_exists($result['file'])) {
    echo "Filesize: " . filesize($result['file']) . " bytes\n\n";

    // 4) Frames extrahieren bei 1s, 4s, 8s
    echo "--- Frame Extraction ---\n";
    exec('ffmpeg -y -ss 1 -i ' . escapeshellarg($result['file']) . ' -frames:v 1 ' . $dir . '/f1.png 2>/dev/null');
    exec('ffmpeg -y -ss 4 -i ' . escapeshellarg($result['file']) . ' -frames:v 1 ' . $dir . '/f4.png 2>/dev/null');
    exec('ffmpeg -y -ss 8 -i ' . escapeshellarg($result['file']) . ' -frames:v 1 ' . $dir . '/f8.png 2>/dev/null');

    // 5) MD5 vergleichen
    $h1 = md5_file($dir . '/f1.png');
    $h4 = md5_file($dir . '/f4.png');
    $h8 = md5_file($dir . '/f8.png');

    echo "Frame @1s: {$h1}\n";
    echo "Frame @4s: {$h4}\n";
    echo "Frame @8s: {$h8}\n\n";

    if ($h1 === $h4 && $h4 === $h8) {
        echo "*** PROBLEM: Alle Frames identisch — kein Szenenwechsel! ***\n";
    } elseif ($h1 !== $h4 && $h4 !== $h8) {
        echo "OK: Alle Frames verschieden — Szenenwechsel funktioniert!\n";
    } else {
        echo "TEILWEISE: Manche Frames gleich, manche anders.\n";
    }

    // Video NICHT loeschen fuer manuelle Inspektion
    echo "\nVideo bleibt unter: " . $result['file'] . "\n";
    echo "Manuell pruefen: ffplay " . $result['file'] . "\n";
} else {
    echo "KEIN VIDEO ERSTELLT!\n";
}

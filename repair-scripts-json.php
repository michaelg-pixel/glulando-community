<?php
/**
 * scripts.json Repair v2 — korrekte Lade-Reihenfolge
 * Base-Files IMMER vor ihren Patches/Extensions
 * Aufruf: php8.5 repair-scripts-json.php
 */

$jsDir = __DIR__ . '/public/assets/js';
$outFile = $jsDir . '/scripts.json';
if (!is_dir($jsDir)) die("ERROR: {$jsDir} nicht gefunden.\n");

$allFiles = [];
foreach (scandir($jsDir) as $f) {
    if ($f === '.' || $f === '..' || $f === 'scripts.json') continue;
    if (pathinfo($f, PATHINFO_EXTENSION) !== 'js') continue;
    if (is_dir($jsDir . '/' . $f)) continue;
    $allFiles[] = $f;
}

// Sortierung: Base-Files VOR Derivaten
// member-agent-bubble.js MUSS vor member-agent-bubble-buddy.js laden
usort($allFiles, function($a, $b) {
    $aBase = pathinfo($a, PATHINFO_FILENAME);
    $bBase = pathinfo($b, PATHINFO_FILENAME);
    // Wenn a ein Prefix von b ist → a zuerst
    if (str_starts_with($bBase, $aBase . '-')) return -1;
    if (str_starts_with($aBase, $bBase . '-')) return 1;
    return strcmp($a, $b);
});

// Priority: app.js ganz vorne, dann boot/auth, dann core
$priority = ['app.js'];
$bootAuth = []; $core = []; $rest = [];

foreach ($allFiles as $f) {
    if ($f === 'app.js') continue;
    if (str_starts_with($f, 'boot-') || str_starts_with($f, 'auth-')) { $bootAuth[] = $f; continue; }
    if (in_array($f, ['toast-fix.js','dark-mode-kill.js','timezone-fix.js','api-resilience-patch.js',
                       'admin-editors.js','admin-pages.js','guest-mode.js','impersonate-pickup.js'])) {
        $core[] = $f; continue;
    }
    $rest[] = $f;
}

$scripts = array_merge($priority, $bootAuth, $core, $rest);
$scripts = array_values(array_unique($scripts));

$version = date('Ymd') . '-v' . (count($scripts) + 1000);
$json = json_encode(['version' => $version, 'scripts' => $scripts], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
file_put_contents($outFile, $json);

echo "OK: scripts.json repariert (v2)!\n";
echo "Version: {$version}\n";
echo "Dateien: " . count($scripts) . "\n";

// Verifizierung: Base-vor-Patch Check
$errors = 0;
$idx = array_flip($scripts);
$checks = [
    'member-agent-bubble.js' => 'member-agent-bubble-buddy.js',
    'admin-pages.js' => 'admin-pptx-course-btn-patch.js',
    'admin-pages.js' => 'admin-webinar-pptx-patch.js',
    'admin-editors.js' => 'admin-webinar-schedule.js',
    'community-v2.js' => 'community-enhance.js',
];
foreach ($checks as $base => $patch) {
    if (isset($idx[$base]) && isset($idx[$patch])) {
        if ($idx[$base] > $idx[$patch]) {
            echo "WARNUNG: {$base} (#{$idx[$base]}) laedt NACH {$patch} (#{$idx[$patch]})\n";
            $errors++;
        }
    }
}
if ($errors === 0) echo "Reihenfolge OK!\n";

echo "\nNaechste Schritte:\n";
echo "git add public/assets/js/scripts.json && git commit -m 'fix: scripts.json v2 correct load order' && git push origin main\n";

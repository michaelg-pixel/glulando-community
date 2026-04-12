<?php
/**
 * scripts.json Repair — liest ALLE .js Dateien aus public/assets/js/
 * und baut scripts.json mit korrekter Reihenfolge neu auf.
 *
 * Aufruf: php repair-scripts-json.php
 * DANACH: git add + commit + push
 */

$jsDir = __DIR__ . '/public/assets/js';
$outFile = $jsDir . '/scripts.json';

if (!is_dir($jsDir)) {
    die("ERROR: Verzeichnis {$jsDir} nicht gefunden.\n");
}

// Alle .js Dateien sammeln (ohne Unterverzeichnisse, ohne scripts.json selbst)
$allFiles = [];
foreach (scandir($jsDir) as $f) {
    if ($f === '.' || $f === '..' || $f === 'scripts.json') continue;
    if (pathinfo($f, PATHINFO_EXTENSION) !== 'js') continue;
    if (is_dir($jsDir . '/' . $f)) continue;
    $allFiles[] = $f;
}

// Sortierung: app.js zuerst, dann boot-*, dann Alphabetisch
$priority = [];
$rest = [];

// 1. app.js MUSS zuerst
$priority[] = 'app.js';

// 2. boot-* und auth-* Files
$bootFiles = array_filter($allFiles, fn($f) => str_starts_with($f, 'boot-') || str_starts_with($f, 'auth-'));
sort($bootFiles);
$priority = array_merge($priority, $bootFiles);

// 3. Core-Files die frueher geladen werden muessen
$coreFirst = [
    'toast-fix.js',
    'dark-mode-kill.js',
    'timezone-fix.js',
    'api-resilience-patch.js',
    'admin-editors.js',
    'admin-pages.js',
];
foreach ($coreFirst as $cf) {
    if (in_array($cf, $allFiles) && !in_array($cf, $priority)) {
        $priority[] = $cf;
    }
}

// 4. Rest alphabetisch (ohne Duplikate)
$already = array_flip($priority);
foreach ($allFiles as $f) {
    if (!isset($already[$f])) {
        $rest[] = $f;
    }
}
sort($rest);

$scripts = array_merge($priority, $rest);

// Sicherstellen dass ALLE Dateien enthalten sind
$missing = array_diff($allFiles, $scripts);
if (!empty($missing)) {
    $scripts = array_merge($scripts, $missing);
}

// Version: heutiges Datum + v1
$version = date('Ymd') . '-v' . (count($scripts) + 1000);

$data = [
    'version' => $version,
    'scripts' => array_values(array_unique($scripts)),
];

$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
file_put_contents($outFile, $json);

echo "OK: scripts.json repariert!\n";
echo "Version: {$version}\n";
echo "Dateien: " . count($data['scripts']) . "\n";
echo "\nNaechste Schritte:\n";
echo "1. git add public/assets/js/scripts.json\n";
echo "2. git commit -m 'fix: rebuild scripts.json manifest'\n";
echo "3. git push origin main\n";
echo "4. Cloudflare Cache purgen\n";

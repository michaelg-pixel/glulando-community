<?php
/**
 * gl-riddle-check.php — TEMPORAERE Deploy-Diagnose (nach Klaerung LOESCHEN).
 * Aufruf: https://community.glulando.de/gl-riddle-check.php?s=rid2026
 * Zeigt, ob die Raetsel-Dateien tatsaechlich auf dem Server liegen.
 */
if (($_GET['s'] ?? '') !== 'rid2026') { http_response_code(404); exit('not found'); }
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$root = dirname(__DIR__);

function chk(string $path): string {
    if (!is_file($path)) return 'FEHLT';
    return 'OK  ' . filesize($path) . ' Bytes  ' . date('d.m. H:i', (int)filemtime($path));
}

echo "=== GLULANDO RAETSEL DEPLOY-CHECK ===\n\n";

echo "JS Button      : " . chk(__DIR__ . '/assets/js/admin-riddle-post-btn.js') . "\n";
echo "JS Render      : " . chk(__DIR__ . '/assets/js/community-riddle-render.js') . "\n";
echo "Controller     : " . chk($root . '/src/controllers/RiddlePostController.php') . "\n";
echo "Routen-Datei   : " . chk($root . '/src/routes/routes-poll-posts.php') . "\n\n";

$sj = __DIR__ . '/assets/js/scripts.json';
if (is_file($sj)) {
    $j = json_decode((string)file_get_contents($sj), true) ?: [];
    $scripts = $j['scripts'] ?? [];
    echo "scripts.json   : Version " . ($j['version'] ?? '?') . "\n";
    echo "  -> Button    : " . (in_array('admin-riddle-post-btn.js', $scripts, true) ? 'registriert' : 'FEHLT') . "\n";
    echo "  -> Render    : " . (in_array('community-riddle-render.js', $scripts, true) ? 'registriert' : 'FEHLT') . "\n";
} else {
    echo "scripts.json   : FEHLT\n";
}

$rt = $root . '/src/routes/routes-poll-posts.php';
$hasRoutes = is_file($rt) && str_contains((string)file_get_contents($rt), 'riddles');
echo "Riddle-Routen  : " . ($hasRoutes ? 'im Routenfile vorhanden' : 'FEHLEN') . "\n";

$btn = __DIR__ . '/assets/js/admin-riddle-post-btn.js';
if (is_file($btn)) {
    $head = substr((string)file_get_contents($btn), 0, 200);
    preg_match('/v(\d+\.\d+)/', $head, $m);
    echo "Button-Version : " . ($m[1] ?? '?') . " (erwartet: 1.2)\n";
}

echo "\nGit HEAD       : ";
$head = $root . '/.git/HEAD';
echo is_file($head) ? trim((string)file_get_contents($head)) : 'nicht lesbar';
echo "\nPHP            : " . PHP_VERSION . "\n";
echo "Zeit           : " . date('d.m.Y H:i:s') . "\n";

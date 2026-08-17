<?php
/**
 * cli/route-audit.php v1.0 (17.08.2026)
 *
 * Findet tote API-Aufrufe: Endpunkte, die das Frontend ruft, die aber in
 * keiner Routendatei registriert sind.
 *
 * Hintergrund: In diesem Projekt sind mehrfach Controller UND Frontend fertig
 * gebaut worden, waehrend die Zeile in src/routes/api.php fehlte. Das faellt
 * nicht auf, weil API.request() bei 404 still null zurueckgibt — die Karte
 * verschwindet einfach, statt einen Fehler zu zeigen. Betroffen waren u.a.
 * /referral/share-context, /referral/gift-choice und /referral/ds24-info.
 *
 * Nutzung auf dem Server:
 *   cd /home/glulando/htdocs/glulando.de && php cli/route-audit.php
 *
 * Reines Lesewerkzeug — keine DB-Schreibzugriffe, keine Ausgabe ins Web.
 * Exit-Code 1, wenn tote Aufrufe gefunden wurden (fuer spaetere CI-Nutzung).
 */

$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';

if (file_exists($root . '/.env')) {
    foreach (file($root . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}
date_default_timezone_set('Europe/Berlin');

// ── 1. Registrierte Routen einsammeln ─────────────────────────────
$router = new \Glulando\Core\Router();
try {
    $register = require $root . '/src/routes/api.php';
    $register($router);
} catch (\Throwable $e) {
    fwrite(STDERR, "ABBRUCH: Routen liessen sich nicht laden: " . $e->getMessage() . "\n");
    exit(2);
}

$ref  = new ReflectionProperty(\Glulando\Core\Router::class, 'routes');
$ref->setAccessible(true);
$routes = $ref->getValue($router);

$patterns = [];   // [method => [regex, ...]]
foreach ($routes as $r) {
    $rx = preg_replace('/\{([a-zA-Z_]+)\}/', '[^/]+', $r['path']);
    $patterns[$r['method']][] = '#^' . $rx . '$#';
}

// ── 2. Frontend-Aufrufe einsammeln ────────────────────────────────
$jsDir = $root . '/public/assets/js';
$files = glob($jsDir . '/*.js') ?: [];
$sub   = glob($jsDir . '/patches/*.js') ?: [];
$files = array_merge($files, $sub);

$methodMap = ['get' => 'GET', 'post' => 'POST', 'patch' => 'PATCH', 'del' => 'DELETE', 'put' => 'PUT'];

$calls = [];   // ['method','path','file','line','raw']
foreach ($files as $file) {
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if ($lines === false) continue;
    foreach ($lines as $no => $line) {
        if (!preg_match_all('/API\.(get|post|patch|del|put)\(\s*([\'"`])(.*?)\2/', $line, $m, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($m as $hit) {
            $calls[] = [
                'method' => $methodMap[$hit[1]],
                'raw'    => $hit[3],
                'file'   => basename($file),
                'line'   => $no + 1,
            ];
        }
    }
}

// ── 3. Pfade normalisieren ────────────────────────────────────────
/**
 * Macht aus einem JS-Pfad eine pruefbare URI:
 *  - ${...} und :param  -> Platzhalter "1"
 *  - Querystring        -> abgeschnitten
 *  - Basis /api/v1      -> vorangestellt, wenn nicht schon vorhanden
 * Gibt null zurueck, wenn der Pfad dynamisch zusammengesetzt wird
 * (String-Konkatenation) und sich nicht sicher pruefen laesst.
 */
function normalizePath(string $raw): ?string
{
    $p = trim($raw);
    if ($p === '' || $p[0] !== '/') return null;      // relative/dynamische Basis
    $p = preg_replace('/\$\{[^}]*\}/', '1', $p);
    $p = preg_replace('#/:[a-zA-Z_]+#', '/1', $p);
    $q = strpos($p, '?');
    if ($q !== false) $p = substr($p, 0, $q);
    $p = rtrim($p, '/') ?: '/';
    if (str_starts_with($p, '/api/')) return $p;
    return '/api/v1' . $p;
}

$dead = [];
$checked = 0;
$skipped = 0;

foreach ($calls as $c) {
    $uri = normalizePath($c['raw']);
    if ($uri === null) { $skipped++; continue; }
    $checked++;

    $hit = false;
    foreach ($patterns[$c['method']] ?? [] as $rx) {
        if (preg_match($rx, $uri)) { $hit = true; break; }
    }
    if ($hit) continue;

    $key = $c['method'] . ' ' . $uri;
    if (!isset($dead[$key])) $dead[$key] = [];
    $dead[$key][] = $c['file'] . ':' . $c['line'];
}

// ── 4. Bericht ────────────────────────────────────────────────────
$totalRoutes = count($routes);
echo "\n";
echo "glulando Route-Audit\n";
echo str_repeat('=', 62) . "\n";
echo "Registrierte Routen : {$totalRoutes}\n";
echo "JS-Dateien geprueft : " . count($files) . "\n";
echo "API-Aufrufe gefunden: " . count($calls) . " (davon {$checked} pruefbar, {$skipped} dynamisch)\n";
echo str_repeat('=', 62) . "\n\n";

if (empty($dead)) {
    echo "Keine toten Endpunkte gefunden.\n\n";
    exit(0);
}

ksort($dead);
echo "TOTE ENDPUNKTE (" . count($dead) . ") — Frontend ruft, Router kennt nicht:\n\n";
foreach ($dead as $key => $where) {
    echo "  {$key}\n";
    foreach (array_unique($where) as $w) {
        echo "      <- {$w}\n";
    }
    echo "\n";
}

echo str_repeat('-', 62) . "\n";
echo "Hinweis: Ein Treffer bedeutet nicht zwingend einen Fehler. Pfade, die\n";
echo "erst zur Laufzeit zusammengesetzt werden, koennen falsch normalisiert\n";
echo "sein. Jeden Eintrag gegen die Routendateien pruefen, bevor etwas\n";
echo "geaendert wird.\n\n";

exit(1);

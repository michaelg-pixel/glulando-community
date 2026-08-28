<?php
/**
 * Scripts.json Patcher — Schriftart-Auswahl Mail-Editor (28.08.2026)
 * NACH GEBRAUCH LOESCHEN!
 *
 * - Traegt member-ar-rte-font-patch.js ein, direkt NACH member-ar-rte.js,
 *   damit der Editor beim Anhaengen der Auswahlliste bereits steht.
 * - Bumpt IMMER die Version (Cache-Busting fuer ?v=)
 *
 * Aufruf: /patch-scripts-arfont.php?secret=arfont2026
 *
 * Read-Modify-Write in einem Rutsch -> keine Race-Condition.
 */
if (($_GET['secret'] ?? '') !== 'arfont2026') { http_response_code(403); die('Forbidden'); }

header('Content-Type: text/plain; charset=utf-8');

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$fh = fopen($file, 'r+');
if (!$fh) { die('Datei nicht schreibbar'); }
if (!flock($fh, LOCK_EX)) { fclose($fh); die('Lock fehlgeschlagen'); }

$json = stream_get_contents($fh);
$data = json_decode($json, true);
if (!is_array($data)) {
    flock($fh, LOCK_UN); fclose($fh);
    die('JSON parse error: ' . json_last_error_msg() . ' - Datei NICHT veraendert');
}

$key = isset($data['scripts']) && is_array($data['scripts']) ? 'scripts'
     : (isset($data['files']) && is_array($data['files']) ? 'files' : null);
if ($key === null) {
    flock($fh, LOCK_UN); fclose($fh);
    die('Kein scripts/files-Array in scripts.json');
}

$newFile   = 'member-ar-rte-font-patch.js';
$afterFile = 'member-ar-rte.js';

if (in_array($newFile, $data[$key], true)) {
    $msg = 'Hinweis: ' . $newFile . ' war bereits eingetragen.';
} else {
    $idx = array_search($afterFile, $data[$key], true);
    if ($idx !== false) { array_splice($data[$key], $idx + 1, 0, [$newFile]); $msg = 'OK: eingefuegt nach ' . $afterFile; }
    else { $data[$key][] = $newFile; $msg = 'OK: ans Ende angehaengt (' . $afterFile . ' nicht gefunden)'; }
}

$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', (string)($data['version'] ?? ''), $m)) {
    $data['version'] = $today . '-v' . ((int)$m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($out === false || strlen($out) < 100) {
    flock($fh, LOCK_UN); fclose($fh);
    die('JSON encode fehlgeschlagen - Datei NICHT veraendert');
}

ftruncate($fh, 0);
rewind($fh);
fwrite($fh, $out);
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);

echo $msg . "\n";
echo "Neue Version: " . $data['version'] . "\n";
echo "Eintraege gesamt: " . count($data[$key]) . "\n";
echo "Danach loeschen: public/patch-scripts-arfont.php\n";

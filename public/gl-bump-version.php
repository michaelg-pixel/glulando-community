<?php
/**
 * gl-bump-version.php — generischer Cache-Buster fuer scripts.json
 *
 * Bumpt NUR das Feld "version" (Format YYYYMMDD-vNNNN). Die Script-Liste wird
 * nicht angefasst. Read-Modify-Write in einem Rutsch -> keine Race-Condition.
 *
 * Aufruf: https://glulando.de/gl-bump-version.php?secret=glbump2026
 */
if (($_GET['secret'] ?? '') !== 'glbump2026') { http_response_code(403); die('Forbidden'); }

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

$old = (string)($data['version'] ?? '');
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', $old, $m)) {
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

$key = isset($data['scripts']) ? 'scripts' : (isset($data['files']) ? 'files' : null);
echo "OK\n";
echo "Alt: " . ($old !== '' ? $old : '(leer)') . "\n";
echo "Neu: " . $data['version'] . "\n";
echo "Eintraege: " . ($key ? count($data[$key]) : '?') . "\n";

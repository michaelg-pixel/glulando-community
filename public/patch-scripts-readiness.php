<?php
/**
 * Scripts.json Patcher — WP-Plugin Readiness (06.08.2026)
 * NACH GEBRAUCH LOESCHEN!
 *
 * - Traegt superadmin-wp-plugins-readiness-patch.js ein (falls noch nicht da),
 *   direkt NACH superadmin-wp-plugins-zip-patch.js, damit #wpp-list und die
 *   Karten-Buttons bereits existieren.
 * - Bumpt IMMER die Version (Cache-Busting fuer ?v=)
 *
 * Aufruf: /patch-scripts-readiness.php?secret=rd2026inject
 *
 * Read-Modify-Write in einem Rutsch -> keine Race-Condition.
 */
if (($_GET['secret'] ?? '') !== 'rd2026inject') { http_response_code(403); die('Forbidden'); }

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$json = file_get_contents($file);
$data = json_decode($json, true);
if (!is_array($data)) { die('JSON parse error: ' . json_last_error_msg()); }

$key = isset($data['scripts']) && is_array($data['scripts']) ? 'scripts'
     : (isset($data['files']) && is_array($data['files']) ? 'files' : null);
if ($key === null) { die('Kein scripts/files-Array in scripts.json'); }

$newFile   = 'superadmin-wp-plugins-readiness-patch.js';
$afterFile = 'superadmin-wp-plugins-zip-patch.js';

if (in_array($newFile, $data[$key], true)) {
    $msg = 'Hinweis: ' . $newFile . ' war bereits eingetragen.';
} else {
    $idx = array_search($afterFile, $data[$key], true);
    if ($idx !== false) { array_splice($data[$key], $idx + 1, 0, [$newFile]); }
    else { $data[$key][] = $newFile; }
    $msg = 'OK: ' . $newFile . ' eingefuegt nach ' . $afterFile . '.';
}

// Version IMMER bumpen -> erzwingt frisches ?v= fuer alle Scripts
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', (string)($data['version'] ?? ''), $m)) {
    $data['version'] = $today . '-v' . ((int)$m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($out === false) { die('JSON encode fehlgeschlagen - Datei NICHT veraendert'); }
file_put_contents($file, $out);

echo $msg;
echo '<br>Neue Version: ' . $data['version'];
echo '<br>Eintraege gesamt: ' . count($data[$key]);
echo '<br><strong>Danach loeschen: public/patch-scripts-readiness.php</strong>';

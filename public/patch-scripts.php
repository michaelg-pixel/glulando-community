<?php
/**
 * Scripts.json Patcher / Version-Bumper — nach Gebrauch löschen!
 * - Trägt member-wa-group-composer-extras.js ein (falls noch nicht vorhanden)
 * - Bumpt IMMER die Version (Cache-Busting für ?v=)
 * Aufruf: /patch-scripts.php?secret=gce2026inject
 *
 * WICHTIG: Der Key in scripts.json heisst "scripts" (nicht "files").
 */
if (($_GET['secret'] ?? '') !== 'gce2026inject') { http_response_code(403); die('Forbidden'); }

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$json = file_get_contents($file);
$data = json_decode($json, true);
if (!is_array($data)) { die('JSON parse error: ' . json_last_error_msg()); }

$key = isset($data['scripts']) && is_array($data['scripts']) ? 'scripts'
     : (isset($data['files']) && is_array($data['files']) ? 'files' : null);
if ($key === null) { die('❌ Kein scripts/files-Array in scripts.json'); }

$newFile   = 'member-wa-group-composer-extras.js';
$afterFile = 'member-emoji-picker-v2.js';

if (in_array($newFile, $data[$key], true)) {
    $msg = 'ℹ️ ' . $newFile . ' war bereits eingetragen.';
} else {
    $idx = array_search($afterFile, $data[$key], true);
    if ($idx !== false) { array_splice($data[$key], $idx + 1, 0, [$newFile]); }
    else { $data[$key][] = $newFile; }
    $msg = '✅ ' . $newFile . ' eingefügt nach ' . $afterFile . '.';
}

// Version IMMER bumpen -> erzwingt frisches ?v= für alle Scripts
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', (string)($data['version'] ?? ''), $m)) {
    $data['version'] = $today . '-v' . ((int)$m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($out === false) { die('❌ JSON encode fehlgeschlagen — Datei NICHT verändert'); }
file_put_contents($file, $out);

echo $msg;
echo '<br>✅ Neue Version: ' . $data['version'];
echo '<br>Eintraege gesamt: ' . count($data[$key]);
echo '<br><strong>Danach löschen: public/patch-scripts.php</strong>';

<?php
/**
 * One-Time Scripts.json Patcher — nach Ausführung löschen!
 * Fügt member-wa-group-composer-extras.js nach member-emoji-picker-v2.js ein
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

// Key-Erkennung: "scripts" (aktuell) mit Fallback auf "files"
$key = isset($data['scripts']) && is_array($data['scripts']) ? 'scripts'
     : (isset($data['files']) && is_array($data['files']) ? 'files' : null);
if ($key === null) { die('❌ Kein scripts/files-Array in scripts.json'); }

$newFile   = 'member-wa-group-composer-extras.js';
$afterFile = 'member-emoji-picker-v2.js';

// Schon drin?
if (in_array($newFile, $data[$key], true)) {
    die('✅ ' . $newFile . ' ist bereits eingetragen. Kein Update nötig.');
}

$idx = array_search($afterFile, $data[$key], true);
if ($idx !== false) {
    array_splice($data[$key], $idx + 1, 0, [$newFile]);
} else {
    $data[$key][] = $newFile; // Fallback: ans Ende
}

// Version bumpen: YYYYMMDD-vNNNN → +1
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', (string)($data['version'] ?? ''), $m)) {
    $data['version'] = $today . '-v' . ((int)$m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($out === false) { die('❌ JSON encode fehlgeschlagen — Datei NICHT verändert'); }
file_put_contents($file, $out);

echo '✅ Fertig! Version: ' . $data['version'];
echo '<br>Datei ' . $newFile . ' eingefügt nach ' . $afterFile;
echo '<br><strong>Bitte diese Datei jetzt löschen: public/patch-scripts.php</strong>';

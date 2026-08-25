<?php
/**
 * Scripts.json Patcher fuer die Kampagnen-Buehne — NACH GEBRAUCH LOESCHEN!
 *
 * Traegt member-ar-flows.js, member-ar-stage.js, member-ar-canvas.js und
 * member-ar-node-editor.js nach member-autoresponder-nav.js ein und bumpt
 * die Version (Cache-Busting fuer ?v=).
 *
 * Aufruf: /patch-ar-flows.php?secret=arflow2026
 *
 * WARUM EIN SKRIPT STATT HANDARBEIT: scripts.json hat ueber 700 Eintraege.
 * Read-Modify-Write in einem Rutsch schliesst aus, dass beim Neuschreiben
 * ein Eintrag verlorengeht oder zwei Aenderungen sich ueberholen.
 * Mehrfaches Aufrufen ist unschaedlich — vorhandene Eintraege werden
 * uebersprungen, nur die Version steigt.
 */
if (($_GET['secret'] ?? '') !== 'arflow2026') { http_response_code(403); die('Forbidden'); }

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$data = json_decode(file_get_contents($file), true);
if (!is_array($data)) { die('JSON parse error: ' . json_last_error_msg()); }

$key = isset($data['scripts']) && is_array($data['scripts']) ? 'scripts'
     : (isset($data['files']) && is_array($data['files']) ? 'files' : null);
if ($key === null) { die('Kein scripts/files-Array in scripts.json'); }

// Reihenfolge: Liste zuerst, dann Buehne, Zeichnen, Editor. Untereinander
// egal (alle registrieren nur window-Objekte), aber so bleibt es lesbar.
$add = [
    'member-ar-flows.js',
    'member-ar-stage.js',
    'member-ar-canvas.js',
    'member-ar-node-editor.js',
];
$after = 'member-autoresponder-nav.js';
$done  = [];

foreach ($add as $newFile) {
    if (in_array($newFile, $data[$key], true)) { continue; }
    $idx = array_search($after, $data[$key], true);
    if ($idx !== false) { array_splice($data[$key], $idx + 1, 0, [$newFile]); }
    else { $data[$key][] = $newFile; }
    $after  = $newFile;   // naechste Datei dahinter einreihen
    $done[] = $newFile;
}

$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', (string)($data['version'] ?? ''), $m)) {
    $data['version'] = $today . '-v' . ((int)$m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($out === false) { die('JSON encode fehlgeschlagen - Datei NICHT veraendert'); }
file_put_contents($file, $out);

echo $done ? ('OK: ' . implode(', ', $done)) : 'Hinweis: alle Eintraege waren bereits vorhanden.';
echo '<br>Neue Version: ' . $data['version'];
echo '<br>Eintraege gesamt: ' . count($data[$key]);
echo '<br><strong>Danach loeschen: public/patch-ar-flows.php</strong>';

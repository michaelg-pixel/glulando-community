<?php
/**
 * One-Time Scripts.json Patcher — nach Ausführung löschen!
 * Fügt member-wa-group-composer-extras.js nach member-wa-group-feed-patch.js ein
 * Aufruf: /patch-scripts.php?secret=gce2026inject
 */
if (($_GET['secret'] ?? '') !== 'gce2026inject') { http_response_code(403); die('Forbidden'); }

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$json = file_get_contents($file);
$data = json_decode($json, true);
if (!$data) { die('JSON parse error: ' . json_last_error_msg()); }

$newFile   = 'member-wa-group-composer-extras.js';
$afterFile = 'member-wa-group-feed-patch.js';

// Schon drin?
if (isset($data['files']) && in_array($newFile, $data['files'], true)) {
    die('✅ ' . $newFile . ' ist bereits eingetragen. Kein Update nötig.');
}

// Einfügen nach dem Gruppen-Feed-Patch
if (isset($data['files'])) {
    $idx = array_search($afterFile, $data['files'], true);
    if ($idx !== false) {
        array_splice($data['files'], $idx + 1, 0, [$newFile]);
    } else {
        // Fallback: ans Ende
        $data['files'][] = $newFile;
    }
} else {
    die('❌ Kein files-Array in scripts.json');
}

// Version bumpen: YYYYMMDD-vNNNN → +1
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', $data['version'] ?? '', $m)) {
    $data['version'] = $today . '-v' . ($m[2] + 1);
} else {
    $data['version'] = $today . '-v1';
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
file_put_contents($file, $out);

echo '✅ Fertig! Version: ' . $data['version'];
echo '<br>Datei ' . $newFile . ' eingefügt nach ' . $afterFile;
echo '<br><strong>Bitte diese Datei jetzt löschen: public/patch-scripts.php</strong>';

<?php
/**
 * One-Time Scripts.json Patcher — nach Ausführung löschen!
 * Fügt admin-launch-push-funnels.js nach admin-launch-nav.js ein
 * Aufruf: /patch-scripts.php?secret=pf2026inject
 */
if (($_GET['secret'] ?? '') !== 'pf2026inject') { http_response_code(403); die('Forbidden'); }

$file = __DIR__ . '/assets/js/scripts.json';
if (!file_exists($file)) { die('scripts.json nicht gefunden'); }

$json = file_get_contents($file);
$data = json_decode($json, true);
if (!$data) { die('JSON parse error: ' . json_last_error_msg()); }

$newFile = 'admin-launch-push-funnels.js';
$afterFile = 'admin-launch-nav.js';

// Schon drin?
if (isset($data['files']) && in_array($newFile, $data['files'])) {
    die('✅ ' . $newFile . ' ist bereits eingetragen. Kein Update nötig.');
}

// Einfügen nach admin-launch-nav.js
if (isset($data['files'])) {
    $idx = array_search($afterFile, $data['files']);
    if ($idx !== false) {
        array_splice($data['files'], $idx + 1, 0, [$newFile]);
    } else {
        // Fallback: ans Ende
        $data['files'][] = $newFile;
    }
}

// Version bumpen: 20260412-v1160 → 20260412-v1161
$today = date('Ymd');
if (preg_match('/^(\d{8})-v(\d+)$/', $data['version'] ?? '', $m)) {
    $data['version'] = $today . '-v' . ($m[2] + 1);
}

$out = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
file_put_contents($file, $out);

echo '✅ Fertig! Version: ' . $data['version'];
echo '<br>Datei ' . $newFile . ' eingefügt nach ' . $afterFile;
echo '<br><strong>Bitte diese Datei jetzt löschen: public/patch-scripts.php</strong>';

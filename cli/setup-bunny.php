<?php
/**
 * glulando.de — Setup Bunny.net Integration
 *
 * Trägt Bunny Stream API-Key verschlüsselt in webapp_api_integrations ein
 * und testet die Verbindung sofort.
 *
 * Aufruf:
 *   php8.5 cli/setup-bunny.php \
 *     --key=DEIN_STREAM_API_KEY \
 *     --library=646432 \
 *     --cdn=vz-12ee25cf-979.b-cdn.net \
 *     [--webapp=1] [--share=1] [--force]
 *
 * Optional:
 *   --webapp=ID    Ziel-Webapp (default: 1)
 *   --share=0|1    share_with_tenant (default: 1) — 1 = alle Tenant-Admins
 *                  duerfen ueber diesen Bunny hochladen (Plattform-Default)
 *   --force        überschreibt bestehenden Eintrag
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

// Argumente parsen
$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--')) {
        $a = substr($a, 2);
        if (str_contains($a, '=')) { [$k, $v] = explode('=', $a, 2); $args[$k] = $v; }
        else { $args[$a] = true; }
    }
}

$apiKey   = trim($args['key']     ?? '');
$libId    = trim($args['library'] ?? '');
$cdnHost  = trim($args['cdn']     ?? '');
$webappId = (int)($args['webapp'] ?? 1);
$share    = (int)($args['share']  ?? 1);
$force    = !empty($args['force']);

if (!$apiKey || !$libId) {
    echo "FEHLER: --key und --library sind erforderlich.\n";
    echo "Beispiel: php8.5 cli/setup-bunny.php --key=XXX --library=646432 --cdn=vz-XXX.b-cdn.net\n";
    exit(1);
}

echo "=== BUNNY.NET SETUP ===\n";
echo "WebApp:  {$webappId}\n";
echo "Library: {$libId}\n";
echo "CDN:     " . ($cdnHost ?: '(default)') . "\n";
echo "Key:     " . substr($apiKey, 0, 8) . "...\n";
echo "Share:   " . ($share ? 'ja' : 'nein') . "\n\n";

try {
    $db  = \Glulando\Core\Database::getInstance();
    $enc = \Glulando\Services\EncryptionService::getInstance();
} catch (\Throwable $e) {
    die("[FEHLER] Init: " . $e->getMessage() . "\n");
}

// Provider-ID für 'bunny' holen
$prov = $db->queryOne("SELECT id, auth_type, auth_header, auth_prefix FROM api_providers WHERE slug = 'bunny' LIMIT 1");
if (!$prov) die("[FEHLER] Provider 'bunny' nicht in api_providers gefunden.\n");
$providerId = (int)$prov->id;

// Existiert bereits?
$existing = $db->queryOne(
    "SELECT id, auto_provisioned FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ? LIMIT 1",
    [$webappId, $providerId]
);
if ($existing) {
    if (!empty($existing->auto_provisioned)) {
        die("[FEHLER] Auto-provisionierter Eintrag existiert (ID {$existing->id}). Abbruch.\n");
    }
    if (!$force) {
        die("[FEHLER] Eintrag existiert bereits (ID {$existing->id}). Mit --force überschreiben.\n");
    }
    $db->execute("DELETE FROM webapp_api_integrations WHERE id = ?", [(int)$existing->id]);
    echo "[OK] Alter Eintrag (ID {$existing->id}) gelöscht.\n";
}

// Verschlüsseln
$encKey = $enc->encrypt($apiKey);
echo "[OK] Key verschlüsselt (" . strlen($encKey) . " Zeichen Base64).\n";

// config_json zusammenbauen
$config = ['library_id' => $libId];
if ($cdnHost) $config['cdn_hostname'] = $cdnHost;

// Insert
$id = $db->insert(
    "INSERT INTO webapp_api_integrations
       (webapp_id, provider_id, api_key_enc, api_endpoint, auth_type, auth_header, auth_prefix, config_json, active, share_with_tenant, test_status)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 'untested')",
    [
        $webappId, $providerId, $encKey, $libId,
        $prov->auth_type ?: 'api_key',
        $prov->auth_header ?: 'AccessKey',
        $prov->auth_prefix ?: '',
        json_encode($config), $share
    ]
);
echo "[OK] Integration eingefügt (ID {$id}).\n\n";

// Sofort-Test gegen Bunny Stream API
echo "--- TEST: Bunny Stream API ---\n";
$ch = curl_init("https://video.bunnycdn.com/library/{$libId}/videos?page=1&itemsPerPage=1");
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ["AccessKey: {$apiKey}", 'Accept: application/json'],
]);
$resp = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code === 200) {
    $data = json_decode($resp, true);
    $count = $data['totalItems'] ?? 0;
    echo "[OK] Bunny verbunden. Library {$libId} hat {$count} Video(s).\n";
    $db->execute("UPDATE webapp_api_integrations SET test_status='success', tested_at=NOW() WHERE id=?", [$id]);
} else {
    echo "[FEHLER] HTTP {$code}\n";
    echo "Response: " . substr($resp, 0, 300) . "\n";
    $db->execute("UPDATE webapp_api_integrations SET test_status='failed', tested_at=NOW() WHERE id=?", [$id]);
    exit(2);
}

// Verifizieren, dass IntegrationKeyHelper den Key wieder herausgibt.
echo "\n--- TEST: IntegrationKeyHelper ---\n";
\Glulando\Services\IntegrationKeyHelper::clearCache();
$check = \Glulando\Services\IntegrationKeyHelper::getKeySafe('bunny', $webappId);
$cfg   = \Glulando\Services\IntegrationKeyHelper::getConfig('bunny', $webappId);
if ($check !== '' && !empty($cfg['library_id'])) {
    echo "[OK] Key + library_id ({$cfg['library_id']}) erfolgreich aus DB ladbar.\n";
} else {
    echo "[WARN] IntegrationKeyHelper liefert keinen Key/Library. Cache-Problem?\n";
}

echo "\n=== SETUP FERTIG ===\n";
echo "Bunny.net ist jetzt für WebApp {$webappId} aktiv.\n";
echo "Admins koennen Kurs-Videos jetzt direkt im Lektion-Editor hochladen.\n";

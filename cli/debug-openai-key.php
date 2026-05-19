<?php
/**
 * glulando.de — CLI Debug: OpenAI Key Resolve
 *
 * Zeigt was der Resolver fuer Webapp X tatsaechlich an OpenAI sendet.
 * Nur die letzten 4 Zeichen des Keys werden geloggt (Security).
 *
 * Aufruf: php cli/debug-openai-key.php --webapp=80
 */

require_once __DIR__ . '/../vendor/autoload.php';

$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

$webappId = 1;
foreach ($argv as $a) if (preg_match('/^--webapp=(\d+)$/', $a, $m)) $webappId = (int)$m[1];

echo "==== OpenAI Key Debug fuer Webapp #{$webappId} ====\n\n";

$db = \Glulando\Core\Database::getInstance();
echo "ENCRYPTION_KEY in .env: " . (isset($_ENV['ENCRYPTION_KEY']) ? 'gesetzt (' . strlen($_ENV['ENCRYPTION_KEY']) . 'z, endet auf "' . substr($_ENV['ENCRYPTION_KEY'], -4) . '")' : 'FEHLT!') . "\n";
echo "PHP SAPI: " . php_sapi_name() . "\n";
echo "PHP Version: " . PHP_VERSION . "\n\n";

// 1) Direkt aus DB lesen
$row = $db->queryOne(
    "SELECT i.id, i.webapp_id, i.api_key_enc, p.name AS provider
     FROM webapp_api_integrations i
     JOIN api_providers p ON p.id = i.provider_id
     WHERE i.webapp_id = ? AND p.name = 'OpenAI' AND i.active = 1
     LIMIT 1",
    [$webappId]
);
if (!$row) {
    echo "Kein OpenAI-Key in Webapp #{$webappId}. Versuche Plattform-Fallback (wid=1)...\n";
    $row = $db->queryOne(
        "SELECT i.id, i.webapp_id, i.api_key_enc, p.name AS provider
         FROM webapp_api_integrations i
         JOIN api_providers p ON p.id = i.provider_id
         WHERE i.webapp_id = 1 AND p.name = 'OpenAI' AND i.active = 1
         LIMIT 1"
    );
    if (!$row) { echo "Auch kein Plattform-Key. Abbruch.\n"; exit(1); }
}

echo "DB-Zeile gefunden: id={$row->id}, webapp_id={$row->webapp_id}, provider={$row->provider}\n";
echo "api_key_enc Laenge: " . strlen((string)$row->api_key_enc) . "\n";
echo "api_key_enc start: " . substr((string)$row->api_key_enc, 0, 20) . "...\n";
echo "api_key_enc end: ..." . substr((string)$row->api_key_enc, -16) . "\n";
echo "MD5: " . md5((string)$row->api_key_enc) . "\n\n";

// 2) Direkter EncryptionService Decrypt
echo "---- EncryptionService Decrypt ----\n";
try {
    $enc = \Glulando\Services\EncryptionService::getInstance();
    $decrypted = $enc->decryptSafe((string)$row->api_key_enc);
    if ($decrypted) {
        $len = strlen($decrypted);
        $prefix = substr($decrypted, 0, 10);
        $suffix = substr($decrypted, -8);
        echo "Decrypt OK. Laenge={$len}, Prefix='{$prefix}', Suffix='...{$suffix}'\n";
        echo "Format-Check: " . (str_starts_with($decrypted, 'sk-proj-') ? 'OK (sk-proj-)' : 'WARN (kein sk-proj- Prefix)') . "\n";
    } else {
        echo "Decrypt FEHLGESCHLAGEN! decryptSafe lieferte leer/null.\n";
    }
} catch (\Throwable $e) {
    echo "Decrypt EXCEPTION: " . $e->getMessage() . "\n";
}
echo "\n";

// 3) Direkter OpenAI-Test
echo "---- Direkter OpenAI Curl-Test ----\n";
if (!empty($decrypted)) {
    $ch = curl_init('https://api.openai.com/v1/models');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $decrypted, 'Accept: application/json'],
        CURLOPT_TIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    echo "HTTP {$code}\n";
    if ($code !== 200) {
        $err = json_decode($resp, true);
        $msg = $err['error']['message'] ?? substr((string)$resp, 0, 300);
        echo "Fehler: {$msg}\n";
    } else {
        $data = json_decode($resp, true);
        echo "Erfolg. " . count($data['data'] ?? []) . " Modelle verfuegbar.\n";
    }
}

echo "\nFertig.\n";

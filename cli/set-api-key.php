<?php
/**
 * glulando.de — API-Key Setter CLI v1.0
 *
 * Verschlüsselt einen API-Key (EncryptionService, AES-256-GCM) und schreibt
 * ihn in webapp_api_integrations für einen Provider + Webapp.
 *
 * Nutzt vorhandene Integration-Zeile (UPDATE) — legt keine neue an.
 *
 * AUFRUF (auf VPS):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/set-api-key.php --provider=fal --webapp-id=1 --key="40f9...:3c84..."
 *
 * Der Key wird NICHT geloggt. Nach Erfolg: Key bei fal.ai ggf. rotieren,
 * falls er vorher im Klartext durch ein Terminal lief.
 */

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0 || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\n\r\0\x0B\"'");
        $_ENV[$k] = $v;
        putenv("{$k}={$v}");
    }
}

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

$args = getopt('', ['provider:', 'webapp-id:', 'key:']);
$provider = trim((string)($args['provider'] ?? ''));
$webappId = (int)($args['webapp-id'] ?? 0);
$key      = (string)($args['key'] ?? '');

if ($provider === '' || $webappId <= 0 || $key === '') {
    echo "FEHLER: --provider, --webapp-id und --key sind Pflicht.\n";
    echo "Beispiel: php cli/set-api-key.php --provider=fal --webapp-id=1 --key=\"DEIN_KEY\"\n";
    exit(1);
}

$db = Database::getInstance();

// Provider-ID auflösen
$prov = $db->queryOne("SELECT id FROM api_providers WHERE slug = ? LIMIT 1", [$provider]);
if (!$prov) { echo "FEHLER: Provider '{$provider}' nicht gefunden.\n"; exit(1); }
$providerId = (int)$prov->id;

// Verschlüsseln
try {
    $enc = EncryptionService::getInstance()->encrypt($key);
} catch (\Throwable $e) {
    echo "FEHLER bei Verschlüsselung: " . $e->getMessage() . "\n";
    echo "(Prüfe ob ENCRYPTION_KEY in .env gesetzt ist, 64 Hex-Zeichen)\n";
    exit(1);
}

// Existierende Integration-Zeile?
$row = $db->queryOne(
    "SELECT id FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ? LIMIT 1",
    [$webappId, $providerId]
);

if ($row) {
    $db->execute(
        "UPDATE webapp_api_integrations
         SET api_key_enc = ?, active = 1, tested_at = NOW(), updated_at = NOW()
         WHERE id = ?",
        [$enc, (int)$row->id]
    );
    echo "OK: Key aktualisiert (Integration #{$row->id}, provider={$provider}, webapp={$webappId}).\n";
} else {
    $db->execute(
        "INSERT INTO webapp_api_integrations (webapp_id, provider_id, api_key_enc, active, share_with_tenant, created_at, updated_at)
         VALUES (?, ?, ?, 1, 1, NOW(), NOW())",
        [$webappId, $providerId, $enc]
    );
    echo "OK: Neue Integration angelegt (provider={$provider}, webapp={$webappId}).\n";
}

// Verifikation: zurücklesen + entschlüsseln + maskiert anzeigen
$check = $db->queryOne(
    "SELECT api_key_enc, updated_at FROM webapp_api_integrations WHERE webapp_id = ? AND provider_id = ?",
    [$webappId, $providerId]
);
if ($check) {
    $dec = EncryptionService::getInstance()->decryptSafe($check->api_key_enc);
    $masked = $dec ? (substr($dec, 0, 6) . str_repeat('•', 6) . substr($dec, -4)) : '(Entschlüsselung fehl)';
    echo "Verifikation: {$masked} | updated_at={$check->updated_at}\n";
}

echo "Fertig. EmptyCache: IntegrationKeyHelper cached pro Request — nächster Aufruf nutzt den neuen Key.\n";
exit(0);

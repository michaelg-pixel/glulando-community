<?php
/**
 * Einmalig ausfuehren: php scripts/generate-vapid-keys.php
 * Generiert VAPID Key-Pair und speichert in platform_settings.
 */

require_once __DIR__ . '/../src/core/Database.php';

use Glulando\Core\Database;

// VAPID Keys generieren (ECDSA P-256)
$keyResource = openssl_pkey_new([
    'curve_name'       => 'prime256v1',
    'private_key_type' => OPENSSL_KEYTYPE_EC,
]);

if (!$keyResource) {
    die("Fehler: OpenSSL ECDSA nicht verfuegbar.\n");
}

openssl_pkey_export($keyResource, $privatePem);
$details = openssl_pkey_get_details($keyResource);

// Raw keys Base64-URL-encoded (fuer Web Push Standard)
$publicRaw  = $details['ec']['x'] . $details['ec']['y'];
$privateRaw = $details['ec']['d'];

$publicB64  = rtrim(strtr(base64_encode($publicRaw), '+/', '-_'), '=');
$privateB64 = rtrim(strtr(base64_encode($privateRaw), '+/', '-_'), '=');

$db = Database::getInstance();

// Speichern
$db->query(
    "INSERT INTO platform_settings (`key`, `value`) VALUES ('vapid_public_key', ?)
     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
    [$publicB64]
);
$db->query(
    "INSERT INTO platform_settings (`key`, `value`) VALUES ('vapid_private_key', ?)
     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
    [$privateB64]
);
$db->query(
    "INSERT INTO platform_settings (`key`, `value`) VALUES ('vapid_subject', ?)
     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
    ['mailto:info@glulando.de']
);

echo "VAPID Keys generiert und gespeichert!\n";
echo "Public Key:  {$publicB64}\n";
echo "Private Key: [gespeichert in DB]\n";
echo "\nJetzt composer require minishlink/web-push ausfuehren.\n";

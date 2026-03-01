<?php
/**
 * glulando.de — Migration: API-Keys verschlüsseln
 *
 * Dieses Script verschlüsselt alle bestehenden Klartext-API-Keys
 * in webapp_api_configs mit AES-256-GCM.
 *
 * VORAUSSETZUNG:
 *   ENCRYPTION_KEY muss in .env gesetzt sein!
 *   Generieren: php -r "echo bin2hex(random_bytes(32));"
 *
 * USAGE:
 *   php scripts/migrate-encrypt-keys.php
 *   php scripts/migrate-encrypt-keys.php --dry-run    (nur anzeigen)
 *   php scripts/migrate-encrypt-keys.php --verify     (verschlüsselte Keys prüfen)
 *
 * SICHERHEIT:
 *   - Erstellt Backup der Tabelle als JSON vor Migration
 *   - Klartext-Fallback: bereits verschlüsselte Keys werden übersprungen
 *   - Idempotent: kann gefahrlos mehrfach ausgeführt werden
 */

require_once __DIR__ . '/../vendor/autoload.php';

// .env laden
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            putenv(trim($key) . '=' . trim($value));
        }
    }
}

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

echo "╔═══════════════════════════════════════════════════╗\n";
echo "║  glulando.de — API-Key Verschlüsselungs-Migration  ║\n";
echo "╚═══════════════════════════════════════════════════╝\n\n";

$dryRun = in_array('--dry-run', $argv);
$verify = in_array('--verify', $argv);

if ($dryRun) echo "🔍 DRY-RUN Modus — keine Änderungen werden geschrieben.\n\n";
if ($verify) echo "✅ VERIFY Modus — verschlüsselte Keys werden geprüft.\n\n";

// Verschlüsselungsservice initialisieren
try {
    $enc = EncryptionService::getInstance();
    echo "✅ EncryptionService initialisiert (ENCRYPTION_KEY gefunden)\n";
} catch (\RuntimeException $e) {
    echo "❌ FEHLER: {$e->getMessage()}\n";
    echo "\n   Lösung: ENCRYPTION_KEY in .env eintragen:\n";
    echo "   php -r \"echo bin2hex(random_bytes(32));\"\n\n";
    exit(1);
}

// DB-Verbindung
$db = Database::getInstance();
echo "✅ Datenbankverbindung hergestellt\n\n";

// Felder die verschlüsselt werden müssen
$encryptedFields = [
    'gemini_api_key', 'claude_api_key', 'openai_api_key', 'mistral_api_key',
    'groq_api_key', 'fal_api_key', 'stability_api_key', 'ideogram_api_key',
    'elevenlabs_api_key', 'azure_speech_key',
    'bunny_api_key',
    'digistore_api_key', 'digistore_ipn_password',
    'email_api_key', 'mailjet_api_key', 'mailjet_api_secret',
    'google_tts_key',
    'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
    'google_slides_credentials', 'youtube_api_key',
];

// Alle Config-Zeilen laden
$configs = $db->query("SELECT * FROM webapp_api_configs");
echo "📋 " . count($configs) . " WebApp-Konfiguration(en) gefunden\n\n";

if (empty($configs)) {
    echo "ℹ️  Keine Konfigurationen vorhanden — nichts zu tun.\n";
    exit(0);
}

// Backup erstellen
if (!$dryRun && !$verify) {
    $backupFile = __DIR__ . '/../storage/backup-api-configs-' . date('Y-m-d-His') . '.json';
    $backupDir = dirname($backupFile);
    if (!is_dir($backupDir)) mkdir($backupDir, 0755, true);

    $backupData = array_map(fn($c) => (array)$c, $configs);
    file_put_contents($backupFile, json_encode($backupData, JSON_PRETTY_PRINT));
    echo "💾 Backup erstellt: {$backupFile}\n\n";
}

$totalEncrypted = 0;
$totalSkipped = 0;
$totalEmpty = 0;
$errors = [];

foreach ($configs as $config) {
    $webappId = $config->webapp_id;
    echo "── WebApp #{$webappId} ──────────────────────────\n";

    foreach ($encryptedFields as $field) {
        $value = $config->$field ?? null;

        if (empty($value)) {
            $totalEmpty++;
            continue;
        }

        // Verify-Modus: Prüfen ob Wert entschlüsselbar ist
        if ($verify) {
            $decrypted = $enc->decryptSafe($value);
            $isEnc = $enc->isEncrypted($value);
            $status = $isEnc ? '🔒 verschlüsselt' : '⚠️  KLARTEXT';
            $preview = $decrypted ? substr($decrypted, 0, 6) . '...' : '(leer)';
            echo "   {$field}: {$status} → {$preview}\n";
            continue;
        }

        // Prüfen ob bereits verschlüsselt
        if ($enc->isEncrypted($value)) {
            $totalSkipped++;
            echo "   ✔ {$field}: bereits verschlüsselt\n";
            continue;
        }

        // Klartext → verschlüsseln
        $encrypted = $enc->encrypt($value);
        $preview = substr($value, 0, 6) . '...';

        if ($dryRun) {
            echo "   🔄 {$field}: würde verschlüsseln ({$preview})\n";
            $totalEncrypted++;
        } else {
            try {
                $db->query(
                    "UPDATE webapp_api_configs SET `{$field}` = ? WHERE webapp_id = ?",
                    [$encrypted, $webappId]
                );

                // Verifizieren: entschlüsseln und mit Original vergleichen
                $decrypted = $enc->decrypt($encrypted);
                if ($decrypted === $value) {
                    echo "   ✅ {$field}: verschlüsselt + verifiziert ({$preview})\n";
                    $totalEncrypted++;
                } else {
                    echo "   ❌ {$field}: VERSCHLÜSSELUNG FEHLERHAFT!\n";
                    // Klartext wiederherstellen
                    $db->query(
                        "UPDATE webapp_api_configs SET `{$field}` = ? WHERE webapp_id = ?",
                        [$value, $webappId]
                    );
                    $errors[] = "WebApp #{$webappId}, Feld: {$field}";
                }
            } catch (\Exception $e) {
                echo "   ❌ {$field}: FEHLER — {$e->getMessage()}\n";
                $errors[] = "WebApp #{$webappId}, Feld: {$field}: {$e->getMessage()}";
            }
        }
    }
    echo "\n";
}

echo "═══════════════════════════════════════════════════\n";
echo "📊 Ergebnis:\n";
echo "   Verschlüsselt: {$totalEncrypted}\n";
echo "   Übersprungen:  {$totalSkipped} (bereits verschlüsselt)\n";
echo "   Leer:          {$totalEmpty}\n";
if (!empty($errors)) {
    echo "   ❌ Fehler:      " . count($errors) . "\n";
    foreach ($errors as $err) echo "      - {$err}\n";
}
echo "═══════════════════════════════════════════════════\n";

if ($dryRun) {
    echo "\n💡 Ausführen ohne --dry-run um die Verschlüsselung durchzuführen.\n";
}

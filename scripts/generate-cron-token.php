<?php
/**
 * glulando.de — Generate Cron JWT Token
 * Erstellt einen langlebigen JWT-Token für Cronjob-API-Calls.
 *
 * Aufruf: php scripts/generate-cron-token.php
 * (aus dem Repo-Root /home/glulando/htdocs/glulando.de/)
 */

$baseDir = dirname(__DIR__);
$autoload = $baseDir . '/vendor/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

// .env laden
$envFile = $baseDir . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) {
            putenv(trim($line));
        }
    }
}

$secret = getenv('JWT_SECRET');
if (!$secret) {
    echo "❌ JWT_SECRET nicht in .env gesetzt!\n";
    echo "   .env gesucht in: {$envFile}\n";
    exit(1);
}

// Header
$header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);

// Payload: SuperAdmin-ähnlicher Token, gültig 1 Jahr
$payload = json_encode([
    'sub'  => 1,  // SuperAdmin User-ID
    'role' => 'superadmin',
    'type' => 'cron',
    'iat'  => time(),
    'exp'  => time() + (365 * 24 * 60 * 60), // 1 Jahr
]);

// Encode
$base64Header  = rtrim(strtr(base64_encode($header), '+/', '-_'), '=');
$base64Payload = rtrim(strtr(base64_encode($payload), '+/', '-_'), '=');
$signature     = hash_hmac('sha256', "{$base64Header}.{$base64Payload}", $secret, true);
$base64Sig     = rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

$token = "{$base64Header}.{$base64Payload}.{$base64Sig}";

// Speichern
$cronEnvDir  = '/etc/glulando';
$cronEnvFile = "{$cronEnvDir}/cron.env";

if (!is_dir($cronEnvDir)) {
    mkdir($cronEnvDir, 0700, true);
}

file_put_contents($cronEnvFile, "CRON_JWT_TOKEN=\"{$token}\"\n");
chmod($cronEnvFile, 0600);

echo "✅ Cron-Token generiert und gespeichert:\n";
echo "   Datei: {$cronEnvFile}\n";
echo "   Gültig bis: " . date('Y-m-d H:i:s', time() + (365 * 24 * 60 * 60)) . "\n";
echo "   Token: " . substr($token, 0, 40) . "...\n";

<?php
/**
 * CLI Push-Diagnose
 * Aufruf:  php cli/test-push.php [user_id] [webapp_id]
 * Beispiel: php cli/test-push.php 18 1
 */
require_once __DIR__ . '/../vendor/autoload.php';

// .env laden (manuell, kein Dotenv-Lib im autoload)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k); $v = trim($v, " \t\n\r\0\x0B\"'");
        if (!isset($_ENV[$k])) { $_ENV[$k] = $v; putenv("{$k}={$v}"); }
    }
}

use Glulando\Core\Database;
use Glulando\Services\PushService;

$userId   = (int)($argv[1] ?? 18);
$webappId = (int)($argv[2] ?? 1);

echo "=== Push-Diagnose ===\n";
echo "user_id={$userId}  webapp_id={$webappId}\n\n";

$db = Database::getInstance();

// 1) Subscriptions zaehlen
$rows = $db->query(
    "SELECT id, LEFT(endpoint,80) ep, created_at FROM push_subscriptions WHERE user_id=? AND webapp_id=?",
    [$userId, $webappId]
);
echo "Subscriptions: " . count($rows) . "\n";
foreach ($rows as $r) {
    $ep = is_object($r) ? $r->ep : $r['ep'];
    $ca = is_object($r) ? $r->created_at : $r['created_at'];
    echo "  - {$ep}...  (created {$ca})\n";
}
if (!$rows) { echo "\n[!] Keine Subscription. Im Browser neu abonnieren.\n"; exit(1); }

// 2) VAPID-Keys vorhanden?
$vapid = $db->query("SELECT `key` FROM platform_settings WHERE `key` IN ('vapid_public_key','vapid_private_key')");
echo "\nVAPID-Keys gefunden: " . count($vapid) . "/2\n";
if (count($vapid) < 2) { echo "[!] VAPID-Keys fehlen in platform_settings.\n"; exit(1); }

// 3) Direkter Send (ohne Trigger -> umgeht Preferences)
echo "\nSende Test-Push direkt ueber PushService...\n";
try {
    $svc = new PushService();
    $result = $svc->sendToUser($userId, $webappId, [
        'title' => 'CLI-Test ' . date('H:i:s'),
        'body'  => 'Direkter Server-Test (umgeht Auth/Routing/JS).',
        'url'   => '/feed',
    ]);
    echo "Result: " . json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";

    if (($result['sent'] ?? 0) > 0) {
        echo "\n[OK] Push wurde an FCM zugestellt. Wenn keine Notification erscheint:\n";
        echo "     -> Browser-Notification-Permission pruefen (chrome://settings/content/notifications)\n";
        echo "     -> Service Worker pruefen (DevTools > Application > Service Workers)\n";
    } elseif (($result['failed'] ?? 0) > 0) {
        echo "\n[FEHLER] FCM lehnt Endpoint ab. Errors: " . json_encode($result['errors'] ?? []) . "\n";
        echo "     -> Subscription tot. Im Browser neu abonnieren.\n";
    } else {
        echo "\n[?] Weder sent noch failed. Skipped: " . ($result['skipped'] ?? 0) . "\n";
    }
} catch (\Throwable $e) {
    echo "\n[EXCEPTION] " . $e->getMessage() . "\n";
    echo $e->getTraceAsString() . "\n";
    exit(1);
}

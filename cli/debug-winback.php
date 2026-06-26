<?php
/**
 * glulando.de — TEMP Winback Debug Runner
 * Ruft NUR den WinbackAutomationService auf und druckt das Ergebnis +
 * Diagnose direkt aus. Nach der Fehlersuche wieder loeschen.
 * Aufruf: php /home/glulando/htdocs/glulando.de/cli/debug-winback.php
 */

require_once __DIR__ . '/../vendor/autoload.php';

$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (str_starts_with(trim($line), '#')) continue;
        if (str_contains($line, '=')) putenv(trim($line));
    }
}

use Glulando\Core\Database;
use Glulando\Services\WinbackAutomationService;

$db = Database::getInstance();

echo "=== WINBACK DEBUG ===\n";

// 1) Welche Webapps erfasst die aeussere Query?
$webapps = $db->query("SELECT w.id, w.status, w.name FROM webapps w JOIN community_ai_config c ON c.webapp_id = w.id WHERE w.status = 'active' AND c.enabled = 1");
echo "Webapps in Schleife: " . count($webapps ?: []) . "\n";
foreach ($webapps ?: [] as $w) {
    echo "  -> webapp #{$w->id} ({$w->name})\n";
}

// 2) Wie viele Inaktive findet die innere Query fuer webapp 1?
$inactive = $db->query(
    "SELECT u.id, u.first_name,
            DATEDIFF(NOW(), GREATEST(
                COALESCE(u.last_login_at, u.created_at),
                COALESCE((SELECT MAX(p.created_at) FROM posts p WHERE p.user_id = u.id), '2000-01-01'),
                COALESCE((SELECT MAX(cm.created_at) FROM chat_messages cm WHERE cm.user_id = u.id), '2000-01-01')
            )) AS inactive_days
     FROM users u
     JOIN webapps w ON w.tenant_id = u.tenant_id
     WHERE w.id = 1 AND u.role IN ('member','free')
       AND u.status = 'active'
       AND u.created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
     HAVING inactive_days >= 7
     ORDER BY inactive_days DESC LIMIT 50"
);
echo "Inaktive (webapp 1): " . count($inactive ?: []) . "\n";

// 3) Service tatsaechlich laufen lassen
echo "--- run() ---\n";
try {
    $svc = new WinbackAutomationService();
    $stats = $svc->run();
    echo "Ergebnis: " . json_encode($stats) . "\n";
} catch (\Throwable $e) {
    echo "EXCEPTION: " . $e->getMessage() . "\n";
    echo "  in " . $e->getFile() . ":" . $e->getLine() . "\n";
}

// 4) Wurden Aktionen geschrieben?
$cnt = $db->queryOne("SELECT COUNT(*) AS c FROM winback_actions WHERE created_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)");
echo "winback_actions (letzte 5 Min): " . ($cnt->c ?? 0) . "\n";
echo "=== ENDE ===\n";

<?php
/**
 * glulando.de — KI-Experten Backfill-Script v1.0
 *
 * Findet alle Webapps OHNE KI-Experten (ausser Plattform webapp_id=1)
 * und seeded jeweils 10 KI-Experten via KiExpertSeedingService.
 *
 * Niche = webapps.name (Memory: "Niche aus Name ableiten").
 *
 * AUFRUF (auf VPS, als CLI):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/backfill-experts.php
 *
 * OPTIONAL: --webapp-id=NN  Nur eine bestimmte Webapp seeden
 *           --dry-run       Nur anzeigen, nichts schreiben
 *
 * Defensive: Bei Fehler einer Webapp werden andere weiter verarbeitet.
 * Idempotent: Webapps mit existierenden Experten werden skipped.
 */

declare(strict_types=1);

// Bootstrap
require_once __DIR__ . '/../vendor/autoload.php';
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (strpos(trim($line), '#') === 0 || !str_contains($line, '=')) continue;
        [$k, $v] = explode('=', $line, 2);
        $_ENV[trim($k)] = trim($v, " \t\n\r\0\x0B\"'");
    }
}

use Glulando\Core\Database;
use Glulando\Services\KiExpertSeedingService;

// CLI args parsen
$args = getopt('', ['webapp-id::', 'dry-run']);
$onlyWebappId = isset($args['webapp-id']) ? (int)$args['webapp-id'] : 0;
$dryRun = isset($args['dry-run']);

echo "================================================\n";
echo "  KI-Experten Backfill v1.0\n";
echo "  " . date('Y-m-d H:i:s') . "\n";
if ($dryRun) echo "  *** DRY RUN - keine Aenderungen ***\n";
if ($onlyWebappId) echo "  Filter: webapp_id={$onlyWebappId}\n";
echo "================================================\n\n";

$db = Database::getInstance();

// Webapps mit 0 Experten finden
$sql = "SELECT w.id, w.name, w.subdomain, COUNT(fcm.id) AS experts
        FROM webapps w
        LEFT JOIN fake_community_members fcm ON fcm.webapp_id = w.id AND fcm.is_ai_agent = 1
        WHERE w.id != 1 AND w.status = 'active'";
$params = [];
if ($onlyWebappId > 0) {
    $sql .= " AND w.id = ?";
    $params[] = $onlyWebappId;
}
$sql .= " GROUP BY w.id, w.name, w.subdomain HAVING experts = 0 ORDER BY w.id";

$webapps = $db->query($sql, $params);

if (empty($webapps)) {
    echo "Keine Webapps ohne Experten gefunden. Nichts zu tun.\n";
    exit(0);
}

echo count($webapps) . " Webapps ohne Experten gefunden:\n";
foreach ($webapps as $w) {
    echo "  - #{$w->id} '{$w->name}' ({$w->subdomain})\n";
}
echo "\n";

if ($dryRun) {
    echo "DRY RUN beendet. Lass --dry-run weg um wirklich zu seeden.\n";
    exit(0);
}

$totalCreated = 0;
$totalFailed = 0;

foreach ($webapps as $w) {
    $wid = (int)$w->id;
    $niche = trim((string)$w->name);
    if (mb_strlen($niche) < 5) {
        echo "[SKIP] #{$wid} '{$w->name}' - Name zu kurz fuer Niche (<5 Zeichen)\n";
        $totalFailed++;
        continue;
    }

    echo "[SEED] #{$wid} '{$w->name}' (Niche: {$niche})... ";
    flush();

    try {
        $result = KiExpertSeedingService::seedFromNiche($wid, $niche, $niche, 'professional');
        $created = (int)($result['created'] ?? 0);
        $requested = (int)($result['requested'] ?? 0);
        $errors = $result['errors'] ?? [];

        if ($created > 0) {
            echo "OK ({$created}/{$requested} Experten)\n";
            $totalCreated += $created;
        } else {
            echo "FEHLER (0 Experten erstellt)\n";
            if (!empty($errors)) {
                foreach ($errors as $e) echo "    -> {$e}\n";
            }
            $totalFailed++;
        }
    } catch (\Throwable $e) {
        echo "EXCEPTION: " . $e->getMessage() . "\n";
        $totalFailed++;
    }

    // Schonzeit zwischen AI-Calls
    sleep(2);
}

echo "\n================================================\n";
echo "  FERTIG\n";
echo "  Erfolgreich: {$totalCreated} Experten erstellt\n";
echo "  Fehlgeschlagen: {$totalFailed} Webapps\n";
echo "================================================\n";

exit($totalFailed > 0 ? 1 : 0);

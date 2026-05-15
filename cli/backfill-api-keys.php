<?php
/**
 * glulando.de — API-Key Inheritance Backfill v1.0 (15.05.2026)
 *
 * Iteriert ueber alle aktiven Webapps mit Owner-Email in der Whitelist
 * (platform_settings.platform_admin_emails) und vererbt fehlende
 * share_with_tenant=1 Master-Keys vom SuperAdmin.
 *
 * Idempotent: Bestehende provider_ids werden uebersprungen.
 *
 * AUFRUF (auf VPS, als CLI):
 *   cd /home/glulando/htdocs/glulando.de
 *   php cli/backfill-api-keys.php
 *
 * OPTIONAL: --webapp-id=NN   Nur eine bestimmte Webapp
 *           --dry-run        Nur anzeigen, nichts schreiben
 *           --force-email=x  Owner-Email-Check umgehen (NICHT fuer Fremdkunden!)
 */

declare(strict_types=1);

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
use Glulando\Services\ApiKeyInheritanceService;

$args = getopt('', ['webapp-id::', 'dry-run', 'force-email::']);
$onlyWebappId = isset($args['webapp-id']) ? (int)$args['webapp-id'] : 0;
$dryRun = isset($args['dry-run']);
$forceEmail = isset($args['force-email']) ? trim((string)$args['force-email']) : '';

echo "================================================\n";
echo "  API-Key Inheritance Backfill v1.0\n";
echo "  " . date('Y-m-d H:i:s') . "\n";
if ($dryRun) echo "  *** DRY RUN ***\n";
if ($onlyWebappId) echo "  Filter: webapp_id={$onlyWebappId}\n";
if ($forceEmail) echo "  ACHTUNG: --force-email aktiv — Whitelist umgangen!\n";
echo "================================================\n\n";

$db = Database::getInstance();

// Whitelist anzeigen
$wlRow = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'platform_admin_emails' LIMIT 1");
$whitelist = $wlRow ? array_filter(array_map('trim', explode(',', strtolower($wlRow->value)))) : [];
echo "Whitelist (" . count($whitelist) . " Emails): " . implode(', ', $whitelist) . "\n\n";

// Webapps + Owner finden
$sql = "SELECT w.id, w.name, w.subdomain, t.owner_user_id, u.email AS owner_email, u.role AS owner_role
        FROM webapps w
        JOIN tenants t ON t.id = w.tenant_id
        JOIN users u ON u.id = t.owner_user_id
        WHERE w.status = 'active' AND w.id != 1";
$params = [];
if ($onlyWebappId > 0) {
    $sql .= " AND w.id = ?";
    $params[] = $onlyWebappId;
}
$sql .= " ORDER BY w.id ASC";

$webapps = $db->query($sql, $params);

if (empty($webapps)) {
    echo "Keine Webapps gefunden.\n";
    exit(0);
}

$processed = 0;
$skipped = 0;
$totalCopied = 0;

foreach ($webapps as $w) {
    $wid = (int)$w->id;
    $email = strtolower(trim((string)$w->owner_email));
    $role = (string)($w->owner_role ?? '');

    // Whitelist-Check (kann mit --force-email umgangen werden)
    $allowed = ($role === 'superadmin') || in_array($email, $whitelist, true);
    if ($forceEmail && strtolower($forceEmail) === $email) $allowed = true;

    if (!$allowed) {
        echo "[SKIP] #{$wid} '{$w->name}' (Owner: {$email}) — nicht in Whitelist\n";
        $skipped++;
        continue;
    }

    echo "[CHECK] #{$wid} '{$w->name}' (Owner: {$email})... ";
    flush();

    if ($dryRun) {
        echo "wuerde vererben (dry-run)\n";
        $processed++;
        continue;
    }

    try {
        $r = ApiKeyInheritanceService::inheritForWebapp($wid, (int)$w->owner_user_id);
        $copied = (int)($r['copied'] ?? 0);
        $skippedKeys = (int)($r['skipped'] ?? 0);
        $reason = $r['reason'] ?? '';
        if ($copied > 0) {
            echo "OK ({$copied} kopiert, {$skippedKeys} schon vorhanden)\n";
            $totalCopied += $copied;
        } elseif ($skippedKeys > 0) {
            echo "schon komplett ({$skippedKeys} schon da)\n";
        } else {
            echo "nichts kopiert ({$reason})\n";
        }
        $processed++;
    } catch (\Throwable $e) {
        echo "FEHLER: " . $e->getMessage() . "\n";
    }
}

echo "\n================================================\n";
echo "  FERTIG\n";
echo "  Verarbeitet: {$processed} Webapps\n";
echo "  Skipped:     {$skipped} Webapps\n";
echo "  Kopiert:     {$totalCopied} Keys\n";
echo "================================================\n";
exit(0);

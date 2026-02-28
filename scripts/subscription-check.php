<?php
/**
 * glulando.de — Subscription Check (Wöchentlicher Cronjob)
 * Prüft abgelaufene Monats-Abos und deaktiviert WebApps.
 *
 * Aufruf: php scripts/subscription-check.php
 * (aus dem Repo-Root /home/glulando/htdocs/glulando.de/)
 */

$baseDir = dirname(__DIR__);
$autoload = $baseDir . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    echo "❌ vendor/autoload.php nicht gefunden in {$baseDir}\n";
    exit(1);
}
require_once $autoload;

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

use Glulando\Core\Database;

$db = Database::getInstance();

echo "[" . date('Y-m-d H:i:s') . "] Subscription-Check gestartet.\n";

// 1. Abgelaufene Monats-Abos finden (billing_end < NOW, plan != lifetime)
$expired = $db->query(
    "SELECT w.id, w.name, w.status, t.id AS tenant_id, t.name AS tenant_name,
            b.plan_type, b.billing_end, b.stripe_subscription_id
     FROM webapps w
     JOIN tenants t ON t.id = w.tenant_id
     LEFT JOIN billing b ON b.tenant_id = t.id
     WHERE w.status = 'active'
       AND b.plan_type = 'monthly'
       AND b.billing_end IS NOT NULL
       AND b.billing_end < NOW()
       AND b.stripe_subscription_id IS NOT NULL"
);

$suspended = 0;
$grace     = 0;

foreach ($expired as $w) {
    $daysPast = (int) ((time() - strtotime($w->billing_end)) / 86400);

    if ($daysPast > 7) {
        // Mehr als 7 Tage überfällig → Suspendieren
        $db->execute(
            "UPDATE webapps SET status = 'suspended', updated_at = NOW() WHERE id = ?",
            [$w->id]
        );
        $db->execute(
            "INSERT INTO audit_log (tenant_id, action, entity_type, entity_id, details, created_at)
             VALUES (?, 'webapp.suspended', 'webapp', ?, ?, NOW())",
            [$w->tenant_id, $w->id, json_encode([
                'reason'      => 'subscription_expired',
                'billing_end' => $w->billing_end,
                'days_past'   => $daysPast,
            ])]
        );
        $suspended++;
        echo "  🔒 SUSPENDED: {$w->tenant_name} ({$w->name}) — {$daysPast} Tage überfällig\n";
    } else {
        $grace++;
        echo "  ⚠️  GRACE: {$w->tenant_name} ({$w->name}) — {$daysPast} Tage überfällig (Grace Period)\n";
    }
}

// 2. Bereits suspendierte WebApps die reaktiviert werden könnten
$reactivatable = $db->query(
    "SELECT w.id, w.name, t.name AS tenant_name, b.billing_end
     FROM webapps w
     JOIN tenants t ON t.id = w.tenant_id
     LEFT JOIN billing b ON b.tenant_id = t.id
     WHERE w.status = 'suspended'
       AND b.billing_end IS NOT NULL
       AND b.billing_end > NOW()"
);

$reactivated = 0;
foreach ($reactivatable as $w) {
    $db->execute(
        "UPDATE webapps SET status = 'active', updated_at = NOW() WHERE id = ?",
        [$w->id]
    );
    $reactivated++;
    echo "  ✅ REACTIVATED: {$w->tenant_name} ({$w->name}) — Zahlung eingegangen\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Subscription-Check done: {$suspended} suspended, {$grace} in Grace Period, {$reactivated} reactivated.\n";

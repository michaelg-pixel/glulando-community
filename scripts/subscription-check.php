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

// 1. Abgelaufene Monats-Abos finden
//    Billing-Daten liegen auf der tenants-Tabelle (plan, plan_billing, next_billing_date)
$expired = $db->query(
    "SELECT w.id, w.name, w.status,
            t.id AS tenant_id, t.name AS tenant_name,
            t.plan, t.plan_billing, t.next_billing_date
     FROM webapps w
     JOIN tenants t ON t.id = w.tenant_id
     WHERE w.status = 'active'
       AND t.plan_billing = 'monthly'
       AND t.next_billing_date IS NOT NULL
       AND t.next_billing_date < NOW()"
);

$suspended = 0;
$grace     = 0;

foreach ($expired as $w) {
    $daysPast = (int) ((time() - strtotime($w->next_billing_date)) / 86400);

    if ($daysPast > 7) {
        // Mehr als 7 Tage überfällig → Suspendieren
        $db->execute(
            "UPDATE webapps SET status = 'suspended', updated_at = NOW() WHERE id = ?",
            [$w->id]
        );
        $db->execute(
            "UPDATE tenants SET status = 'suspended' WHERE id = ?",
            [$w->tenant_id]
        );
        $db->execute(
            "INSERT INTO audit_log (tenant_id, action, entity_type, entity_id, details, created_at)
             VALUES (?, 'webapp.suspended', 'webapp', ?, ?, NOW())",
            [$w->tenant_id, $w->id, json_encode([
                'reason'            => 'subscription_expired',
                'next_billing_date' => $w->next_billing_date,
                'days_past'         => $daysPast,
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
//    (Zahlung eingegangen → next_billing_date in der Zukunft)
$reactivatable = $db->query(
    "SELECT w.id, w.name, t.name AS tenant_name, t.id AS tenant_id, t.next_billing_date
     FROM webapps w
     JOIN tenants t ON t.id = w.tenant_id
     WHERE w.status = 'suspended'
       AND t.next_billing_date IS NOT NULL
       AND t.next_billing_date > NOW()"
);

$reactivated = 0;
foreach ($reactivatable as $w) {
    $db->execute(
        "UPDATE webapps SET status = 'active', updated_at = NOW() WHERE id = ?",
        [$w->id]
    );
    $db->execute(
        "UPDATE tenants SET status = 'active' WHERE id = ?",
        [$w->tenant_id]
    );
    $reactivated++;
    echo "  ✅ REACTIVATED: {$w->tenant_name} ({$w->name}) — Zahlung eingegangen\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Subscription-Check done: {$suspended} suspended, {$grace} in Grace Period, {$reactivated} reactivated.\n";

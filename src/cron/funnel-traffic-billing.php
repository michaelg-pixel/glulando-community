<?php
/**
 * Funnel Traffic Billing — Stuendlicher Cronjob
 * Zaehlt neue Besucher auf aktiven Funnels und zieht Credits ab.
 *
 * CloudPanel Cron: 0 * * * * php /home/glulando/htdocs/glulando.de/src/cron/funnel-traffic-billing.php
 */

$lockFile = '/tmp/funnel-traffic-billing.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 300) {
    exit(0); // Noch am Laufen
}
file_put_contents($lockFile, getmypid());

try {
    require_once __DIR__ . '/../../vendor/autoload.php';

    // DB-Spalte sicherstellen
    $db = \Glulando\Core\Database::getInstance();
    try {
        $col = $db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnels' AND COLUMN_NAME = 'billed_views'");
        if (!$col) {
            $db->execute("ALTER TABLE funnels ADD COLUMN billed_views INT DEFAULT 0 AFTER total_views");
            echo "Added billed_views column.\n";
        }
    } catch (\Throwable $e) {}

    $service = new \Glulando\Services\FunnelCreditService();
    $results = $service->billTraffic();

    $date = date('Y-m-d H:i:s');
    echo "[{$date}] Funnel Traffic Billing: " . count($results) . " Funnels verarbeitet.\n";
    foreach ($results as $r) {
        echo "  - {$r['funnel']}: {$r['action']}";
        if (isset($r['new_views'])) echo " ({$r['new_views']} views, {$r['cost']} credits)";
        if (isset($r['balance'])) echo " (balance: {$r['balance']})";
        echo "\n";
    }
} catch (\Throwable $e) {
    error_log("FunnelTrafficBilling ERROR: " . $e->getMessage());
    echo "ERROR: " . $e->getMessage() . "\n";
} finally {
    @unlink($lockFile);
}

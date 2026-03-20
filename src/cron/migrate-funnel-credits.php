<?php
/**
 * Migration: Funnel Traffic Credit Costs + billed_views Spalte
 * Einmalig ausfuehren: php src/cron/migrate-funnel-credits.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

$db = Database::getInstance();

// 1. billed_views Spalte sicherstellen
try {
    $col = $db->queryOne("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'funnels' AND COLUMN_NAME = 'billed_views'");
    if (!$col) {
        $db->execute("ALTER TABLE funnels ADD COLUMN billed_views INT DEFAULT 0 AFTER total_views");
        echo "Added: billed_views column to funnels\n";
    } else {
        echo "Exists: billed_views column\n";
    }
} catch (\Throwable $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

// 2. Credit-Cost Eintraege
$entries = [
    ['funnel_traffic',        'funnels', 'Funnel-Traffic (Besucher auf aktiven Funnels)', 1, 0.00, 1],
    ['funnel_wizard_chat',    'funnels', 'KI-Funnel-Wizard Chat-Nachricht',               1, 0.02, 1],
];

foreach ($entries as [$key, $cat, $desc, $credits, $apiCost, $min]) {
    $exists = $db->queryOne("SELECT id FROM credit_costs WHERE feature_key = ?", [$key]);
    if (!$exists) {
        $db->insert(
            "INSERT INTO credit_costs (feature_key, category, description, credits_required, api_cost_eur, min_credits, active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW())",
            [$key, $cat, $desc, $credits, $apiCost, $min]
        );
        echo "Inserted: {$key}\n";
    } else {
        echo "Exists: {$key}\n";
    }
}

// 3. Alte Step-basierte Eintraege deaktivieren (nicht mehr relevant)
$oldKeys = ['funnel_add_page_step', 'funnel_activate', 'funnel_duplicate_step', 'funnel_template_create'];
foreach ($oldKeys as $key) {
    $db->execute("UPDATE credit_costs SET active = 0 WHERE feature_key = ? AND active = 1", [$key]);
}
echo "Deactivated old step-based credit entries.\n";

echo "\nDone. Traffic-Credit-Modell aktiv.\n";
echo "Cronjob einrichten: 0 * * * * php /home/glulando/htdocs/glulando.de/src/cron/funnel-traffic-billing.php\n";

<?php
/**
 * Migration: Funnel Credit Costs einfuegen
 * Einmalig ausfuehren: php src/cron/migrate-funnel-credits.php
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Glulando\Core\Database;

$db = Database::getInstance();

$entries = [
    ['funnel_add_page_step',  'funnels', 'Seiten-Step hinzufuegen (Opt-in, Salespage, Checkout, etc.)', 2, 0.00, 1],
    ['funnel_activate',       'funnels', 'Funnel aktivieren / veroeffentlichen',                        1, 0.00, 1],
    ['funnel_duplicate_step', 'funnels', 'Funnel duplizieren (pro Seiten-Step)',                        1, 0.00, 1],
    ['funnel_template_create','funnels', 'Funnel aus Vorlage erstellen (Basis + Steps)',                3, 0.00, 1],
    ['funnel_wizard_chat',    'funnels', 'KI-Funnel-Wizard Chat-Nachricht',                            1, 0.02, 1],
];

foreach ($entries as [$key, $cat, $desc, $credits, $apiCost, $min]) {
    $exists = $db->queryOne("SELECT id FROM credit_costs WHERE feature_key = ?", [$key]);
    if (!$exists) {
        $db->insert(
            "INSERT INTO credit_costs (feature_key, category, description, credits_required, api_cost_eur, min_credits, active, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 1, NOW())",
            [$key, $cat, $desc, $credits, $apiCost, $min]
        );
        echo "Inserted: {$key} ({$credits} Credits)\n";
    } else {
        echo "Exists: {$key}\n";
    }
}

echo "\nDone. Funnel credit costs are ready.\n";

<?php
/**
 * Cron: Video Insights Analyse (w\u00f6chentlich)
 * Analysiert wiederkehrende Fragen pro Video, erstellt Cluster + Vorschl\u00e4ge.
 */

function runVideoInsightsAnalysis(): void
{
    require_once __DIR__ . '/../vendor/autoload.php';

    $db = \Glulando\Core\Database::getInstance();

    // Alle aktiven WebApps durchlaufen
    $webapps = $db->query(
        "SELECT id FROM webapps WHERE status = 'active'"
    );

    $svc = new \Glulando\Services\VideoInsightsService();
    $total = 0;

    foreach ($webapps as $wa) {
        try {
            $result = $svc->analyzeWeekly((int) $wa->id);
            $total += ($result['clusters_created'] ?? 0);
        } catch (\Throwable $e) {
            error_log("[VideoInsights] WebApp {$wa->id}: " . $e->getMessage());
        }
    }

    echo "[VideoInsights] {$total} Cluster erstellt/aktualisiert.\n";
}

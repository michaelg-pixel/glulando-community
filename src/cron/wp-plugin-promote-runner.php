<?php
/**
 * glulando.de — Cron Runner: WP-Plugin Promote v1.0 (30.05.2026)
 *
 * Legt fuer freigeschaltete Plugins (promote_enabled=1, Startdatum erreicht)
 * organische KI-Experten-DRAFTS in den erlaubten Communities an.
 * Drafts -> Admin gibt frei. Pro Plugin max. 1 Lauf alle 7 Tage.
 *
 * Wird taeglich von cli/cron-daily.php (run.php daily) aufgerufen.
 */

function runWpPluginPromote(): void
{
    try {
        $svc = new \Glulando\Services\WpPluginPromoteService();
        $result = $svc->runDuePromotions(7);
        if (($result['drafts_created'] ?? 0) > 0 || ($result['plugins_processed'] ?? 0) > 0) {
            echo sprintf(
                "  WP-Plugin-Promote: %d Drafts erstellt, %d skipped, %d Plugins\n",
                $result['drafts_created'] ?? 0,
                $result['skipped'] ?? 0,
                $result['plugins_processed'] ?? 0
            );
        }
    } catch (\Throwable $e) {
        error_log("[WpPluginPromote-Cron] " . $e->getMessage());
    }
}

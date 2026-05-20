<?php
/**
 * glulando.de — Cron Runner: WP-Plugin Onboarding Emails v1.0 (20.05.2026)
 *
 * Faellige Onboarding-Mails (Day 1/3/7/14) versenden.
 * Wird stuendlich von cli/cron-hourly.php aufgerufen.
 *
 * Max. 50 Mails pro Lauf (Rate-Limit-freundlich).
 */

function runWpPluginOnboarding(): void
{
    try {
        $svc = new \Glulando\Services\WpPluginOnboardingService();
        $result = $svc->processPending(50);
        if (($result['total'] ?? 0) > 0) {
            error_log(sprintf(
                "[WpPluginOnboarding] %d gepruefte / %d gesendet / %d failed / %d skipped",
                $result['total'], $result['sent'], $result['failed'], $result['skipped']
            ));
        }
    } catch (\Throwable $e) {
        error_log("[WpPluginOnboarding-Cron] " . $e->getMessage());
    }
}

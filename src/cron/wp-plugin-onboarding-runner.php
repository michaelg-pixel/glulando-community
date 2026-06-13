<?php
/**
 * glulando.de — Cron Runner: WP-Plugin Onboarding Emails v1.1 (13.06.2026)
 *
 * v1.1 (13.06.2026): + 48h-Reaktivierung. Nach den faelligen Onboarding-Mails
 *      werden inaktive Kaeufer (Lizenz vor 44-52h aktiviert, noch keine Frage
 *      gestellt) per Push/Mail reaktiviert. Idempotent, fail-silent.
 * v1.0 (20.05.2026): Faellige Onboarding-Mails (Day 1/3/7/14) versenden.
 *
 * Wird stuendlich von cli/cron-hourly.php aufgerufen.
 * Max. 50 Mails / 50 Reaktivierungen pro Lauf (Rate-Limit-freundlich).
 */

function runWpPluginOnboarding(): void
{
    $svc = new \Glulando\Services\WpPluginOnboardingService();

    // 1) Onboarding-Mails (Day 1/3/7/14)
    try {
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

    // 2) v1.1: 48h-Reaktivierung inaktiver Kaeufer (separater try-Block,
    //    damit ein Fehler hier die Mail-Verarbeitung oben nicht beeinflusst).
    try {
        $react = $svc->processReactivation(50);
        if (($react['checked'] ?? 0) > 0) {
            error_log(sprintf(
                "[WpReactivation] %d geprueft / %d push / %d mail / %d skipped",
                $react['checked'], $react['pushed'], $react['mailed'], $react['skipped']
            ));
        }
    } catch (\Throwable $e) {
        error_log("[WpReactivation-Cron] " . $e->getMessage());
    }
}

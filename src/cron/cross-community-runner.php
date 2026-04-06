<?php
/**
 * glulando.de — Cross-Community Discovery Email Runner v1.0
 * Sendet KI-Empfehlungs-Emails an neue User (2-6h nach Registration).
 */

function runCrossCommunityEmails(): void
{
    try {
        \Glulando\Controllers\CrossCommunityFunnelController::cronSendDiscoveryEmails();
    } catch (\Throwable $e) {
        error_log("[Cron] CrossCommunityEmails Error: " . $e->getMessage());
    }
}

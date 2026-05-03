<?php
/**
 * glulando.de Lite — Mail Rate Limits Cleanup Runner v1.0
 * 03.05.2026 — Loescht Eintraege > 7 Tage aus mail_rate_limits.
 *
 * Aufruf: aus cli/cron-daily.php
 */

use Glulando\Services\MailRateLimiter;

function runMailRateLimitCleanup(): void
{
    try {
        $rl = new MailRateLimiter();
        $deleted = $rl->cleanup(7);
        if ($deleted > 0) {
            error_log("[Cron][MailRateLimitCleanup] Deleted {$deleted} stale entries");
        }
    } catch (\Throwable $e) {
        error_log('[Cron][MailRateLimitCleanup] Failed: ' . $e->getMessage());
    }
}

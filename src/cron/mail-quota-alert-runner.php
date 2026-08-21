<?php
/**
 * glulando.de — Mail Quota Alert Runner v1.0 (21.08.2026)
 *
 * WARN-ONLY: stoppt keinen Versand, schickt nur eine Warnmail an
 * platform_admin_emails, wenn die Hochrechnung 70/85/95 % des
 * Kontingents erreicht. Pro Schwelle und Monat genau eine Mail.
 *
 * Aufruf: aus cli/cron-hourly.php
 */

use Glulando\Services\MailQuotaAlertService;

function runMailQuotaAlert(): void
{
    try {
        $res = (new MailQuotaAlertService())->run();
        if (!empty($res['fired'])) {
            error_log("[Cron][MailQuotaAlert] Warnung bei {$res['fired']} % versendet (Stand {$res['percent']} %)");
        }
    } catch (\Throwable $e) {
        error_log('[Cron][MailQuotaAlert] Failed: ' . $e->getMessage());
    }
}

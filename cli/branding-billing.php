<?php
/**
 * glulando.de — Branding Billing Cron v1.0
 * Monatlich 3 Credits pro Landing Page ohne "Powered by glulando".
 *
 * Crontab (1. jeden Monats um 03:00):
 *   0 3 1 * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/branding-billing.php
 *
 * Flags:
 *   --dry-run   Nur Vorschau, keine Abbuchung
 */

require_once __DIR__ . '/../vendor/autoload.php';

use Glulando\Services\BrandingBillingService;

$lockFile = '/tmp/glulando_branding_billing.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 600) {
    fwrite(STDERR, "Already running\n");
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

$dryRun = in_array('--dry-run', $argv ?? []);
$log = fn(string $msg) => fwrite(STDERR, date('[Y-m-d H:i:s] ') . $msg . "\n");

try {
    $svc = new BrandingBillingService();

    if ($dryRun) {
        $log("DRY-RUN — Keine Abbuchung");
        $preview = $svc->previewBilling();
        if (empty($preview)) {
            $log("Keine White-Label-Seiten gefunden.");
        } else {
            foreach ($preview as $p) {
                $status = $p['can_pay'] ? 'OK' : 'REVERT';
                $log("[{$status}] WebApp #{$p['webapp_id']} — Seite #{$p['page_id']} \"{$p['title']}\" — Balance: {$p['balance']} Credits");
            }
            $total = array_sum(array_column($preview, 'cost'));
            $log("Gesamt: " . count($preview) . " Seiten, {$total} Credits");
        }
    } else {
        $log("Branding-Billing gestartet");
        $result = $svc->runMonthlyBilling();
        $log("Fertig: {$result['charged']} abgerechnet, {$result['reverted']} zurückgesetzt, {$result['total_credits']} Credits");
        foreach ($result['details'] as $d) {
            $log("[{$d['action']}] WebApp #{$d['webapp_id']} — Seite #{$d['page_id']} \"{$d['title']}\"");
        }
    }

} catch (\Throwable $e) {
    $log("ERROR: " . $e->getMessage());
    exit(1);
}

@unlink($lockFile);

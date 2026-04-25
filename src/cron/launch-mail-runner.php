<?php
/**
 * glulando.de — Launch Mail Runner v1.0
 *
 * Wrapper fuer LaunchMailEngine im Cron-Kontext.
 * Ausgefuehrt stuendlich via cli/cron-hourly.php.
 */

require_once __DIR__ . '/../../vendor/autoload.php';

function runLaunchMailEngine(): void
{
    try {
        $engine = new \Glulando\Services\LaunchMailEngine();
        $stats = $engine->runForActiveLaunches();
        if (!empty($stats['skipped']) && $stats['skipped'] === 'quiet_hours') {
            return;
        }
        if (($stats['launches'] ?? 0) > 0 || ($stats['sent'] ?? 0) > 0) {
            $sent = $stats['sent'] ?? 0;
            $skipped = $stats['skipped'] ?? 0;
            $errors = $stats['errors'] ?? 0;
            $launches = $stats['launches'] ?? 0;
            echo "  LaunchMail: {$launches} active, {$sent} sent, {$skipped} skip, {$errors} err\n";
        }
    } catch (\Throwable $e) {
        echo "  LaunchMail Error: " . $e->getMessage() . "\n";
        error_log('[LaunchMailRunner] ' . $e->getMessage());
    }
}

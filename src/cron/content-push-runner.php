<?php
/**
 * content-push-runner.php v1.1
 * v1.1: KI-personalisierte Push-Stats im Log
 *
 * Cron-Hook fuer Content-Push-Services:
 *   - ContentNotificationService (hourly) — Push bei neuen Kursen/Webinaren
 *   - WebinarReminderService (hourly) — 48h/24h/1h Reminder-Serie
 *   - ContentRecommendPushService (daily) — KI-Empfehlungen
 */

function runContentNotifications(): void
{
    try {
        $svc = new \Glulando\Services\ContentNotificationService();
        $s = $svc->run();
        $total = $s['courses'] + $s['webinars'];
        if ($total > 0 || $s['pushed'] > 0) {
            echo "  ContentNotify: {$s['courses']} Kurse, {$s['webinars']} Webinare, {$s['pushed']} pushed\n";
        }
    } catch (\Throwable $e) {
        echo "  ContentNotify Error: " . $e->getMessage() . "\n";
    }
}

function runWebinarReminders(): void
{
    try {
        $svc = new \Glulando\Services\WebinarReminderService();
        $s = $svc->run();
        if ($s['sent'] > 0 || $s['skipped'] > 0) {
            echo "  WebinarRemind: {$s['sent']} sent, {$s['skipped']} skip\n";
        }
    } catch (\Throwable $e) {
        echo "  WebinarRemind Error: " . $e->getMessage() . "\n";
    }
}

function runContentRecommendations(): void
{
    try {
        $svc = new \Glulando\Services\ContentRecommendPushService();
        $s = $svc->run();
        $ki = $s['ki'] ?? 0;
        echo "  ContentRec: {$s['sent']} sent ({$ki} KI), {$s['skipped']} skip, {$s['checked']} checked\n";
    } catch (\Throwable $e) {
        echo "  ContentRec Error: " . $e->getMessage() . "\n";
    }
}

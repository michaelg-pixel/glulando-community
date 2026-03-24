<?php
/**
 * smart-recommendations.php v1.0
 * Cron-Wrapper fuer KI-Empfehlungen + Webinar-Reminders.
 *
 * Aufgerufen von run.php:
 *   hourly  → runWebinarReminders()
 *   daily   → runContentRecommendations()
 */

function runWebinarReminders(): void
{
    try {
        $svc = new \Glulando\Services\WebinarReminderService();
        $stats = $svc->run();
        if ($stats['sent'] > 0 || $stats['failed'] > 0) {
            echo "  Webinar-Reminders: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['failed']} fail\n";
        } else {
            echo "  Webinar-Reminders: keine faellig\n";
        }
    } catch (\Throwable $e) {
        echo "  Webinar-Reminders Error: " . $e->getMessage() . "\n";
    }
}

function runContentRecommendations(): void
{
    try {
        $svc = new \Glulando\Services\ContentRecommendPushService();
        $stats = $svc->run();
        echo "  Content-Empfehlungen: {$stats['sent']} sent, {$stats['skipped']} skip, {$stats['checked']} checked\n";
    } catch (\Throwable $e) {
        echo "  Content-Empfehlungen Error: " . $e->getMessage() . "\n";
    }
}

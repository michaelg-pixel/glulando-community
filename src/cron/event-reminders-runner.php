<?php
/**
 * Event-Reminder Runner v1.0
 * Wird von cli/cron-minutely.php aufgerufen.
 * Verschickt Push-Erinnerungen 1h / 15min / Start fuer alle Event-Zusagen.
 */

use Glulando\Services\EventReminderService;

function runEventReminders(): void
{
    try {
        $svc = new EventReminderService();
        $stats = $svc->processDue();
        $total = ($stats['60min'] ?? 0) + ($stats['15min'] ?? 0) + ($stats['start'] ?? 0);
        if ($total > 0) {
            error_log('[EventReminder] sent=' . $total . ' (60min=' . $stats['60min']
                    . ' 15min=' . $stats['15min'] . ' start=' . $stats['start'] . ')');
        }
    } catch (\Throwable $e) {
        error_log('[EventReminder] FATAL: ' . $e->getMessage());
    }
}

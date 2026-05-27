<?php
/**
 * Event-Reminder Runner v1.1
 * Verschickt Push-Erinnerungen 1h / 15min / Start fuer alle Event-Zusagen.
 *
 * v1.1 (27.05.2026): function_exists()-Guard. runEventReminders() wird
 *      seit run.php v6.2 auch dort (inline) deklariert. Wird diese Datei
 *      nach run.php geladen (egal von welchem Entrypoint), verhinderte die
 *      doppelte Deklaration den Cron mit einem Fatal Error
 *      ("Cannot redeclare function runEventReminders()"). Der Guard macht
 *      die Deklaration idempotent: existiert die Funktion bereits (run.php),
 *      wird sie hier uebersprungen — kein Redeclare mehr, egal wer laedt.
 */

use Glulando\Services\EventReminderService;

if (!function_exists('runEventReminders')) {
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
}

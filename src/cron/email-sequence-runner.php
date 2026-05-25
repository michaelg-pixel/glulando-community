<?php
/**
 * glulando.de — Email-Sequence Cron Runner v1.0 (25.05.2026)
 * Verdrahtet EmailSequenceService in den Cron (war bisher nie aufgerufen).
 *   daily:  detectTriggers() — neue Member in aktive Sequenzen einschreiben
 *   hourly: processQueue()   — faellige Sequenz-Mails versenden
 * Auto-Stopp bei Engagement steckt im Service (condition_check = still_inactive).
 */

use Glulando\Services\EmailSequenceService;

function runEmailSequenceTriggers(): void
{
    try {
        $stats = (new EmailSequenceService())->detectTriggers();
        if (($stats['enrolled'] ?? 0) > 0) echo "  EmailSeq-Trigger: {$stats['enrolled']} eingeschrieben, {$stats['skipped']} skip\n";
    } catch (\Throwable $e) {
        echo "  EmailSeq-Trigger Error: " . $e->getMessage() . "\n";
    }
}

function runEmailSequenceQueue(): void
{
    try {
        $stats = (new EmailSequenceService())->processQueue();
        if (($stats['sent'] ?? 0) > 0 || ($stats['failed'] ?? 0) > 0) echo "  EmailSeq-Queue: {$stats['sent']} sent, {$stats['completed']} done, {$stats['failed']} fail\n";
    } catch (\Throwable $e) {
        echo "  EmailSeq-Queue Error: " . $e->getMessage() . "\n";
    }
}

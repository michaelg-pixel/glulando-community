<?php
/**
 * content-push-runner.php v1.2
 * v1.2 16.07.2026: + runWebinarSequences() (minutely) — versendet die
 *   anpassbare Follow-up-Mail-Sequenz nach DOI/Termin
 *   (WebinarSequenceService::sendDueSequenceMails). Der Service war gebaut,
 *   wurde aber nie im Cron aufgerufen -> Sequenz-Mails gingen nie raus.
 *   Muss minutely laufen, damit die pro-Mail konfigurierten Offsets
 *   (Minuten/Stunden/Tage nach Anker) zeitgenau greifen. Dedup + 48h-Fenster
 *   liegen im Service.
 * v1.1: KI-personalisierte Push-Stats im Log
 *
 * Cron-Hook fuer Content-Push-Services:
 *   - ContentNotificationService (hourly) — Push bei neuen Kursen/Webinaren
 *   - WebinarReminderService (hourly) — 48h/24h/1h Reminder-Serie (Push)
 *   - WebinarSequenceService (minutely) — Follow-up-MAIL-Sequenz nach DOI/Termin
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

/**
 * Versendet faellige Follow-up-Mails aus der pro-Webinar konfigurierten
 * Sequenz (webinars.followup_sequence) bzw. der globalen Default-Sequenz.
 * Laeuft minutely, damit die Offsets zeitgenau greifen. Idempotenz/Dedup
 * (webinar_email_log, event=seq_{index}) + 48h-Rueckwirkfenster im Service.
 */
function runWebinarSequences(): void
{
    try {
        $svc = new \Glulando\Services\WebinarSequenceService();
        $sent = $svc->sendDueSequenceMails();
        if ($sent > 0) {
            echo "  WebinarSeq: {$sent} Follow-up-Mails gesendet\n";
        }
    } catch (\Throwable $e) {
        echo "  WebinarSeq Error: " . $e->getMessage() . "\n";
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

<?php
/**
 * glulando.de — Growth Features Cron Runner v1.0
 * Wird von run.php eingebunden.
 *
 * minutely: runFunnelAutopilotQueue()
 * hourly:   runEmailSequenceQueue()
 * daily:    runWinback(), runEmailSequenceTriggers(), runChallenges()
 * weekly:   runAffiliateRecruiter()
 */

function runFunnelAutopilotQueue(): void
{
    try {
        $svc = new \Glulando\Services\FunnelAutopilotService();
        $stats = $svc->processQueue();
        if ($stats['processed'] > 0) echo "  Funnel-Autopilot: {$stats['advanced']} advanced, {$stats['failed']} failed\n";
    } catch (\Throwable $e) { echo "  Funnel-Autopilot Error: " . $e->getMessage() . "\n"; }
}

function runEmailSequenceQueue(): void
{
    try {
        $svc = new \Glulando\Services\EmailSequenceService();
        $stats = $svc->processQueue();
        if ($stats['sent'] > 0 || $stats['failed'] > 0) echo "  Email-Sequenz: {$stats['sent']} sent, {$stats['completed']} done, {$stats['failed']} fail\n";
    } catch (\Throwable $e) { echo "  Email-Sequenz Error: " . $e->getMessage() . "\n"; }
}

function runWinback(): void
{
    try {
        $svc = new \Glulando\Services\WinbackAutomationService();
        $stats = $svc->run();
        $total = $stats['push'] + $stats['dm'] + $stats['coupon'] + $stats['call'];
        if ($total > 0) echo "  Winback: {$stats['push']}push {$stats['dm']}dm {$stats['coupon']}coupon {$stats['call']}call ({$stats['skipped']} skip)\n";
    } catch (\Throwable $e) { echo "  Winback Error: " . $e->getMessage() . "\n"; }
}

function runEmailSequenceTriggers(): void
{
    try {
        $svc = new \Glulando\Services\EmailSequenceService();
        $stats = $svc->detectTriggers();
        if ($stats['enrolled'] > 0) echo "  Email-Trigger: {$stats['enrolled']} enrolled, {$stats['skipped']} skipped\n";
    } catch (\Throwable $e) { echo "  Email-Trigger Error: " . $e->getMessage() . "\n"; }
}

function runChallenges(): void
{
    try {
        $svc = new \Glulando\Services\ChallengeAutopilotService();

        // 1. Aktive Challenges verarbeiten (taegliche Tasks + Pitches)
        $stats = $svc->processActiveChallenges();
        if ($stats['notified'] > 0 || $stats['completed'] > 0) {
            echo "  Challenge: {$stats['notified']} notified, {$stats['completed']} completed, {$stats['pitched']} pitched\n";
        }

        // 2. Neue Challenge erstellen (wenn keine aktiv)
        $db = \Glulando\Core\Database::getInstance();
        $webapps = $db->query("SELECT w.id FROM webapps w JOIN community_ai_config c ON c.webapp_id = w.id WHERE w.status = 'active' AND c.enabled = 1");
        foreach ($webapps ?: [] as $wa) {
            $created = $svc->autoCreate((int)$wa->id);
            if ($created) echo "  Challenge: Neue Challenge #{$created} erstellt fuer WebApp #{$wa->id}\n";
        }
    } catch (\Throwable $e) { echo "  Challenge Error: " . $e->getMessage() . "\n"; }
}

function runAffiliateRecruiter(): void
{
    try {
        $svc = new \Glulando\Services\AffiliateRecruiterService();
        $stats = $svc->run();
        if ($stats['invited'] > 0) echo "  Affiliate-Recruiter: {$stats['scored']} scored, {$stats['invited']} invited, {$stats['skipped']} skipped\n";
    } catch (\Throwable $e) { echo "  Affiliate-Recruiter Error: " . $e->getMessage() . "\n"; }
}

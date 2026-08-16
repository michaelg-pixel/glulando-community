<?php
/**
 * glulando.de — Growth Features Cron Runner v1.2
 * Wird von run.php / cron-Entrypoints eingebunden.
 *
 * v1.2 (16.08.2026): Challenge-AUTOPILOT (autoCreate) hinter Flag gelegt.
 *      Grund: autoCreate() legte pro Daily-Lauf eigenstaendig Challenges an,
 *      sobald keine aktive existierte — ohne Freigabe, ohne Join-Weg im
 *      Frontend (community-challenge-countdown.js wurde beim Lite-Umbau
 *      entfernt, ChallengeCountdownController existiert nicht mehr).
 *      Folge: challenge_participants blieb leer, der Tag-6-Post verkuendete
 *      oeffentlich "0 Teilnehmer", der Tag-7-Post bewarb einen DS24-Coupon,
 *      der nie angelegt wird.
 *      Schalter: platform_settings.challenge_autopilot_enabled ('1' = an).
 *      Fehlt der Key oder ist er != '1' → kein Auto-Anlegen.
 *      processActiveChallenges() laeuft weiter, damit manuell angelegte
 *      Challenges sauber beendet und Badges vergeben werden.
 *
 * v1.1 (27.05.2026): runEmailSequenceQueue() + runEmailSequenceTriggers()
 *      ENTFERNT. Diese zwei Funktionen wurden mit run.php v6.9 (25.05.2026)
 *      zusaetzlich in src/cron/email-sequence-runner.php deklariert, das von
 *      run.php geladen wird. Da run.php in JEDEM Cron-Entrypoint zuerst
 *      eingebunden wird und growth-features-runner.php danach, fuehrte die
 *      doppelte Funktionsdeklaration zu einem Fatal Error
 *      ("Cannot redeclare function runEmailSequenceQueue()") beim require
 *      dieser Datei. Folge: ALLE nachfolgenden Jobs (minutely/hourly/daily)
 *      ab dem growth-features-Load liefen nicht mehr — u.a. Boost-Cleanup,
 *      Bulk-Avatar, Event-Reminder, Cross-Community, Launch-Mails,
 *      Winback, Challenges, MailRateLimit-Cleanup, UserAccessExpiry.
 *      Fix: email-sequence-runner.php ist jetzt alleinige Quelle der beiden
 *      Email-Funktionen (identische Implementierung). Hier nur noch die
 *      growth-spezifischen Runner.
 *
 * Aufrufer:
 *   minutely: runFunnelAutopilotQueue()
 *   daily:    runWinback(), runChallenges()
 *   weekly:   runAffiliateRecruiter()
 *   (runEmailSequenceQueue/Triggers kommen aus email-sequence-runner.php)
 */

function runFunnelAutopilotQueue(): void
{
    try {
        $svc = new \Glulando\Services\FunnelAutopilotService();
        $stats = $svc->processQueue();
        if ($stats['processed'] > 0) echo "  Funnel-Autopilot: {$stats['advanced']} advanced, {$stats['failed']} failed\n";
    } catch (\Throwable $e) { echo "  Funnel-Autopilot Error: " . $e->getMessage() . "\n"; }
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

/** Ist der Challenge-Autopilot (automatisches Anlegen) freigeschaltet? */
if (!function_exists('glChallengeAutopilotEnabled')) {
    function glChallengeAutopilotEnabled(): bool
    {
        try {
            $db = \Glulando\Core\Database::getInstance();
            $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'challenge_autopilot_enabled' LIMIT 1");
            return $row && (string)$row->value === '1';
        } catch (\Throwable $e) {
            return false; // im Zweifel AUS
        }
    }
}

function runChallenges(): void
{
    try {
        $svc = new \Glulando\Services\ChallengeAutopilotService();

        // 1. Aktive Challenges verarbeiten (taegliche Tasks + Pitches + Beenden)
        $stats = $svc->processActiveChallenges();
        if ($stats['notified'] > 0 || $stats['completed'] > 0) {
            echo "  Challenge: {$stats['notified']} notified, {$stats['completed']} completed, {$stats['pitched']} pitched\n";
        }

        // 2. Neue Challenge automatisch erstellen — nur wenn ausdruecklich freigeschaltet
        if (!glChallengeAutopilotEnabled()) {
            return;
        }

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

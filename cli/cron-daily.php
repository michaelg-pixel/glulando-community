<?php
/**
 * glulando.de — Cron: Daily v1.6
 * v1.6 23.09.2026: + runBookingCleanup — stornierte Buchungen > 90 Tage loeschen.
 * v1.5 28.05.2026: + runReferralRewards — Backfill referral_settings (fehlte bei
 *       auto-provisionierten Tenants) + ReferralFraudService::cronProcessPending()
 *       (48h Anti-Fraud-Grant war nie verdrahtet -> Referral-Punkte kamen nie an).
 * v1.4 20.05.2026: + UserAccessExpiryRunner — sperrt Pay-First-Member
 *       deren Abo-Periode abgelaufen ist (users.paid_access_until < NOW()).
 * v1.3 03.05.2026: + MailRateLimitCleanup (Lite-Schutz)
 * v1.2: + Winback, Email-Trigger, Challenges (Growth Features)
 * v1.1: + AutonomousSpaceCreator
 *
 * CloudPanel Crontab (taeglich 03:00):
 *   /usr/bin/php /home/glulando/htdocs/glulando.de/cli/cron-daily.php
 */

$argv = ['cron', 'daily'];

$lockFile = '/tmp/glulando_cron_daily.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 7200) {
    exit(0);
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

require __DIR__ . '/../src/cron/run.php';

// v1.1: Autonomer Space-Creator
require_once __DIR__ . '/../src/cron/auto-space-creator-runner.php';
runAutonomousSpaceCreator();

// v1.2: Growth Features (Winback + Email-Trigger + Challenges)
require_once __DIR__ . '/../src/cron/growth-features-runner.php';
runWinback();
runEmailSequenceTriggers();
runChallenges();

// v1.3 LITE: Mail-Rate-Limit-Tabelle aufraeumen (>7 Tage alte Eintraege)
require_once __DIR__ . '/../src/cron/mail-rate-limit-cleanup-runner.php';
runMailRateLimitCleanup();

// v1.4: Abgelaufene Pay-First-Community-Member sperren
require_once __DIR__ . '/../src/cron/user-access-expiry-runner.php';
runUserAccessExpiry();

// v1.5: Referral-Settings-Backfill + 48h Anti-Fraud-Reward-Grant
require_once __DIR__ . '/../src/cron/referral-reward-runner.php';
runReferralRewards();

// v1.6: Stornierte Buchungen > 90 Tage loeschen (Terminbuchung)
require_once __DIR__ . '/../src/cron/booking-cleanup-runner.php';
runBookingCleanup();

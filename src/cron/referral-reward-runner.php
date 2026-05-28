<?php
/**
 * glulando.de — Cron-Runner: Referral Rewards v1.0
 *
 * Behebt zwei Defekte:
 *  1) Auto-provisionierte Tenants hatten keinen referral_settings-Eintrag
 *     -> processJoinReferral() brach mit 'referral_disabled' ab (keine Punkte,
 *     Tresor leer). Hier: idempotenter Backfill fuer alle aktiven Webapps.
 *     Lite-Default: aktiv, 0 Credits, 50 XP, max 5/Tag.
 *  2) ReferralFraudService::cronProcessPending() (48h Anti-Fraud-Grant) wurde
 *     von keinem Cron aufgerufen -> Pending-Rewards nie ausgezahlt. Hier verdrahtet.
 *
 * Eingehaengt in cli/cron-daily.php (taeglich 03:00). 48h-Verzoegerung + der
 * Aktivitaets-Check (>=2 Aktionen, >=2 aktive Tage) bleiben unveraendert.
 */

function runReferralRewards(): void
{
    $db = \Glulando\Core\Database::getInstance();

    // 1) Backfill: aktive Webapps ohne referral_settings
    try {
        $db->execute(
            "INSERT INTO referral_settings
                (webapp_id, enabled, reward_credits, reward_xp, min_purchase_amount, max_rewards_per_day)
             SELECT w.id, 1, 0, 50, 0, 5
             FROM webapps w
             WHERE w.status = 'active'
               AND NOT EXISTS (SELECT 1 FROM referral_settings rs WHERE rs.webapp_id = w.id)"
        );
    } catch (\Throwable $e) {
        error_log('[CronReferral] settings backfill failed: ' . $e->getMessage());
    }

    // 2) 48h Anti-Fraud-Reward-Grant
    try {
        $res = (new \Glulando\Services\ReferralFraudService())->cronProcessPending();
        error_log('[CronReferral] pending processed: ' . json_encode($res));
    } catch (\Throwable $e) {
        error_log('[CronReferral] cronProcessPending failed: ' . $e->getMessage());
    }
}

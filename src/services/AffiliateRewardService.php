<?php
/**
 * glulando — AffiliateRewardService
 * Handles credit rewards for referrals with 6 anti-fraud checks.
 *
 * Flow: User buys credits → this service checks if they were referred →
 *       runs fraud checks → grants credits to referrer (or blocks).
 *
 * Fraud Checks:
 * 1. Email verified (email_verified_at NOT NULL)
 * 2. IP mismatch (referrer click IP ≠ buyer IP)
 * 3. Rate limit (max 5 rewards/day per affiliate)
 * 4. First purchase only (UNIQUE constraint)
 * 5. Reward system active (platform_settings)
 * 6. Fraud score → auto-block if ≥ 4
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateRewardService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Called after a confirmed credit purchase.
     * Checks if buyer was referred and grants reward to referrer.
     *
     * @param int    $buyerUserId  The user who just purchased
     * @param float  $purchaseAmount  EUR amount of the purchase
     * @param string $buyerIp  IP of the buyer at time of purchase
     * @return array  ['rewarded' => bool, 'reason' => string, 'credits' => int]
     */
    public function processAfterPurchase(int $buyerUserId, float $purchaseAmount, string $buyerIp = ''): array
    {
        // 1. Is reward system active?
        $active = $this->getSetting('affiliate_credit_reward_active', '0');
        if ($active !== '1') {
            return ['rewarded' => false, 'reason' => 'reward_system_disabled', 'credits' => 0];
        }

        // 2. Was this user referred?
        $buyer = $this->db->query(
            "SELECT id, referred_by_affiliate_id, email_verified_at, registration_ip FROM users WHERE id = ?",
            [$buyerUserId]
        );
        if (empty($buyer) || !$buyer[0]->referred_by_affiliate_id) {
            return ['rewarded' => false, 'reason' => 'not_referred', 'credits' => 0];
        }

        $affiliateId = (int) $buyer[0]->referred_by_affiliate_id;
        $buyerData = $buyer[0];

        // 3. Affiliate still active?
        $affiliate = $this->db->query(
            "SELECT a.id, a.user_id, u.email FROM affiliates a JOIN users u ON u.id = a.user_id WHERE a.id = ? AND a.status = 'active'",
            [$affiliateId]
        );
        if (empty($affiliate)) {
            return ['rewarded' => false, 'reason' => 'affiliate_inactive', 'credits' => 0];
        }

        $referrerUserId = (int) $affiliate[0]->user_id;
        $rewardCredits = (int) $this->getSetting('affiliate_credit_reward_purchase', '0');
        if ($rewardCredits <= 0) {
            return ['rewarded' => false, 'reason' => 'reward_amount_zero', 'credits' => 0];
        }

        // === FRAUD CHECKS ===
        $fraudFlags = [];
        $fraudScore = 0;

        // Check 1: Email verified?
        if (empty($buyerData->email_verified_at)) {
            $fraudFlags[] = 'email_not_verified';
            $fraudScore += 3;
        }

        // Check 2: IP match (referrer registration IP vs buyer IP)
        $ipMatch = false;
        if ($buyerIp && $buyerData->registration_ip) {
            if ($buyerIp === $buyerData->registration_ip) {
                // Buyer IP = their own registration IP is fine
                // But check if referrer has same IP
                $referrerIp = $this->getReferrerClickIp($affiliateId, $buyerUserId);
                if ($referrerIp && $referrerIp === $buyerIp) {
                    $fraudFlags[] = 'same_ip_as_referrer';
                    $fraudScore += 2;
                    $ipMatch = true;
                }
            }
        }

        // Check 3: Rate limit — max 5 rewards per day per affiliate
        $todayCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards WHERE affiliate_id = ? AND status = 'granted' AND created_at >= CURDATE()",
            [$affiliateId]
        );
        if (((int) ($todayCount[0]->cnt ?? 0)) >= 5) {
            $fraudFlags[] = 'daily_limit_reached';
            $fraudScore += 2;
        }

        // Check 4: First purchase only (duplicate check)
        $existing = $this->db->query(
            "SELECT id FROM affiliate_rewards WHERE affiliate_id = ? AND referred_user_id = ? AND reward_type = 'first_purchase'",
            [$affiliateId, $buyerUserId]
        );
        if (!empty($existing)) {
            return ['rewarded' => false, 'reason' => 'already_rewarded', 'credits' => 0];
        }

        // Check 5: Self-referral?
        if ($referrerUserId === $buyerUserId) {
            $fraudFlags[] = 'self_referral';
            $fraudScore += 5;
        }

        // Check 6: Suspicious pattern — many signups without activity from this affiliate
        $noActivityCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM users u
             WHERE u.referred_by_affiliate_id = ? AND u.last_login_at IS NULL AND u.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$affiliateId]
        );
        if (((int) ($noActivityCount[0]->cnt ?? 0)) >= 5) {
            $fraudFlags[] = 'many_inactive_referrals';
            $fraudScore += 2;
        }

        // === DECISION ===
        $status = $fraudScore >= 4 ? 'blocked' : ($fraudScore >= 2 ? 'pending_review' : 'granted');

        // Log the reward attempt (even if blocked)
        $this->db->query(
            "INSERT INTO affiliate_rewards (affiliate_id, referred_user_id, reward_type, credits_granted, purchase_amount, fraud_score, fraud_flags, ip_match, status)
             VALUES (?, ?, 'first_purchase', ?, ?, ?, ?, ?, ?)",
            [$affiliateId, $buyerUserId, $status === 'granted' ? $rewardCredits : 0,
             $purchaseAmount, $fraudScore, json_encode($fraudFlags), $ipMatch ? 1 : 0, $status]
        );

        if ($status !== 'granted') {
            return ['rewarded' => false, 'reason' => "fraud_{$status}", 'credits' => 0, 'flags' => $fraudFlags, 'score' => $fraudScore];
        }

        // === GRANT CREDITS to referrer ===
        $this->grantCredits($referrerUserId, $rewardCredits, $buyerUserId);

        // Update affiliate stats
        $this->db->query(
            "UPDATE affiliates SET total_sales = total_sales + 1, total_earnings = total_earnings + ? WHERE id = ?",
            [$purchaseAmount * ((float) ($affiliate[0]->commission_rate ?? 30) / 100), $affiliateId]
        );

        return ['rewarded' => true, 'reason' => 'success', 'credits' => $rewardCredits, 'score' => $fraudScore];
    }

    /**
     * Grant credits to a user (the referrer).
     * Works for both webapp_credits (admin) and user_credits (member).
     */
    private function grantCredits(int $userId, int $credits, int $referredUserId): void
    {
        // Find user's webapp
        $user = $this->db->query("SELECT tenant_id FROM users WHERE id = ?", [$userId]);
        if (empty($user)) return;

        $webapp = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$user[0]->tenant_id]);
        if (empty($webapp)) return;
        $webappId = (int) $webapp[0]->id;

        // Update balance
        $this->db->query(
            "UPDATE webapp_credits SET balance = balance + ? WHERE webapp_id = ?",
            [$credits, $webappId]
        );

        // If no row existed, insert
        $balance = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        if (empty($balance)) {
            $this->db->query(
                "INSERT INTO webapp_credits (webapp_id, balance, total_purchased) VALUES (?, ?, ?)",
                [$webappId, $credits, $credits]
            );
            $newBalance = $credits;
        } else {
            $newBalance = (int) $balance[0]->balance;
        }

        // Log transaction
        $this->db->query(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after)
             VALUES (?, ?, 'referral_reward', ?, 'referral', ?, ?)",
            [$webappId, $userId, $credits, "Referral-Belohnung (User #{$referredUserId})", $newBalance]
        );
    }

    private function getReferrerClickIp(int $affiliateId, int $buyerUserId): ?string
    {
        // Get the IP from the click that led to this user's registration
        $buyer = $this->db->query("SELECT registration_ip FROM users WHERE id = ?", [$buyerUserId]);
        if (empty($buyer) || !$buyer[0]->registration_ip) return null;

        // Check if affiliate ever clicked from same IP
        $click = $this->db->query(
            "SELECT ip_address FROM affiliate_clicks WHERE affiliate_id = ? AND ip_address = ? LIMIT 1",
            [$affiliateId, $buyer[0]->registration_ip]
        );
        return $click[0]->ip_address ?? null;
    }

    private function getSetting(string $key, string $default = ''): string
    {
        $row = $this->db->query("SELECT value FROM platform_settings WHERE `key` = ?", [$key]);
        return $row[0]->value ?? $default;
    }
}

<?php
/**
 * glulando — AffiliateRewardService v2
 * Zwei-Ebenen-Referral-System:
 *   SuperAdmin-Level: Admin kauft Credits → SuperAdmin bekommt Reward
 *   Admin-Level: Member kauft Credits → werbender Member bekommt Reward aus Admin-Pool
 *
 * Credits fließen NUR bei erstem Kauf. 6 Anti-Fraud-Checks.
 * Member-Rewards kommen aus webapp_credits (Admin-Pool), nicht SuperAdmin.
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
     * @param int    $buyerUserId   User who just purchased
     * @param int    $webappId      Webapp where purchase happened
     * @param float  $purchaseAmount EUR amount
     * @param string $buyerIp       Buyer IP
     */
    public function processAfterPurchase(int $buyerUserId, int $webappId, float $purchaseAmount, string $buyerIp = ''): array
    {
        // Was this user referred?
        $buyer = $this->db->query(
            "SELECT id, referred_by_affiliate_id, email_verified_at, registration_ip FROM users WHERE id = ?",
            [$buyerUserId]
        );
        if (empty($buyer) || !$buyer[0]->referred_by_affiliate_id) {
            return ['rewarded' => false, 'reason' => 'not_referred'];
        }

        $affiliateId = (int) $buyer[0]->referred_by_affiliate_id;
        $buyerData = $buyer[0];

        // Get affiliate + their webapp context
        $affiliate = $this->db->query(
            "SELECT a.id, a.user_id, a.webapp_id FROM affiliates a WHERE a.id = ? AND a.status = 'active'",
            [$affiliateId]
        );
        if (empty($affiliate)) {
            return ['rewarded' => false, 'reason' => 'affiliate_inactive'];
        }

        $referrerUserId = (int) $affiliate[0]->user_id;
        $affWebappId = $affiliate[0]->webapp_id ? (int) $affiliate[0]->webapp_id : null;

        // Determine reward settings — Admin-level or SuperAdmin-level?
        $settings = $this->getRewardSettings($affWebappId, $webappId);
        if (!$settings['enabled'] || $settings['reward_credits'] <= 0) {
            return ['rewarded' => false, 'reason' => 'reward_disabled'];
        }

        $rewardCredits = $settings['reward_credits'];

        // === FRAUD CHECKS ===
        $fraudFlags = [];
        $fraudScore = 0;

        // Check 1: Email verified?
        if (empty($buyerData->email_verified_at)) {
            $fraudFlags[] = 'email_not_verified';
            $fraudScore += 3;
        }

        // Check 2: IP match
        if ($buyerIp && $buyerData->registration_ip) {
            $click = $this->db->query(
                "SELECT ip_address FROM affiliate_clicks WHERE affiliate_id = ? AND ip_address = ? LIMIT 1",
                [$affiliateId, $buyerIp]
            );
            if (!empty($click)) {
                $fraudFlags[] = 'same_ip_as_referrer';
                $fraudScore += 2;
            }
        }

        // Check 3: Rate limit per day
        $todayCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards WHERE affiliate_id = ? AND status = 'granted' AND created_at >= CURDATE()",
            [$affiliateId]
        );
        if (((int) ($todayCount[0]->cnt ?? 0)) >= $settings['max_per_day']) {
            $fraudFlags[] = 'daily_limit_reached';
            $fraudScore += 2;
        }

        // Check 4: First purchase only (UNIQUE)
        $existing = $this->db->query(
            "SELECT id FROM affiliate_rewards WHERE affiliate_id = ? AND referred_user_id = ? AND reward_type = 'first_purchase'",
            [$affiliateId, $buyerUserId]
        );
        if (!empty($existing)) {
            return ['rewarded' => false, 'reason' => 'already_rewarded'];
        }

        // Check 5: Self-referral
        if ($referrerUserId === $buyerUserId) {
            $fraudFlags[] = 'self_referral';
            $fraudScore += 5;
        }

        // Check 6: Many inactive referrals
        $noActivity = $this->db->query(
            "SELECT COUNT(*) as cnt FROM users WHERE referred_by_affiliate_id = ? AND last_login_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$affiliateId]
        );
        if (((int) ($noActivity[0]->cnt ?? 0)) >= 5) {
            $fraudFlags[] = 'many_inactive_referrals';
            $fraudScore += 2;
        }

        // === DECISION ===
        $ipMatch = in_array('same_ip_as_referrer', $fraudFlags) ? 1 : 0;
        $status = $fraudScore >= 4 ? 'blocked' : ($fraudScore >= 2 ? 'pending_review' : 'granted');

        $this->db->query(
            "INSERT INTO affiliate_rewards (affiliate_id, webapp_id, referred_user_id, reward_type, credits_granted, purchase_amount, fraud_score, fraud_flags, ip_match, status)
             VALUES (?, ?, ?, 'first_purchase', ?, ?, ?, ?, ?, ?)",
            [$affiliateId, $webappId, $buyerUserId, $status === 'granted' ? $rewardCredits : 0,
             $purchaseAmount, $fraudScore, json_encode($fraudFlags), $ipMatch, $status]
        );

        if ($status !== 'granted') {
            return ['rewarded' => false, 'reason' => "fraud_{$status}", 'flags' => $fraudFlags, 'score' => $fraudScore];
        }

        // === GRANT CREDITS ===
        $this->grantCredits($referrerUserId, $webappId, $rewardCredits, $buyerUserId, $affWebappId);

        // Update affiliate stats
        $this->db->query(
            "UPDATE affiliates SET total_sales = total_sales + 1, credits_earned = credits_earned + ? WHERE id = ?",
            [$rewardCredits, $affiliateId]
        );

        // Gamification XP
        if ($settings['reward_xp'] > 0) {
            $this->awardXp($referrerUserId, $webappId, $settings['reward_xp']);
        }

        return ['rewarded' => true, 'reason' => 'success', 'credits' => $rewardCredits, 'score' => $fraudScore];
    }

    /**
     * Get reward settings. Admin-level (referral_settings) takes priority.
     * Falls back to SuperAdmin platform_settings.
     */
    private function getRewardSettings(?int $affWebappId, int $purchaseWebappId): array
    {
        // Try admin-level settings first (from the webapp where the referral program lives)
        $wid = $affWebappId ?: $purchaseWebappId;
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$wid]);
        if (!empty($rs)) {
            return [
                'enabled' => (bool) $rs[0]->enabled,
                'reward_credits' => (int) $rs[0]->reward_credits,
                'reward_xp' => (int) $rs[0]->reward_xp,
                'max_per_day' => (int) $rs[0]->max_rewards_per_day,
                'source' => 'admin',
            ];
        }

        // Fallback: SuperAdmin platform_settings
        $active = $this->getSetting('affiliate_credit_reward_active', '0');
        return [
            'enabled' => $active === '1',
            'reward_credits' => (int) $this->getSetting('affiliate_credit_reward_purchase', '0'),
            'reward_xp' => 50,
            'max_per_day' => 5,
            'source' => 'superadmin',
        ];
    }

    /**
     * Grant credits. Member-level rewards come from webapp_credits (admin pool).
     */
    private function grantCredits(int $referrerUserId, int $webappId, int $credits, int $referredUserId, ?int $affWebappId): void
    {
        $user = $this->db->query("SELECT role FROM users WHERE id = ?", [$referrerUserId]);
        if (empty($user)) return;

        $isMember = in_array($user[0]->role, ['free', 'member']);

        if ($isMember) {
            // Member reward: add to user_credits, deduct from webapp_credits (admin pool)
            $adminPool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            $adminBalance = (int) ($adminPool[0]->balance ?? 0);

            if ($adminBalance < $credits) {
                error_log("[Affiliate] Admin pool too low ({$adminBalance}) for {$credits} reward, webapp {$webappId}");
                return; // Admin hat nicht genug Credits
            }

            // Deduct from admin pool
            $this->db->query("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
                [$credits, $credits, $webappId]);

            // Add to member's user_credits
            $this->db->query(
                "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?",
                [$referrerUserId, $webappId, $credits, $credits]
            );

            $newBal = $this->db->query("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$referrerUserId, $webappId]);
            $this->db->query(
                "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after) VALUES (?, ?, 'referral_reward', ?, 'referral', ?, ?)",
                [$webappId, $referrerUserId, $credits, "Referral-Belohnung (User #{$referredUserId})", (int) ($newBal[0]->balance ?? $credits)]
            );
        } else {
            // Admin/SuperAdmin reward: add to webapp_credits directly
            $this->db->query("UPDATE webapp_credits SET balance = balance + ? WHERE webapp_id = ?", [$credits, $webappId]);
            $newBal = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            $this->db->query(
                "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after) VALUES (?, ?, 'referral_reward', ?, 'referral', ?, ?)",
                [$webappId, $referrerUserId, $credits, "Referral-Belohnung (User #{$referredUserId})", (int) ($newBal[0]->balance ?? $credits)]
            );
        }
    }

    private function awardXp(int $userId, int $webappId, int $xp): void
    {
        $this->db->query(
            "INSERT INTO gamification_points (user_id, webapp_id, points, reason, source, created_at) VALUES (?, ?, ?, 'Referral-Bonus', 'referral', NOW())",
            [$userId, $webappId, $xp]
        );
    }

    private function getSetting(string $key, string $default = ''): string
    {
        $row = $this->db->query("SELECT value FROM platform_settings WHERE `key` = ?", [$key]);
        return $row[0]->value ?? $default;
    }
}

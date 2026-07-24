<?php
/**
 * glulando — AffiliateRewardService v3.1
 *
 * v3.1 (24.07.2026): FIX awardXp(). Vier Bugs auf einmal behoben:
 *      1) Der INSERT schrieb in eine Spalte `source`, die es in
 *         gamification_points NICHT gibt -> jede Referral-XP-Vergabe
 *         warf eine SQL-Exception, es wurden NIE Punkte gutgeschrieben.
 *      2) `type` fehlte im INSERT. getProfile() summiert aber ueber
 *         type IN ('earn','admin','refund') -> der Eintrag waere selbst
 *         bei existierender Spalte nie in die Balance eingeflossen.
 *      3) Der direkte INSERT umging GamificationService::award() komplett.
 *         Damit griff der gekaufte Perk 'referral_boost' (2x, 7 Tage,
 *         250 P) nie — der User zahlte fuer eine wirkungslose Praemie.
 *      4) Zwei Wahrheiten fuer den Punktwert (referral_settings.reward_xp
 *         vs. gamification_earn_rules.points) konnten auseinanderlaufen.
 *      Jetzt delegiert awardXp() an award('member_referral'). Damit
 *      greifen Perk-Multiplier, Campaign-Stacking, Level-Update,
 *      Notification und Achievement-Check automatisch mit.
 *      Der Punktwert kommt aus der Earn-Rule (eine Wahrheit).
 *      Ein globaler Fallback (webapp_id=0) existiert, award() liefert
 *      also fuer jeden Tenant ein Ergebnis.
 *      $xp bleibt in der Signatur, damit die Aufrufer unveraendert
 *      bleiben — der Wert wird bewusst nicht mehr verwendet.
 * v3: Recurring-Bonus — fixer Credit-Betrag pro Folge-Kauf, 12 Monate ab Erstkauf
 *     Bonus-Staffel nach Paketgröße (platform_settings: referral_recurring_*)
 * v2: Zwei-Ebenen-Referral, 6 Anti-Fraud-Checks
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateRewardService
{
    private Database $db;

    // Paketgrenzen für Recurring-Bonus (Kaufbetrag in EUR)
    private const TIERS = [
        ['max' => 10,  'key' => 'small'],
        ['max' => 30,  'key' => 'medium'],
        ['max' => 80,  'key' => 'large'],
        ['max' => 999, 'key' => 'xl'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wird nach jedem bestätigten Credit-Kauf aufgerufen.
     */
    public function processAfterPurchase(int $buyerUserId, int $webappId, float $purchaseAmount, string $buyerIp = ''): array
    {
        $buyer = $this->db->query(
            "SELECT id, referred_by_affiliate_id, email_verified_at, registration_ip FROM users WHERE id = ?",
            [$buyerUserId]
        );
        if (empty($buyer) || !$buyer[0]->referred_by_affiliate_id) {
            return ['rewarded' => false, 'reason' => 'not_referred'];
        }

        $affiliateId = (int) $buyer[0]->referred_by_affiliate_id;
        $buyerData   = $buyer[0];

        $affiliate = $this->db->query(
            "SELECT a.id, a.user_id, a.webapp_id FROM affiliates a WHERE a.id = ? AND a.status = 'active'",
            [$affiliateId]
        );
        if (empty($affiliate)) {
            return ['rewarded' => false, 'reason' => 'affiliate_inactive'];
        }

        $referrerUserId = (int) $affiliate[0]->user_id;
        $affWebappId    = $affiliate[0]->webapp_id ? (int) $affiliate[0]->webapp_id : null;

        // Wurde Erstkauf bereits belohnt?
        $firstReward = $this->db->query(
            "SELECT id, created_at FROM affiliate_rewards
             WHERE affiliate_id = ? AND referred_user_id = ? AND reward_type = 'first_purchase' AND status = 'granted'",
            [$affiliateId, $buyerUserId]
        );

        if (!empty($firstReward)) {
            // ── RECURRING: Folge-Kauf prüfen ──
            return $this->processRecurring(
                $affiliateId, $referrerUserId, $webappId, $affWebappId,
                $buyerUserId, $purchaseAmount, $firstReward[0]->created_at
            );
        }

        // ── ERST-KAUF Logik (unverändert) ──
        return $this->processFirstPurchase(
            $affiliateId, $referrerUserId, $webappId, $affWebappId,
            $buyerUserId, $purchaseAmount, $buyerData, $buyerIp
        );
    }

    // ═══════════════════════════════════════════════
    // ERST-KAUF
    // ═══════════════════════════════════════════════
    private function processFirstPurchase(
        int $affiliateId, int $referrerUserId, int $webappId, ?int $affWebappId,
        int $buyerUserId, float $purchaseAmount, object $buyerData, string $buyerIp
    ): array {
        $settings = $this->getRewardSettings($affWebappId, $webappId);
        if (!$settings['enabled'] || $settings['reward_credits'] <= 0) {
            return ['rewarded' => false, 'reason' => 'reward_disabled'];
        }

        $rewardCredits = $settings['reward_credits'];
        $fraudFlags = []; $fraudScore = 0;

        if (empty($buyerData->email_verified_at))           { $fraudFlags[] = 'email_not_verified';     $fraudScore += 3; }
        if ($buyerIp && $buyerData->registration_ip) {
            $click = $this->db->query("SELECT ip_address FROM affiliate_clicks WHERE affiliate_id = ? AND ip_address = ? LIMIT 1", [$affiliateId, $buyerIp]);
            if (!empty($click))                              { $fraudFlags[] = 'same_ip_as_referrer';     $fraudScore += 2; }
        }
        $todayCount = $this->db->query("SELECT COUNT(*) as cnt FROM affiliate_rewards WHERE affiliate_id = ? AND status = 'granted' AND created_at >= CURDATE()", [$affiliateId]);
        if (((int)($todayCount[0]->cnt ?? 0)) >= $settings['max_per_day']) { $fraudFlags[] = 'daily_limit_reached'; $fraudScore += 2; }
        if ($referrerUserId === $buyerUserId)                { $fraudFlags[] = 'self_referral';           $fraudScore += 5; }
        $noActivity = $this->db->query("SELECT COUNT(*) as cnt FROM users WHERE referred_by_affiliate_id = ? AND last_login_at IS NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$affiliateId]);
        if (((int)($noActivity[0]->cnt ?? 0)) >= 5)         { $fraudFlags[] = 'many_inactive_referrals'; $fraudScore += 2; }

        $ipMatch = in_array('same_ip_as_referrer', $fraudFlags) ? 1 : 0;
        $status  = $fraudScore >= 4 ? 'blocked' : ($fraudScore >= 2 ? 'pending_review' : 'granted');

        $this->db->query(
            "INSERT INTO affiliate_rewards (affiliate_id, webapp_id, referred_user_id, reward_type, credits_granted, purchase_amount, fraud_score, fraud_flags, ip_match, status)
             VALUES (?, ?, ?, 'first_purchase', ?, ?, ?, ?, ?, ?)",
            [$affiliateId, $webappId, $buyerUserId, $status === 'granted' ? $rewardCredits : 0, $purchaseAmount, $fraudScore, json_encode($fraudFlags), $ipMatch, $status]
        );

        if ($status !== 'granted') {
            return ['rewarded' => false, 'reason' => "fraud_{$status}", 'flags' => $fraudFlags, 'score' => $fraudScore];
        }

        $this->grantCredits($referrerUserId, $webappId, $rewardCredits, $buyerUserId, $affWebappId, 'referral_reward', 'Referral-Erstkauf');
        $this->db->query("UPDATE affiliates SET total_sales = total_sales + 1, credits_earned = credits_earned + ? WHERE id = ?", [$rewardCredits, $affiliateId]);
        if ($settings['reward_xp'] > 0) $this->awardXp($referrerUserId, $webappId, $settings['reward_xp']);

        return ['rewarded' => true, 'reason' => 'first_purchase', 'credits' => $rewardCredits, 'score' => $fraudScore];
    }

    // ═══════════════════════════════════════════════
    // RECURRING
    // ═══════════════════════════════════════════════
    private function processRecurring(
        int $affiliateId, int $referrerUserId, int $webappId, ?int $affWebappId,
        int $buyerUserId, float $purchaseAmount, string $firstPurchaseAt
    ): array {
        // 12-Monats-Fenster prüfen
        $months = (int) $this->getSetting('referral_recurring_months', '12');
        $cutoff = date('Y-m-d H:i:s', strtotime($firstPurchaseAt . " + {$months} months"));
        if (date('Y-m-d H:i:s') > $cutoff) {
            return ['rewarded' => false, 'reason' => 'recurring_expired'];
        }

        // Bonus nach Paketgröße bestimmen
        $bonusCredits = $this->getRecurringBonus($purchaseAmount);
        if ($bonusCredits <= 0) {
            return ['rewarded' => false, 'reason' => 'recurring_no_bonus'];
        }

        // Eintrag speichern (kein Fraud-Check bei Folge-Käufen)
        $this->db->query(
            "INSERT INTO affiliate_rewards (affiliate_id, webapp_id, referred_user_id, reward_type, credits_granted, purchase_amount, fraud_score, fraud_flags, ip_match, status)
             VALUES (?, ?, ?, 'recurring_purchase', ?, ?, 0, '[]', 0, 'granted')",
            [$affiliateId, $webappId, $buyerUserId, $bonusCredits, $purchaseAmount]
        );

        $this->grantCredits($referrerUserId, $webappId, $bonusCredits, $buyerUserId, $affWebappId, 'referral_recurring', 'Referral-Folgekauf');
        $this->db->query("UPDATE affiliates SET credits_earned = credits_earned + ? WHERE id = ?", [$bonusCredits, $affiliateId]);

        return ['rewarded' => true, 'reason' => 'recurring', 'credits' => $bonusCredits, 'expires' => $cutoff];
    }

    private function getRecurringBonus(float $amount): int
    {
        $key = 'small';
        foreach (self::TIERS as $tier) {
            if ($amount <= $tier['max']) { $key = $tier['key']; break; }
        }
        return (int) $this->getSetting("referral_recurring_{$key}", '0');
    }

    // ═══════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════
    private function getRewardSettings(?int $affWebappId, int $purchaseWebappId): array
    {
        $wid = $affWebappId ?: $purchaseWebappId;
        $rs  = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$wid]);
        if (!empty($rs)) {
            return ['enabled' => (bool)$rs[0]->enabled, 'reward_credits' => (int)$rs[0]->reward_credits, 'reward_xp' => (int)$rs[0]->reward_xp, 'max_per_day' => (int)$rs[0]->max_rewards_per_day, 'source' => 'admin'];
        }
        return ['enabled' => $this->getSetting('affiliate_credit_reward_active', '0') === '1', 'reward_credits' => (int)$this->getSetting('affiliate_credit_reward_purchase', '0'), 'reward_xp' => 50, 'max_per_day' => 5, 'source' => 'superadmin'];
    }

    private function grantCredits(int $referrerUserId, int $webappId, int $credits, int $referredUserId, ?int $affWebappId, string $txType, string $label): void
    {
        $user = $this->db->query("SELECT role FROM users WHERE id = ?", [$referrerUserId]);
        if (empty($user)) return;

        $isMember = in_array($user[0]->role, ['free', 'member']);

        if ($isMember) {
            $adminPool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if (((int)($adminPool[0]->balance ?? 0)) < $credits) { error_log("[Affiliate] Admin pool zu niedrig für {$credits} Cr, webapp {$webappId}"); return; }
            $this->db->query("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?", [$credits, $credits, $webappId]);
            $this->db->query("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?", [$referrerUserId, $webappId, $credits, $credits]);
            $newBal = $this->db->query("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$referrerUserId, $webappId]);
            $this->db->query("INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after) VALUES (?, ?, ?, ?, 'referral', ?, ?)", [$webappId, $referrerUserId, $txType, $credits, "{$label} (User #{$referredUserId})", (int)($newBal[0]->balance ?? $credits)]);
        } else {
            $this->db->query("UPDATE webapp_credits SET balance = balance + ? WHERE webapp_id = ?", [$credits, $webappId]);
            $newBal = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            $this->db->query("INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after) VALUES (?, ?, ?, ?, 'referral', ?, ?)", [$webappId, $referrerUserId, $txType, $credits, "{$label} (User #{$referredUserId})", (int)($newBal[0]->balance ?? $credits)]);
        }
    }

    /**
     * v3.1: Delegiert an GamificationService::award('member_referral').
     *
     * Vorher wurde direkt in gamification_points geschrieben — mit einer
     * nicht existierenden Spalte `source` und ohne `type`. Das warf eine
     * SQL-Exception und umging zusaetzlich den kompletten Perk-/Multiplier-
     * Mechanismus, wodurch der gekaufte 'referral_boost' wirkungslos war.
     *
     * Der Punktwert kommt jetzt aus gamification_earn_rules (action_key =
     * 'member_referral'), inkl. Tages-Limit, Perk-Multiplier, Campaign-
     * Stacking, Level-Update, In-App-Notification und Achievement-Check.
     *
     * @param int $xp Wird bewusst NICHT mehr verwendet (Punktwert kommt aus
     *                der Earn-Rule). Parameter bleibt fuer Aufruf-Kompatibilitaet.
     */
    private function awardXp(int $userId, int $webappId, int $xp): void
    {
        try {
            $result = (new GamificationService())->award($webappId, $userId, 'member_referral');
            if ($result === null) {
                // Keine aktive Earn-Rule oder Tages-Limit erreicht — kein Fehler,
                // aber protokollieren damit stille Nicht-Vergabe auffaellt.
                error_log("[Referral awardXp] Keine Punkte vergeben (Rule fehlt oder Limit erreicht) user={$userId} webapp={$webappId}");
            }
        } catch (\Throwable $e) {
            error_log("[Referral awardXp] " . $e->getMessage());
        }
    }

    private function getSetting(string $key, string $default = ''): string
    {
        $row = $this->db->query("SELECT value FROM platform_settings WHERE `key` = ?", [$key]);
        return $row[0]->value ?? $default;
    }
}

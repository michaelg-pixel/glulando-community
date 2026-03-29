<?php
/**
 * glulando — ReferralFraudService v1
 * 6 Anti-Fraud-Checks für Member-wirbt-Member Referral.
 *
 * Checks:
 * 1. Same IP (Werber vs Geworbener)
 * 2. Wegwerf-E-Mail-Domains
 * 3. Rate-Limit (max 3 Referrals/Stunde Burst)
 * 4. Aktivitäts-Pflicht (min. 1 echte Aktion)
 * 5. Self-Referral (Gmail+Alias, gleiche Basis-Mail)
 * 6. 24h Verzögerung mit pending_review
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ReferralFraudService
{
    private Database $db;

    private const DISPOSABLE_DOMAINS = [
        'tempmail.de','guerrillamail.com','guerrillamailblock.com','mailinator.com',
        'throwaway.email','yopmail.com','sharklasers.com','guerrillamail.info',
        'grr.la','guerrillamail.net','trashmail.com','trashmail.de','trashmail.net',
        'dispostable.com','maildrop.cc','mailnesia.com','mailcatch.com',
        'temp-mail.org','fakeinbox.com','tempail.com','burnermail.io',
        'minutemail.com','getairmail.com','mohmal.com','emailondeck.com',
        'tempr.email','discard.email','discardmail.com','10minutemail.com',
        'tempmailo.com','tempinbox.com','emailfake.com','crazymailing.com',
        'wegwerfmail.de','trash-mail.com','byom.de','spamgourmet.com',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wird aufgerufen wenn ein neuer Member via Referral-Link beitritt.
     * Erstellt Reward mit Status pending_review (24h Verzögerung).
     */
    public function processJoinReferral(int $referredUserId, int $affiliateId, int $webappId): array
    {
        $settings = $this->getSettings($webappId);
        if (!$settings['enabled']) {
            return ['rewarded' => false, 'reason' => 'referral_disabled'];
        }

        // Doppelte Belohnung verhindern
        $exists = $this->db->query(
            "SELECT id FROM affiliate_rewards WHERE affiliate_id = ? AND referred_user_id = ? AND webapp_id = ?",
            [$affiliateId, $referredUserId, $webappId]
        );
        if (!empty($exists)) {
            return ['rewarded' => false, 'reason' => 'already_rewarded'];
        }

        $affiliate = $this->db->query(
            "SELECT a.user_id, u.email as referrer_email, u.registration_ip as referrer_ip
             FROM affiliates a JOIN users u ON u.id = a.user_id
             WHERE a.id = ? AND a.status = 'active'", [$affiliateId]
        );
        if (empty($affiliate)) {
            return ['rewarded' => false, 'reason' => 'affiliate_inactive'];
        }

        $referred = $this->db->query(
            "SELECT email, registration_ip FROM users WHERE id = ?", [$referredUserId]
        );
        if (empty($referred)) {
            return ['rewarded' => false, 'reason' => 'user_not_found'];
        }

        $referrer = $affiliate[0];
        $newUser  = $referred[0];

        // ═══════ 6 FRAUD CHECKS ═══════
        $flags = [];
        $score = 0;

        // Check 1: Same IP
        if ($referrer->referrer_ip && $newUser->registration_ip
            && $referrer->referrer_ip === $newUser->registration_ip) {
            $flags[] = 'same_ip';
            $score += 3;
        }

        // Check 2: Wegwerf-E-Mail
        $emailDomain = strtolower(substr($newUser->email, strpos($newUser->email, '@') + 1));
        if (in_array($emailDomain, self::DISPOSABLE_DOMAINS)) {
            $flags[] = 'disposable_email';
            $score += 4;
        }

        // Check 3: Rate-Limit — max 3 Referrals pro Stunde
        $hourCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards
             WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$affiliateId]
        );
        if (((int)($hourCount[0]->cnt ?? 0)) >= 3) {
            $flags[] = 'burst_rate_limit';
            $score += 3;
        }

        // Check 3b: Tägliches Limit aus Settings
        $dayCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards
             WHERE affiliate_id = ? AND created_at >= CURDATE()",
            [$affiliateId]
        );
        if (((int)($dayCount[0]->cnt ?? 0)) >= $settings['max_per_day']) {
            $flags[] = 'daily_limit';
            $score += 2;
        }

        // Check 4: Aktivitäts-Pflicht — wird beim Cron geprüft (hier nur Flag vorbereiten)
        // Neuer User hat noch keine Aktivität → pending_review ist Pflicht

        // Check 5: Self-Referral — gleiche E-Mail-Basis
        if ($this->isSameEmailBasis($referrer->referrer_email, $newUser->email)) {
            $flags[] = 'self_referral_email';
            $score += 5;
        }
        // Gleiche User-ID (sollte nicht passieren, Sicherheitsnetz)
        if ((int)$referrer->user_id === $referredUserId) {
            $flags[] = 'self_referral_id';
            $score += 5;
        }

        // Check 6: 24h Verzögerung — Status ist IMMER pending_review
        // Nur bei score >= 4 sofort blockieren
        $ipMatch = in_array('same_ip', $flags) ? 1 : 0;
        $status  = $score >= 4 ? 'blocked' : 'pending_review';

        $this->db->query(
            "INSERT INTO affiliate_rewards
             (affiliate_id, webapp_id, referred_user_id, reward_type, credits_granted, fraud_score, fraud_flags, ip_match, status)
             VALUES (?, ?, ?, 'community_join', 0, ?, ?, ?, ?)",
            [$affiliateId, $webappId, $referredUserId, $score, json_encode($flags), $ipMatch, $status]
        );

        return [
            'rewarded' => false,
            'reason'   => $status === 'blocked' ? 'fraud_blocked' : 'pending_24h',
            'score'    => $score,
            'flags'    => $flags,
            'status'   => $status,
        ];
    }

    /**
     * CRON: Pending Rewards nach 24h prüfen + Aktivitäts-Check.
     * Aufrufen per minutely/hourly Cron.
     */
    public function cronProcessPending(): array
    {
        $pending = $this->db->query(
            "SELECT ar.id, ar.affiliate_id, ar.webapp_id, ar.referred_user_id,
                    ar.fraud_score, ar.fraud_flags
             FROM affiliate_rewards ar
             WHERE ar.status = 'pending_review'
               AND ar.reward_type = 'community_join'
               AND ar.created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)
             LIMIT 50"
        );

        $results = ['granted' => 0, 'blocked' => 0];

        foreach ($pending as $r) {
            $hasActivity = $this->checkMemberActivity((int)$r->referred_user_id, (int)$r->webapp_id);
            $flags = json_decode($r->fraud_flags ?: '[]', true);
            $score = (int)$r->fraud_score;

            if (!$hasActivity) {
                $flags[] = 'no_activity_24h';
                $score += 3;
            }

            if ($score >= 4 || !$hasActivity) {
                $this->db->query(
                    "UPDATE affiliate_rewards SET status = 'blocked', fraud_score = ?, fraud_flags = ? WHERE id = ?",
                    [$score, json_encode($flags), $r->id]
                );
                $results['blocked']++;
                continue;
            }

            // Reward vergeben
            $settings = $this->getSettings((int)$r->webapp_id);
            $credits  = $settings['reward_credits'];
            $xp       = $settings['reward_xp'];

            $this->db->query(
                "UPDATE affiliate_rewards SET status = 'granted', credits_granted = ?, fraud_score = ?, fraud_flags = ? WHERE id = ?",
                [$credits, $score, json_encode($flags), $r->id]
            );

            $this->grantReward((int)$r->affiliate_id, (int)$r->webapp_id, $credits, $xp, (int)$r->referred_user_id);
            $results['granted']++;
        }

        return $results;
    }

    /**
     * Check 4: Hat der geworbene Member mindestens 1 echte Aktion gemacht?
     */
    private function checkMemberActivity(int $userId, int $webappId): bool
    {
        // Post erstellt?
        $posts = $this->db->query(
            "SELECT id FROM posts WHERE user_id = ? AND webapp_id = ? LIMIT 1",
            [$userId, $webappId]
        );
        if (!empty($posts)) return true;

        // Kommentar geschrieben?
        $comments = $this->db->query(
            "SELECT c.id FROM comments c JOIN posts p ON p.id = c.post_id
             WHERE c.user_id = ? AND p.webapp_id = ? LIMIT 1",
            [$userId, $webappId]
        );
        if (!empty($comments)) return true;

        // KI-Coach Chat?
        $chats = $this->db->query(
            "SELECT id FROM coaching_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' LIMIT 1",
            [$userId, $webappId]
        );
        if (!empty($chats)) return true;

        // Kurs gestartet?
        $course = $this->db->query(
            "SELECT cp.id FROM course_progress cp JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? LIMIT 1",
            [$userId, $webappId]
        );
        if (!empty($course)) return true;

        // Like vergeben?
        $likes = $this->db->query(
            "SELECT l.id FROM likes l JOIN posts p ON p.id = l.post_id
             WHERE l.user_id = ? AND p.webapp_id = ? LIMIT 1",
            [$userId, $webappId]
        );
        if (!empty($likes)) return true;

        return false;
    }

    /**
     * Check 5: Gmail+Alias und gleiche E-Mail-Basis erkennen.
     * michael+1@gmail.com == michael+2@gmail.com == michael@gmail.com
     */
    private function isSameEmailBasis(string $email1, string $email2): bool
    {
        $norm1 = $this->normalizeEmail($email1);
        $norm2 = $this->normalizeEmail($email2);
        return $norm1 === $norm2;
    }

    private function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        [$local, $domain] = explode('@', $email, 2);

        // Gmail/Google: Punkte ignorieren + Plus-Alias entfernen
        if (in_array($domain, ['gmail.com', 'googlemail.com'])) {
            $local = str_replace('.', '', $local);
            $local = explode('+', $local, 2)[0];
            $domain = 'gmail.com';
        } else {
            // Andere Provider: nur Plus-Alias entfernen
            $local = explode('+', $local, 2)[0];
        }

        return $local . '@' . $domain;
    }

    private function grantReward(int $affiliateId, int $webappId, int $credits, int $xp, int $referredUserId): void
    {
        $affiliate = $this->db->query("SELECT user_id FROM affiliates WHERE id = ?", [$affiliateId]);
        if (empty($affiliate)) return;
        $referrerId = (int)$affiliate[0]->user_id;

        if ($credits > 0) {
            // Aus Admin-Pool abziehen
            $pool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if (((int)($pool[0]->balance ?? 0)) < $credits) {
                error_log("[ReferralFraud] Pool zu niedrig: webapp={$webappId}, nötig={$credits}");
                return;
            }
            $this->db->query("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?",
                [$credits, $credits, $webappId]);
            $this->db->query("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0)
                ON DUPLICATE KEY UPDATE balance = balance + ?", [$referrerId, $webappId, $credits, $credits]);
            $bal = $this->db->query("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$referrerId, $webappId]);
            $this->db->query("INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after)
                VALUES (?, ?, 'referral_join', ?, 'referral', ?, ?)",
                [$webappId, $referrerId, $credits, "Einladung angenommen (User #{$referredUserId})", (int)($bal[0]->balance ?? $credits)]);
        }

        if ($xp > 0) {
            $this->db->query("INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type) VALUES (?, ?, ?, 'earn', 'Freund eingeladen', 'referral')",
                [$referrerId, $webappId, $xp]);
        }

        $this->db->query("UPDATE affiliates SET total_sales = total_sales + 1, credits_earned = credits_earned + ? WHERE id = ?",
            [$credits, $affiliateId]);
    }

    private function getSettings(int $webappId): array
    {
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        if (!empty($rs)) {
            $s = $rs[0];
            return [
                'enabled' => (bool)$s->enabled,
                'reward_credits' => (int)$s->reward_credits,
                'reward_xp' => (int)$s->reward_xp,
                'max_per_day' => (int)$s->max_rewards_per_day,
            ];
        }
        return ['enabled' => false, 'reward_credits' => 0, 'reward_xp' => 0, 'max_per_day' => 5];
    }
}

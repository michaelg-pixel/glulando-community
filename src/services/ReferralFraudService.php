<?php
/**
 * glulando — ReferralFraudService v2.5
 * v2.5 26.07.2026 KRITISCHER BUGFIX: cronProcessPending() ist seit Einfuehrung
 *       bei JEDEM Lauf mit SQL-Error abgebrochen -> KEIN einziger Reward wurde
 *       je ausgezahlt oder geblockt (alle Eintraege seit 11.05.2026 hingen auf
 *       'pending_review'). Ursache: countMemberActivity()/countActiveDays()
 *       fragten `coaching_messages` mit den Spalten user_id / webapp_id / role
 *       ab. Die Tabelle hat diese Spalten NICHT (real: session_id, sender_id,
 *       is_ai_generated). Korrektur: JOIN auf coaching_sessions
 *       (s.webapp_id, m.sender_id, m.is_ai_generated = 0).
 *       Zusaetzlich:
 *       - Orphan-Guard: geloeschter Geworbener -> 'blocked' + Flag user_deleted
 *         (sonst bleiben Karteileichen dauerhaft als "In Pruefung" im Member-UI).
 *       - Row-Isolation: try/catch pro Datensatz, damit ein defekter Eintrag
 *         nicht mehr den gesamten Batch killt (genau das ist hier passiert).
 * v2.4: Kalibrierung Anti-Fraud. Zwei Schwellen statt einer:
 *       REVIEW_THRESHOLD (3) = ab hier auffaellig, aber 48h-Pruefung laeuft.
 *       BLOCK_THRESHOLD  (6) = harte Signale -> Sofort-Block.
 *       same_ip von 4 auf 3 gesenkt: geteilte IPs (Familie, WG, Firma,
 *       Mobilfunk-CGNAT) sind legitim und wurden bisher sofort geblockt,
 *       ohne Chance auf Rehabilitierung durch echte Aktivitaet.
 *       Neu: same_ip -> pending_review; der Geworbene muss echte Aktivitaet
 *       zeigen (>=2 Aktionen, >=2 aktive Tage), sonst blockt der Cron nach 48h
 *       (3 + insufficient_activity 3 = 6 >= BLOCK). Echte Selbstwerbung faellt
 *       weiterhin raus, weil Fake-Accounts diese Huerde nicht nehmen.
 *       Harte Signale unveraendert scharf: self_referral_email (5),
 *       self_referral_id (5), disposable_email (5) — je zusammen mit einem
 *       zweiten Flag sofort >= 6.
 * v2.3: Bugfix Doppelvergabe-Risiko: status='granted' wird VOR grantReward()
 *       gesetzt (mit credits_granted=0). Wenn grantReward crashed, wird der
 *       Eintrag nicht beim naechsten Cron erneut verarbeitet. credits_granted
 *       wird danach in zweitem UPDATE mit dem tatsaechlichen Wert gefuellt.
 * v2.2: XP-Vergabe via GamificationService::award() -> Multiplier greifen
 * v2.1: FIX countLoginDays (Multi-Source), FIX credits_earned trackt XP
 * v2: Nur XP-Punkte, verschärfte Anti-Fraud (9 Checks), 48h Delay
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

    private const MAJOR_EMAIL_DOMAINS = [
        'gmail.com','googlemail.com','yahoo.com','yahoo.de','outlook.com',
        'hotmail.com','hotmail.de','live.com','live.de','icloud.com',
        'gmx.de','gmx.net','gmx.at','gmx.ch','web.de','t-online.de',
        'freenet.de','posteo.de','protonmail.com','proton.me','aol.com',
        'mail.de','arcor.de','vodafone.de','1und1.de','bluewin.ch',
        'a1.net','chello.at','outlook.de','msn.com',
    ];

    /** Ab hier: auffaellig, aber 48h-Pruefung + Aktivitaetscheck entscheiden. */
    private const REVIEW_THRESHOLD = 3;

    /** Ab hier: harte Signale -> Sofort-Block, keine Rehabilitierung. */
    private const BLOCK_THRESHOLD = 6;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function processJoinReferral(int $referredUserId, int $affiliateId, int $webappId): array
    {
        $settings = $this->getSettings($webappId);
        if (!$settings['enabled']) {
            return ['rewarded' => false, 'reason' => 'referral_disabled'];
        }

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
        $flags = [];
        $score = 0;

        // v2.4: 4 -> 3. Geteilte IP allein blockt nicht mehr sofort,
        // sondern geht in die 48h-Pruefung (Aktivitaet entscheidet).
        if ($referrer->referrer_ip && $newUser->registration_ip
            && $referrer->referrer_ip === $newUser->registration_ip) {
            $flags[] = 'same_ip';
            $score += 3;
        }

        if (!in_array('same_ip', $flags)
            && $referrer->referrer_ip && $newUser->registration_ip
            && $this->sameSubnet($referrer->referrer_ip, $newUser->registration_ip)) {
            $flags[] = 'same_subnet';
            $score += 2;
        }

        $emailDomain = strtolower(substr($newUser->email, strpos($newUser->email, '@') + 1));
        if (in_array($emailDomain, self::DISPOSABLE_DOMAINS)) {
            $flags[] = 'disposable_email';
            $score += 5;
        }

        $hourCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$affiliateId]
        );
        if (((int)($hourCount[0]->cnt ?? 0)) >= 2) {
            $flags[] = 'burst_rate_limit';
            $score += 3;
        }
        $dayCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliate_rewards WHERE affiliate_id = ? AND created_at >= CURDATE()",
            [$affiliateId]
        );
        if (((int)($dayCount[0]->cnt ?? 0)) >= $settings['max_per_day']) {
            $flags[] = 'daily_limit';
            $score += 3;
        }

        if ($this->isSameEmailBasis($referrer->referrer_email, $newUser->email)) {
            $flags[] = 'self_referral_email';
            $score += 5;
        }
        if ((int)$referrer->user_id === $referredUserId) {
            $flags[] = 'self_referral_id';
            $score += 5;
        }

        if (!in_array($emailDomain, self::MAJOR_EMAIL_DOMAINS)) {
            $domainCount = $this->db->query(
                "SELECT COUNT(*) as cnt FROM affiliate_rewards ar JOIN users u ON u.id = ar.referred_user_id WHERE ar.affiliate_id = ? AND u.email LIKE ?",
                [$affiliateId, '%@' . $emailDomain]
            );
            if (((int)($domainCount[0]->cnt ?? 0)) >= 2) {
                $flags[] = 'email_domain_cluster';
                $score += 3;
            }
        }

        $ipMatch = in_array('same_ip', $flags) || in_array('same_subnet', $flags) ? 1 : 0;

        // v2.4: Nur noch harte Signale (>= BLOCK_THRESHOLD) blocken sofort.
        // Alles darunter geht in die 48h-Pruefung.
        $status  = $score >= self::BLOCK_THRESHOLD ? 'blocked' : 'pending_review';

        $this->db->query(
            "INSERT INTO affiliate_rewards (affiliate_id, webapp_id, referred_user_id, reward_type, credits_granted, fraud_score, fraud_flags, ip_match, status) VALUES (?, ?, ?, 'community_join', 0, ?, ?, ?, ?)",
            [$affiliateId, $webappId, $referredUserId, $score, json_encode($flags), $ipMatch, $status]
        );

        return ['rewarded' => false, 'reason' => $status === 'blocked' ? 'fraud_blocked' : 'pending_48h', 'score' => $score, 'flags' => $flags, 'status' => $status];
    }

    public function cronProcessPending(): array
    {
        // v2.5: LEFT JOIN users -> geloeschte Geworbene erkennbar (uid IS NULL)
        $pending = $this->db->query(
            "SELECT ar.id, ar.affiliate_id, ar.webapp_id, ar.referred_user_id,
                    ar.fraud_score, ar.fraud_flags, u.id AS uid
             FROM affiliate_rewards ar
             LEFT JOIN users u ON u.id = ar.referred_user_id
             WHERE ar.status = 'pending_review' AND ar.reward_type = 'community_join'
               AND ar.created_at <= DATE_SUB(NOW(), INTERVAL 48 HOUR)
             LIMIT 50"
        );

        $results = ['granted' => 0, 'blocked' => 0, 'errors' => 0];

        foreach ($pending as $r) {
            // v2.5: Row-Isolation — ein defekter Datensatz darf den Batch nicht stoppen
            try {
                $flags = json_decode($r->fraud_flags ?: '[]', true);
                if (!is_array($flags)) $flags = [];
                $score = (int)$r->fraud_score;

                // v2.5: Orphan — Geworbener existiert nicht mehr (Account geloescht)
                if (empty($r->uid)) {
                    $flags[] = 'user_deleted';
                    $this->db->query(
                        "UPDATE affiliate_rewards SET status = 'blocked', fraud_flags = ? WHERE id = ?",
                        [json_encode($flags), $r->id]
                    );
                    $results['blocked']++;
                    continue;
                }

                $activityCount = $this->countMemberActivity((int)$r->referred_user_id, (int)$r->webapp_id);
                if ($activityCount < 2) {
                    $flags[] = 'insufficient_activity';
                    $score += 3;
                }

                $activeDays = $this->countActiveDays((int)$r->referred_user_id, (int)$r->webapp_id);
                if ($activeDays < 2) {
                    $flags[] = 'single_day_only';
                    $score += 2;
                }

                // v2.4: Gegen BLOCK_THRESHOLD (6) pruefen, nicht mehr gegen 3.
                // same_ip (3) + insufficient_activity (3) = 6 -> blockiert.
                // same_ip (3) + echte Aktivitaet                = 3 -> gewaehrt.
                if ($score >= self::BLOCK_THRESHOLD) {
                    $this->db->query(
                        "UPDATE affiliate_rewards SET status = 'blocked', fraud_score = ?, fraud_flags = ? WHERE id = ?",
                        [$score, json_encode($flags), $r->id]
                    );
                    $results['blocked']++;
                    continue;
                }

                $settings = $this->getSettings((int)$r->webapp_id);
                $credits  = $settings['reward_credits'];

                // v2.3: Status ZUERST auf 'granted' setzen (idempotent), DANN auszahlen.
                // Falls grantReward() crashed -> bleibt status='granted' mit credits_granted=0,
                // wird beim naechsten Cron NICHT erneut verarbeitet (Schutz vor Doppelvergabe).
                $this->db->query(
                    "UPDATE affiliate_rewards SET status = 'granted', credits_granted = 0, fraud_score = ?, fraud_flags = ? WHERE id = ?",
                    [$score, json_encode($flags), $r->id]
                );

                $actualXp = $this->grantReward(
                    (int)$r->affiliate_id, (int)$r->webapp_id, $credits,
                    (int)$r->referred_user_id
                );

                if ($actualXp > 0) {
                    $this->db->query(
                        "UPDATE affiliate_rewards SET credits_granted = ? WHERE id = ?",
                        [$actualXp, $r->id]
                    );
                }
                $results['granted']++;
            } catch (\Throwable $e) {
                $results['errors']++;
                error_log("[Referral] reward #{$r->id} failed: " . $e->getMessage());
            }
        }

        return $results;
    }

    private function countMemberActivity(int $userId, int $webappId): int
    {
        $count = 0;
        $posts = $this->db->query("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        $count += min(2, (int)($posts[0]->cnt ?? 0));
        $comments = $this->db->query(
            "SELECT COUNT(*) as cnt FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.user_id = ? AND p.webapp_id = ?",
            [$userId, $webappId]
        );
        $count += min(2, (int)($comments[0]->cnt ?? 0));
        // v2.5 FIX: coaching_messages hat kein user_id/webapp_id/role.
        // Real: session_id -> coaching_sessions.webapp_id, sender_id, is_ai_generated
        $chats = $this->db->query(
            "SELECT COUNT(*) as cnt FROM coaching_messages m
             JOIN coaching_sessions s ON s.id = m.session_id
             WHERE m.sender_id = ? AND s.webapp_id = ? AND m.is_ai_generated = 0",
            [$userId, $webappId]
        );
        $count += min(1, (int)($chats[0]->cnt ?? 0));
        $course = $this->db->query(
            "SELECT COUNT(*) as cnt FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ? AND c.webapp_id = ?",
            [$userId, $webappId]
        );
        $count += min(1, (int)($course[0]->cnt ?? 0));
        return $count;
    }

    private function countActiveDays(int $userId, int $webappId): int
    {
        $days = [];
        $u = $this->db->query("SELECT created_at, last_login_at FROM users WHERE id = ?", [$userId]);
        if (!empty($u)) {
            if ($u[0]->created_at) $days[substr($u[0]->created_at, 0, 10)] = true;
            if ($u[0]->last_login_at) $days[substr($u[0]->last_login_at, 0, 10)] = true;
        }
        // v2.5 FIX: siehe countMemberActivity()
        $chats = $this->db->query(
            "SELECT DISTINCT DATE(m.created_at) as d FROM coaching_messages m
             JOIN coaching_sessions s ON s.id = m.session_id
             WHERE m.sender_id = ? AND s.webapp_id = ? AND m.is_ai_generated = 0
             ORDER BY d DESC LIMIT 7",
            [$userId, $webappId]
        );
        foreach ($chats as $c) { if ($c->d) $days[$c->d] = true; }
        $posts = $this->db->query(
            "SELECT DISTINCT DATE(created_at) as d FROM posts WHERE user_id = ? AND webapp_id = ? ORDER BY d DESC LIMIT 7",
            [$userId, $webappId]
        );
        foreach ($posts as $p) { if ($p->d) $days[$p->d] = true; }
        $comments = $this->db->query(
            "SELECT DISTINCT DATE(c.created_at) as d FROM comments c JOIN posts p ON p.id = c.post_id WHERE c.user_id = ? AND p.webapp_id = ? ORDER BY d DESC LIMIT 7",
            [$userId, $webappId]
        );
        foreach ($comments as $c) { if ($c->d) $days[$c->d] = true; }
        return count($days);
    }

    private function sameSubnet(string $ip1, string $ip2): bool
    {
        if (!filter_var($ip1, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || !filter_var($ip2, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }
        $p1 = explode('.', $ip1); $p2 = explode('.', $ip2);
        return $p1[0] === $p2[0] && $p1[1] === $p2[1] && $p1[2] === $p2[2];
    }

    private function isSameEmailBasis(string $email1, string $email2): bool
    {
        return $this->normalizeEmail($email1) === $this->normalizeEmail($email2);
    }

    private function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if (!str_contains($email, '@')) return $email;
        [$local, $domain] = explode('@', $email, 2);
        if (in_array($domain, ['gmail.com', 'googlemail.com'])) {
            $local = str_replace('.', '', $local);
            $local = explode('+', $local, 2)[0];
            $domain = 'gmail.com';
        } else {
            $local = explode('+', $local, 2)[0];
        }
        return $local . '@' . $domain;
    }

    /**
     * v2.2: Vergibt Credits + ruft GamificationService::award() fuer XP auf,
     * damit Boost-Multiplier (user_perks.referral_boost) greift.
     * Gibt die TATSAECHLICH vergebenen Punkte zurueck.
     */
    private function grantReward(int $affiliateId, int $webappId, int $credits, int $referredUserId): int
    {
        $affiliate = $this->db->query("SELECT user_id FROM affiliates WHERE id = ?", [$affiliateId]);
        if (empty($affiliate)) return 0;
        $referrerId = (int)$affiliate[0]->user_id;

        if ($credits > 0) {
            $pool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
            if (((int)($pool[0]->balance ?? 0)) < $credits) {
                error_log("[Referral] Pool zu niedrig: webapp={$webappId}, noetig={$credits}");
            } else {
                $this->db->query("UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ? WHERE webapp_id = ?", [$credits, $credits, $webappId]);
                $this->db->query("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?", [$referrerId, $webappId, $credits, $credits]);
                $bal = $this->db->query("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$referrerId, $webappId]);
                $this->db->query("INSERT INTO credit_transactions (webapp_id, user_id, type, amount, feature_key, description, balance_after) VALUES (?, ?, 'referral_join', ?, 'referral', ?, ?)",
                    [$webappId, $referrerId, $credits, "Einladung angenommen (User #{$referredUserId})", (int)($bal[0]->balance ?? $credits)]);
            }
        }

        $actualXp = 0;
        try {
            $svc = new GamificationService();
            $awardResult = $svc->award($webappId, $referrerId, 'member_referral', $referredUserId);
            $actualXp = (int)($awardResult['points'] ?? 0);
        } catch (\Throwable $e) {
            error_log("[Referral] award() failed: " . $e->getMessage());
            $settings = $this->getSettings($webappId);
            $fallbackXp = (int)$settings['reward_xp'];
            if ($fallbackXp > 0) {
                $this->db->query("INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type) VALUES (?, ?, ?, 'earn', 'Freund eingeladen', 'referral')",
                    [$referrerId, $webappId, $fallbackXp]);
                $actualXp = $fallbackXp;
            }
        }

        $totalReward = $credits + $actualXp;
        $this->db->query("UPDATE affiliates SET total_sales = total_sales + 1, credits_earned = credits_earned + ? WHERE id = ?", [$totalReward, $affiliateId]);
        return $actualXp;
    }

    private function getSettings(int $webappId): array
    {
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        if (!empty($rs)) {
            $s = $rs[0];
            return ['enabled' => (bool)$s->enabled, 'reward_credits' => (int)$s->reward_credits, 'reward_xp' => (int)$s->reward_xp, 'max_per_day' => (int)$s->max_rewards_per_day];
        }
        return ['enabled' => false, 'reward_credits' => 0, 'reward_xp' => 0, 'max_per_day' => 3];
    }
}

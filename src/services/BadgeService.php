<?php
/**
 * BadgeService.php
 * Prüft Bedingungen und vergibt Badges an Member.
 * Aufruf: BadgeService::check($userId, $tenantId)
 */
class BadgeService
{
    // Badge-Definitionen: key => [emoji, label, SQL-Bedingung]
    private static array $BADGES = [
        'streak_7'           => ['🔥', 'Streak 7',            'streak_days >= 7'],
        'course_starter'     => ['🎓', 'Kurs-Starter',        null], // extern getriggert
        'course_pro'         => ['🏆', 'Kurs-Profi',          null],
        'community_builder'  => ['👥', 'Community-Builder',   'referral_count >= 5'],
        'voice_community'    => ['💬', 'Stimme der Community','comment_count >= 50'],
        'top_contributor'    => ['👑', 'Top-Contributor',     'points_this_month >= 500'],
    ];

    /**
     * Haupteinstieg: alle Badges für einen User prüfen.
     * Gibt Array neu vergebener Badge-Keys zurück.
     */
    public static function check(int $userId, int $tenantId): array
    {
        $db = DB::getInstance();
        $awarded = [];

        // Bereits vergebene Badges laden
        $existing = $db->fetchColumn(
            "SELECT badge_key FROM member_badges WHERE user_id=? AND tenant_id=?",
            [$userId, $tenantId]
        );

        // User-Stats laden
        $stats = self::getStats($userId, $tenantId);

        foreach (self::$BADGES as $key => [$emoji, $label, $condition]) {
            if (in_array($key, $existing)) continue;
            if ($condition === null) continue; // extern getriggert via awardBadge()

            $earned = false;
            if ($key === 'streak_7' && ($stats['streak_days'] ?? 0) >= 7) {
                $earned = true;
            } elseif ($key === 'community_builder' && ($stats['referral_count'] ?? 0) >= 5) {
                $earned = true;
            } elseif ($key === 'voice_community' && ($stats['comment_count'] ?? 0) >= 50) {
                $earned = true;
            } elseif ($key === 'top_contributor' && ($stats['points_this_month'] ?? 0) >= 500) {
                $earned = true;
            }

            if ($earned) {
                self::awardBadge($userId, $tenantId, $key);
                $awarded[] = $key;
            }
        }

        return $awarded;
    }

    /**
     * Badge direkt vergeben (z.B. nach Kurs-Abschluss).
     */
    public static function awardBadge(int $userId, int $tenantId, string $key): bool
    {
        if (!isset(self::$BADGES[$key])) return false;

        $db = DB::getInstance();
        [$emoji, $label] = self::$BADGES[$key];

        // Doppelvergabe verhindern
        $exists = $db->fetchOne(
            "SELECT id FROM member_badges WHERE user_id=? AND tenant_id=? AND badge_key=?",
            [$userId, $tenantId, $key]
        );
        if ($exists) return false;

        // Eintrag
        $db->execute(
            "INSERT INTO member_badges (user_id, tenant_id, badge_key) VALUES (?,?,?)",
            [$userId, $tenantId, $key]
        );

        // user_gamification JSON aktualisieren
        $ug = $db->fetchOne(
            "SELECT badges_earned FROM user_gamification WHERE user_id=? AND webapp_id=?",
            [$userId, $tenantId]
        );
        $badges = json_decode($ug['badges_earned'] ?? '[]', true) ?: [];
        if (!in_array($key, $badges)) {
            $badges[] = $key;
            $db->execute(
                "UPDATE user_gamification SET badges_earned=? WHERE user_id=? AND webapp_id=?",
                [json_encode($badges), $userId, $tenantId]
            );
        }

        // In-App Notification für Toast
        $db->execute(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message)
             VALUES (?,?,'badge_unlock',?,?)",
            [
                $userId,
                $tenantId,
                $emoji . ' ' . $label . ' freigeschaltet!',
                'Gl\u{00fc}ckwunsch! Du hast das Abzeichen verdient. \u{1F31F}'
            ]
        );

        return true;
    }

    // --- Hilfsmethoden ---

    private static function getStats(int $userId, int $tenantId): array
    {
        $db = DB::getInstance();

        $ug = $db->fetchOne(
            "SELECT streak_days FROM user_gamification WHERE user_id=? AND webapp_id=?",
            [$userId, $tenantId]
        );

        $comments = $db->fetchOne(
            "SELECT COUNT(*) AS cnt FROM comments WHERE user_id=? AND webapp_id=?",
            [$userId, $tenantId]
        );

        $refs = $db->fetchOne(
            "SELECT COUNT(*) AS cnt FROM users WHERE referred_by_user_id=? AND webapp_id=?",
            [$userId, $tenantId]
        );

        // Punkte diesen Monat
        $pts = $db->fetchOne(
            "SELECT COALESCE(SUM(points),0) AS total FROM member_points
             WHERE user_id=? AND tenant_id=? AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')",
            [$userId, $tenantId]
        );

        return [
            'streak_days'       => (int)($ug['streak_days'] ?? 0),
            'comment_count'     => (int)($comments['cnt'] ?? 0),
            'referral_count'    => (int)($refs['cnt'] ?? 0),
            'points_this_month' => (int)($pts['total'] ?? 0),
        ];
    }
}

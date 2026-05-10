<?php
/**
 * glulando.de — GamificationService v1.4
 * v1.4: + User-Perk-Multiplier (perk_type='multiplier' / 'referral_boost' aus user_perks)
 *       wird in award() zusätzlich zur webapp-weiten points_multiplier-Kampagne ausgewertet.
 *       Damit greifen die Belohnungen "7 Tage doppelte Punkte" und "7 Tage Referral-Boost".
 *       Es gilt der höhere Faktor (Kampagne ODER User-Perk), keine Multiplikation.
 * v1.3: + points_multiplier Support (zeitlich begrenzte Doppelpunkte-Kampagnen)
 *       Award multipliziert Basispunkte wenn multiplier_expires_at in der Zukunft liegt.
 * v1.2: Fix — Punkte-Notification: Unicode-Escape \u{00FC} (für) wurde in Single-Quote-String literal gespeichert.
 *       Lösung: Double-Quote-String, sodass PHP "für" korrekt interpretiert.
 * v1.1: + In-App Notification beim Punkte-Gewinn (korrekte Schreibweise "Punkte")
 *       + Achievement-Auto-Check via AchievementService nach award()
 *       + award() returns mit 'achievements'-Array für Frontend-Toast
 * v1.0: Automatische Punktevergabe, Streak-Tracking, Level-Berechnung
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class GamificationService
{
    private Database $db;

    private const LEVELS = [
        1 => ['name' => 'Einsteiger',             'min' => 0],
        2 => ['name' => 'Content Creator',        'min' => 500],
        3 => ['name' => 'Digitaler Unternehmer',  'min' => 1500],
        4 => ['name' => 'Online-Profi',           'min' => 4000],
        5 => ['name' => 'Business-Veteran',       'min' => 10000],
    ];

    private const STREAK_BONUSES = [
        7  => 50,
        30 => 200,
        90 => 500,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Punkte für eine Aktion vergeben (mit Checks)
     * Returns: ['points'=>int, 'label'=>str, 'icon'=>str, 'achievements'=>array, 'level_up'=>bool, 'multiplier'=>float]
     */
    public function award(int $webappId, int $userId, string $actionKey, ?int $refId = null): ?array
    {
        // Earn Rule laden (webapp-spezifisch oder global fallback)
        $rule = $this->db->queryOne(
            "SELECT * FROM gamification_earn_rules
             WHERE action_key = ? AND (webapp_id = ? OR webapp_id = 0) AND status = 'active'
             ORDER BY webapp_id DESC LIMIT 1",
            [$actionKey, $webappId]
        );
        if (!$rule) return null;

        // Einmalig-Check
        if ($rule->is_once) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ? AND reference_type = ?",
                [$userId, $webappId, $actionKey]
            );
            if ($exists) return null;
        }

        // Tages-Limit prüfen
        if ($rule->max_per_day) {
            $today = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ? AND reference_type = ? AND DATE(created_at) = CURDATE()",
                [$userId, $webappId, $actionKey]
            );
            if ((int)$today->c >= $rule->max_per_day) return null;
        }

        // Punkte-Multiplikator (Doppelpunkte-Kampagne, webapp-weit)
        $multiplier = 1.0;
        $multiplierActive = false;
        $multiplierSource = null;
        if (!empty($rule->points_multiplier) && (float)$rule->points_multiplier > 1.0) {
            $expiresAt = $rule->multiplier_expires_at ?? null;
            if ($expiresAt === null || strtotime($expiresAt) > time()) {
                $multiplier = (float)$rule->points_multiplier;
                $multiplierActive = true;
                $multiplierSource = 'campaign';
            }
        }

        // v1.4: User-spezifische Perks (multiplier global + referral_boost nur bei member_referral)
        $perkTypes = ['multiplier'];
        if ($actionKey === 'member_referral') $perkTypes[] = 'referral_boost';
        $ph = implode(',', array_fill(0, count($perkTypes), '?'));
        $perk = $this->db->queryOne(
            "SELECT perk_type, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type IN ($ph)
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1",
            array_merge([$userId, $webappId], $perkTypes)
        );
        if ($perk) {
            $meta = is_string($perk->meta) ? (json_decode($perk->meta, true) ?: []) : ($perk->meta ?: []);
            $userFactor = (float)($meta['factor'] ?? 2.0);
            if ($userFactor > $multiplier) {
                $multiplier = $userFactor;
                $multiplierActive = true;
                $multiplierSource = $perk->perk_type;
            }
        }

        $basePoints = (int)$rule->points;
        $actualPoints = (int)round($basePoints * $multiplier);

        // Label mit Bonus-Hinweis wenn Multiplier aktiv
        $displayLabel = $rule->label;
        if ($multiplierActive && $multiplier >= 2.0) {
            $displayLabel = $rule->label . " \u{00D7}" . number_format($multiplier, 0) . " Bonus";
        }

        // Level vor Vergabe (für Level-Up-Detection)
        $oldLevel = $this->getCurrentLevel($webappId, $userId);

        // Punkte vergeben (mit Multiplikator)
        $this->db->insert(
            "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'earn', ?, ?, ?)",
            [$webappId, $userId, $actualPoints, $displayLabel, $actionKey, $refId]
        );

        // Streak + Level aktualisieren
        $this->updateStreak($webappId, $userId);
        $this->updateLevel($webappId, $userId);

        $newLevel = $this->getCurrentLevel($webappId, $userId);
        $levelUp = $newLevel > $oldLevel;

        // In-App Notification
        $this->createPointsNotification($webappId, $userId, $actualPoints, $displayLabel, (string)$rule->icon);

        // Level-Up Notification + Push
        if ($levelUp) {
            $this->notifyLevelUp($webappId, $userId, $newLevel);
        }

        // Achievement-Check (Auto-Badges)
        $achievements = [];
        try {
            $achievements = (new AchievementService())->checkAfterAward($webappId, $userId, $actionKey);
        } catch (\Throwable $e) {
            error_log("Achievement check failed: " . $e->getMessage());
        }

        return [
            'points'             => $actualPoints,
            'base_points'        => $basePoints,
            'multiplier'         => $multiplier,
            'multiplier_source'  => $multiplierSource,
            'label'              => $displayLabel,
            'icon'               => $rule->icon,
            'achievements'       => $achievements,
            'level_up'           => $levelUp,
            'new_level'          => $newLevel,
        ];
    }

    /**
     * In-App Notification beim Punktegewinn
     */
    private function createPointsNotification(int $webappId, int $userId, int $points, string $label, string $icon): void
    {
        try {
            $title   = $icon . ' +' . $points . ' Punkte';
            $message = "Du hast {$points} Punkte erhalten f\u{00FC}r: {$label}";
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'gamification_points', ?, ?, '/rewards')",
                [$userId, $webappId, $title, $message]
            );
        } catch (\Throwable $e) {
            error_log("createPointsNotification Error: " . $e->getMessage());
        }
    }

    /**
     * Level-Up Notification + Push (Milestone)
     */
    private function notifyLevelUp(int $webappId, int $userId, int $newLevel): void
    {
        $levelName = self::LEVELS[$newLevel]['name'] ?? 'Level ' . $newLevel;
        try {
            $title   = "\u{1F389} Level " . $newLevel . " erreicht!";
            $message = "Gl\u{00FC}ckwunsch! Du bist jetzt: " . $levelName;
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'level_up', ?, ?, '/rewards')",
                [$userId, $webappId, $title, $message]
            );

            try {
                $push = new PushService();
                $push->sendToUser($userId, $webappId, [
                    'title' => $title,
                    'body'  => $message,
                    'data'  => ['url' => '/rewards'],
                ], 'admin_pushes');
            } catch (\Throwable $e) {
                error_log("LevelUp Push Error: " . $e->getMessage());
            }
        } catch (\Throwable $e) {
            error_log("notifyLevelUp Error: " . $e->getMessage());
        }
    }

    private function getCurrentLevel(int $webappId, int $userId): int
    {
        $row = $this->db->queryOne(
            "SELECT level FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->level ?? 1);
    }

    /**
     * Streak aktualisieren
     */
    public function updateStreak(int $webappId, int $userId): void
    {
        $row = $this->db->queryOne(
            "SELECT * FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $today = date('Y-m-d');

        if (!$row) {
            $this->db->insert(
                "INSERT INTO user_gamification (user_id, webapp_id, streak_days, streak_best, last_activity_date)
                 VALUES (?, ?, 1, 1, ?)",
                [$userId, $webappId, $today]
            );
            return;
        }

        if ($row->last_activity_date === $today) return;

        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $newStreak = ($row->last_activity_date === $yesterday) ? $row->streak_days + 1 : 1;
        $best = max($newStreak, $row->streak_best);

        $this->db->execute(
            "UPDATE user_gamification SET streak_days = ?, streak_best = ?, last_activity_date = ? WHERE user_id = ? AND webapp_id = ?",
            [$newStreak, $best, $today, $userId, $webappId]
        );

        // Streak-Bonus vergeben
        foreach (self::STREAK_BONUSES as $days => $bonus) {
            if ($newStreak === $days) {
                $label = "\u{1F525} {$days}-Tage-Streak Bonus!";
                $exists = $this->db->queryOne(
                    "SELECT id FROM gamification_points WHERE user_id = ? AND webapp_id = ? AND reason = ? AND DATE(created_at) = CURDATE()",
                    [$userId, $webappId, $label]
                );
                if (!$exists) {
                    $this->db->insert(
                        "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type)
                         VALUES (?, ?, ?, 'earn', ?, 'streak')",
                        [$webappId, $userId, $bonus, $label]
                    );
                }
            }
        }
    }

    /**
     * Level berechnen und aktualisieren
     */
    public function updateLevel(int $webappId, int $userId): void
    {
        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $total = (int)$bal->total;
        $level = 1; $name = 'Einsteiger';

        foreach (self::LEVELS as $lv => $info) {
            if ($total >= $info['min']) { $level = $lv; $name = $info['name']; }
        }

        $this->db->execute(
            "INSERT INTO user_gamification (user_id, webapp_id, xp_total, level, level_name)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE xp_total = ?, level = ?, level_name = ?",
            [$userId, $webappId, $total, $level, $name, $total, $level, $name]
        );
    }

    /**
     * Member-Profil laden (Balance, Level, Streak)
     */
    public function getProfile(int $webappId, int $userId): array
    {
        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $gam = $this->db->queryOne(
            "SELECT * FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );

        $total = (int)$bal->total;
        $level = $gam ? (int)$gam->level : 1;
        $nextMin = self::LEVELS[$level + 1]['min'] ?? self::LEVELS[$level]['min'];

        // Aktive Kampagne prüfen (für Frontend-Hinweis)
        $campaign = $this->db->queryOne(
            "SELECT MAX(points_multiplier) as max_mult, MIN(multiplier_expires_at) as expires
             FROM gamification_earn_rules
             WHERE webapp_id = ? AND status = 'active' AND points_multiplier > 1.0
               AND (multiplier_expires_at IS NULL OR multiplier_expires_at > NOW())",
            [$webappId]
        );
        $activeCampaign = null;
        if ($campaign && (float)($campaign->max_mult ?? 1.0) > 1.0) {
            $activeCampaign = [
                'multiplier'  => (float)$campaign->max_mult,
                'expires_at'  => $campaign->expires,
            ];
        }

        // v1.4: Aktiver User-Perk-Multiplier (für Frontend-Hinweis)
        $userPerk = $this->db->queryOne(
            "SELECT perk_type, meta, expires_at FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type IN ('multiplier','referral_boost')
               AND consumed_at IS NULL AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC LIMIT 1",
            [$userId, $webappId]
        );
        $activeUserBoost = null;
        if ($userPerk) {
            $meta = is_string($userPerk->meta) ? (json_decode($userPerk->meta, true) ?: []) : ($userPerk->meta ?: []);
            $activeUserBoost = [
                'type'        => $userPerk->perk_type,
                'factor'      => (float)($meta['factor'] ?? 2.0),
                'expires_at'  => $userPerk->expires_at,
            ];
        }

        return [
            'balance'           => $total,
            'level'             => $level,
            'level_name'        => $gam->level_name ?? 'Einsteiger',
            'next_level_at'     => $nextMin,
            'streak_days'       => (int)($gam->streak_days ?? 0),
            'streak_best'       => (int)($gam->streak_best ?? 0),
            'active_campaign'   => $activeCampaign,
            'active_user_boost' => $activeUserBoost,
        ];
    }

    /**
     * Leaderboard (Top N)
     */
    public function getLeaderboard(int $webappId, int $limit = 20): array
    {
        return $this->db->query(
            "SELECT ug.user_id, u.name, u.avatar_url, ug.xp_total, ug.level, ug.level_name, ug.streak_days
             FROM user_gamification ug
             JOIN users u ON u.id = ug.user_id
             WHERE ug.webapp_id = ? AND ug.xp_total > 0
             ORDER BY ug.xp_total DESC LIMIT ?",
            [$webappId, $limit]
        );
    }

    /**
     * Earn Rules für WebApp laden (mit global-Fallback)
     */
    public function getEarnRules(int $webappId): array
    {
        $custom = $this->db->query(
            "SELECT * FROM gamification_earn_rules WHERE webapp_id = ? AND status = 'active' ORDER BY sort_order",
            [$webappId]
        );
        if (count($custom) > 0) return $custom;

        return $this->db->query(
            "SELECT * FROM gamification_earn_rules WHERE webapp_id = 0 AND status = 'active' ORDER BY sort_order"
        );
    }

    /**
     * Standard-Earn-Rules für eine WebApp kopieren
     */
    public function seedEarnRules(int $webappId): int
    {
        $globals = $this->db->query("SELECT * FROM gamification_earn_rules WHERE webapp_id = 0");
        $count = 0;
        foreach ($globals as $g) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_earn_rules WHERE webapp_id = ? AND action_key = ?",
                [$webappId, $g->action_key]
            );
            if ($exists) continue;
            $this->db->insert(
                "INSERT INTO gamification_earn_rules (webapp_id, action_key, label, icon, points, category, max_per_day, is_once, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $g->action_key, $g->label, $g->icon, $g->points, $g->category, $g->max_per_day, $g->is_once, $g->sort_order]
            );
            $count++;
        }
        return $count;
    }
}

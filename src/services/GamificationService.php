<?php
/**
 * glulando.de — GamificationService v1.0
 * Automatische Punktevergabe, Streak-Tracking, Level-Berechnung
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
                 WHERE user_id = ? AND webapp_id = ? AND reason LIKE ?",
                [$userId, $webappId, '%' . $rule->label . '%']
            );
            if ($exists) return null;
        }

        // Tages-Limit prüfen
        if ($rule->max_per_day) {
            $today = $this->db->queryOne(
                "SELECT COUNT(*) as c FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ? AND reason LIKE ? AND DATE(created_at) = CURDATE()",
                [$userId, $webappId, '%' . $rule->label . '%']
            );
            if ((int)$today->c >= $rule->max_per_day) return null;
        }

        // Punkte vergeben
        $this->db->insert(
            "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'earn', ?, ?, ?)",
            [$webappId, $userId, $rule->points, $rule->label, $actionKey, $refId]
        );

        // Streak + Level aktualisieren
        $this->updateStreak($webappId, $userId);
        $this->updateLevel($webappId, $userId);

        return ['points' => (int)$rule->points, 'label' => $rule->label, 'icon' => $rule->icon];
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

        if ($row->last_activity_date === $today) return; // Schon heute aktiv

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
                $label = "\xF0\x9F\x94\xA5 {$days}-Tage-Streak Bonus!";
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

        return [
            'balance'       => $total,
            'level'         => $level,
            'level_name'    => $gam->level_name ?? 'Einsteiger',
            'next_level_at' => $nextMin,
            'streak_days'   => (int)($gam->streak_days ?? 0),
            'streak_best'   => (int)($gam->streak_best ?? 0),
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

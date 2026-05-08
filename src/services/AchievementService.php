<?php
/**
 * glulando.de — AchievementService v1.1
 * v1.1: Bug-Fix: atomares INSERT IGNORE (verhindert doppelte Notifications/Pushes
 *       bei Race Conditions zwischen Check und Insert). Notification + Push nur
 *       wenn Achievement WIRKLICH neu vergeben wurde (rowCount > 0).
 * v1.0: Automatische Badge-Vergabe basierend auf Aktionen, Streaks, Level, Punkten.
 *
 * Wird vom GamificationService::award() nach jeder Punkte-Vergabe aufgerufen.
 *
 * Bestehende achievement_keys (DB):
 *   first_post, first_comment, chat_starter, commentator, social_butterfly, bookworm
 * Neue achievement_keys:
 *   streak_3, streak_7, streak_30, level_2, level_3, level_4,
 *   points_500, points_1000, helpful, referral_first
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class AchievementService
{
    private Database $db;

    /** Achievement-Definitionen (key => [title, icon, type, threshold, action_key?]) */
    private const DEFS = [
        'first_post'       => ['title' => 'Erster Post',           'icon' => "\u{1F4DD}",        'type' => 'action_count', 'threshold' => 1,  'action' => 'community_post'],
        'first_comment'    => ['title' => 'Erster Kommentar',       'icon' => "\u{1F4AC}",        'type' => 'action_count', 'threshold' => 1,  'action' => 'community_comment'],
        'chat_starter'     => ['title' => 'Coach-Talk gestartet',   'icon' => "\u{1F916}",        'type' => 'action_count', 'threshold' => 1,  'action' => 'ai_coach_chat'],
        'commentator'      => ['title' => 'Aktiver Schreiber',      'icon' => "\u{270D}\u{FE0F}", 'type' => 'action_count', 'threshold' => 25, 'action' => 'community_comment'],
        'social_butterfly' => ['title' => 'Community-Star',         'icon' => "\u{1F98B}",        'type' => 'action_count', 'threshold' => 10, 'action' => 'community_post'],
        'bookworm'         => ['title' => 'Lerneifer',              'icon' => "\u{1F4DA}",        'type' => 'action_count', 'threshold' => 10, 'action' => 'video_complete'],
        'streak_3'         => ['title' => '3-Tage-Streak',          'icon' => "\u{1F525}",        'type' => 'streak',       'threshold' => 3],
        'streak_7'         => ['title' => 'Wochenkrieger',          'icon' => "\u{1F525}",        'type' => 'streak',       'threshold' => 7],
        'streak_30'        => ['title' => 'Disziplin-K\u{00F6}nig', 'icon' => "\u{1F451}",        'type' => 'streak',       'threshold' => 30],
        'level_2'          => ['title' => 'Content Creator',        'icon' => "\u{2B50}",         'type' => 'level',        'threshold' => 2],
        'level_3'          => ['title' => 'Digitaler Unternehmer',  'icon' => "\u{1F31F}",        'type' => 'level',        'threshold' => 3],
        'level_4'          => ['title' => 'Online-Profi',           'icon' => "\u{1F3C5}",        'type' => 'level',        'threshold' => 4],
        'points_500'       => ['title' => '500 Punkte',             'icon' => "\u{1F48E}",        'type' => 'points',       'threshold' => 500],
        'points_1000'      => ['title' => '1.000 Punkte',           'icon' => "\u{1F4B0}",        'type' => 'points',       'threshold' => 1000],
        'referral_first'   => ['title' => 'Erste Empfehlung',       'icon' => "\u{1F517}",        'type' => 'action_count', 'threshold' => 1,  'action' => 'member_referral'],
        'helpful'          => ['title' => 'Hilfreiche Antwort',     'icon' => "\u{2B50}",         'type' => 'action_count', 'threshold' => 1,  'action' => 'helpful_answer'],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Prüft alle relevanten Achievements nach einer Punkte-Vergabe.
     * Vergibt neue Badges atomar (INSERT IGNORE) + erstellt Notifications NUR bei echtem Insert.
     * Returns: Liste der NEU vergebenen Achievements (für Toast/Push).
     */
    public function checkAfterAward(int $webappId, int $userId, string $actionKey): array
    {
        $newlyUnlocked = [];

        // Bereits vergebene Keys laden (für Vor-Filter, spart unnötige Inserts)
        $owned = $this->db->query(
            "SELECT achievement_key FROM member_achievements WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $ownedKeys = array_map(fn($r) => $r->achievement_key, $owned);

        foreach (self::DEFS as $key => $def) {
            if (in_array($key, $ownedKeys, true)) continue;

            $unlocked = false;
            switch ($def['type']) {
                case 'action_count':
                    if (!isset($def['action'])) break;
                    $unlocked = $this->countAction($webappId, $userId, $def['action']) >= $def['threshold'];
                    break;
                case 'streak':
                    $unlocked = $this->getStreak($webappId, $userId) >= $def['threshold'];
                    break;
                case 'level':
                    $unlocked = $this->getLevel($webappId, $userId) >= $def['threshold'];
                    break;
                case 'points':
                    $unlocked = $this->getPoints($webappId, $userId) >= $def['threshold'];
                    break;
            }

            if ($unlocked) {
                $wasNew = $this->unlock($webappId, $userId, $key, $def);
                if ($wasNew) {
                    $newlyUnlocked[] = ['key' => $key, 'title' => $def['title'], 'icon' => $def['icon']];
                }
            }
        }

        return $newlyUnlocked;
    }

    /**
     * Achievement atomar freischalten (INSERT IGNORE).
     * Returns true wenn Achievement WIRKLICH neu war (rowCount > 0),
     * false wenn bereits durch Race Condition vergeben.
     */
    private function unlock(int $webappId, int $userId, string $key, array $def): bool
    {
        try {
            // Atomarer Insert — UNIQUE-Constraint uq_ach (user_id, webapp_id, achievement_key)
            $affected = $this->db->execute(
                "INSERT IGNORE INTO member_achievements (user_id, webapp_id, achievement_key, title, icon, notified)
                 VALUES (?, ?, ?, ?, ?, 0)",
                [$userId, $webappId, $key, $def['title'], $def['icon']]
            );

            // Race Condition: anderer Request war schneller — keine Doppel-Notification
            if ($affected === 0) return false;

            // In-App Notification
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
                 VALUES (?, ?, 'achievement', ?, ?, '/dashboard')",
                [
                    $userId,
                    $webappId,
                    $def['icon'] . ' Neues Abzeichen: ' . $def['title'],
                    "Du hast das Abzeichen \"{$def['title']}\" freigeschaltet. Weiter so!"
                ]
            );

            // Push nur bei "großen" Milestones (Streak ≥ 7, Level ≥ 2, Punkte ≥ 500)
            if ($this->isMilestone($def)) {
                try {
                    $push = new \Glulando\Services\PushService();
                    $push->sendToUser($userId, $webappId, [
                        'title' => $def['icon'] . ' Abzeichen freigeschaltet!',
                        'body'  => 'Du hast "' . $def['title'] . '" verdient. Schau in dein Profil!',
                        'data'  => ['url' => '/dashboard'],
                    ], 'admin_pushes');
                } catch (\Throwable $e) {
                    error_log("Achievement Push Error: " . $e->getMessage());
                }
            }

            return true;
        } catch (\Throwable $e) {
            error_log("AchievementService::unlock [{$key}] Error: " . $e->getMessage());
            return false;
        }
    }

    private function isMilestone(array $def): bool
    {
        if ($def['type'] === 'streak'  && $def['threshold'] >= 7)   return true;
        if ($def['type'] === 'level'   && $def['threshold'] >= 2)   return true;
        if ($def['type'] === 'points'  && $def['threshold'] >= 500) return true;
        return false;
    }

    private function countAction(int $webappId, int $userId, string $actionKey): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as c FROM gamification_points
             WHERE user_id = ? AND webapp_id = ? AND reference_type = ? AND type = 'earn'",
            [$userId, $webappId, $actionKey]
        );
        return (int)($row->c ?? 0);
    }

    private function getStreak(int $webappId, int $userId): int
    {
        $row = $this->db->queryOne(
            "SELECT streak_days FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->streak_days ?? 0);
    }

    private function getLevel(int $webappId, int $userId): int
    {
        $row = $this->db->queryOne(
            "SELECT level FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->level ?? 1);
    }

    private function getPoints(int $webappId, int $userId): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->total ?? 0);
    }
}

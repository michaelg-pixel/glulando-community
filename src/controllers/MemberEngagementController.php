<?php
/**
 * glulando — Member Engagement Controller v1.2
 * v1.2 (23.07.2026): FIX Achievement-Icons + Titel-Kollision.
 *      1) Icons waren HTML-Entities ('&#129419;') und wurden im Frontend als
 *         Text ausgegeben ("&#129419; 6" statt Emoji). Zusaetzlich ist
 *         member_achievements.icon varchar(16) -> laengere Entities wurden
 *         abgeschnitten ('&#9997;&#6') und waren unrettbar kaputt.
 *         Jetzt echte UTF-8 Emojis via \u{...} in Double-Quotes.
 *      2) Titel + Schwellen an AchievementService::DEFS angeglichen. Vorher
 *         schrieben beide Systeme denselben achievement_key mit
 *         verschiedenen Bezeichnungen ('Erster Post' vs 'Erster Beitrag',
 *         'Community-Star' vs '10 Beitraege') -> inkonsistente Anzeige.
 *      3) 'bookworm' hier zu 'bookmark_collector' umbenannt: der Key war im
 *         AchievementService mit anderer Bedeutung belegt (Lerneifer,
 *         10 Videos) als hier (5 Lesezeichen). Kollision aufgeloest,
 *         bevor sie auftritt (bookworm wurde hier nie vergeben).
 * v1.1: sessions.created_at → last_activity (Unix Timestamp)
 * Achievements, Weekly Report, Goals, Buddy Matching, Tour Status
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberEngagementController
{
    private Database $db;

    /**
     * v1.2: Icons als echte UTF-8 Emojis, Titel/Schwellen synchron zu
     * AchievementService::DEFS. Keys die es NUR hier gibt
     * (credit_buyer, power_chatter, bookmark_collector, course_starter,
     * course_complete) bleiben erhalten — sie ergaenzen das andere System.
     */
    private const ACHIEVEMENT_DEFS = [
        'first_post'         => ['icon' => "\u{1F4DD}",        'title' => 'Erster Post',           'check' => 'posts',             'threshold' => 1],
        'social_butterfly'   => ['icon' => "\u{1F98B}",        'title' => 'Community-Star',        'check' => 'posts',             'threshold' => 10],
        'first_comment'      => ['icon' => "\u{1F4AC}",        'title' => 'Erster Kommentar',      'check' => 'comments',          'threshold' => 1],
        'commentator'        => ['icon' => "\u{270D}\u{FE0F}", 'title' => 'Aktiver Schreiber',     'check' => 'comments',          'threshold' => 25],
        'course_starter'     => ['icon' => "\u{1F4DA}",        'title' => 'Erster Kurs gestartet', 'check' => 'courses_started',   'threshold' => 1],
        'course_complete'    => ['icon' => "\u{1F393}",        'title' => 'Kurs abgeschlossen',    'check' => 'courses_completed', 'threshold' => 1],
        'credit_buyer'       => ['icon' => "\u{1F48E}",        'title' => 'Erste Credits gekauft', 'check' => 'credit_purchases',  'threshold' => 1],
        'streak_3'           => ['icon' => "\u{1F525}",        'title' => '3-Tage-Streak',         'check' => 'login_streak',      'threshold' => 3],
        'streak_7'           => ['icon' => "\u{1F525}",        'title' => 'Wochenkrieger',         'check' => 'login_streak',      'threshold' => 7],
        'chat_starter'       => ['icon' => "\u{1F916}",        'title' => 'Coach-Talk gestartet',  'check' => 'chats',             'threshold' => 1],
        'power_chatter'      => ['icon' => "\u{1F4AA}",        'title' => '50 KI-Chats',           'check' => 'chats',             'threshold' => 50],
        'bookmark_collector' => ['icon' => "\u{1F516}",        'title' => '5 Lesezeichen',         'check' => 'bookmarks',         'threshold' => 5],
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /engagement/achievements */
    public function achievements(): void
    {
        [$user, $wid] = $this->ctx();
        $this->checkAndUnlock($user->sub, $wid);

        $unlocked = $this->db->query(
            "SELECT achievement_key, title, icon, unlocked_at, notified FROM member_achievements WHERE user_id = ? AND webapp_id = ? ORDER BY unlocked_at DESC",
            [$user->sub, $wid]
        );
        $unlockedKeys = array_column($unlocked, 'achievement_key');

        $newOnes = array_filter($unlocked, fn($a) => !$a->notified);
        if (!empty($newOnes)) {
            $this->db->execute("UPDATE member_achievements SET notified = 1 WHERE user_id = ? AND webapp_id = ? AND notified = 0", [$user->sub, $wid]);
        }

        $all = [];
        foreach (self::ACHIEVEMENT_DEFS as $key => $def) {
            $all[] = [
                'key' => $key, 'icon' => $def['icon'], 'title' => $def['title'],
                'unlocked' => in_array($key, $unlockedKeys),
                'unlocked_at' => array_values(array_filter($unlocked, fn($a) => $a->achievement_key === $key))[0]->unlocked_at ?? null,
            ];
        }

        Response::success([
            'achievements' => $all,
            'new_achievements' => array_map(fn($a) => ['key' => $a->achievement_key, 'icon' => $a->icon, 'title' => $a->title], $newOnes),
            'total_unlocked' => count($unlockedKeys),
            'total_available' => count(self::ACHIEVEMENT_DEFS),
        ]);
    }

    /** GET /engagement/weekly-report */
    public function weeklyReport(): void
    {
        [$user, $wid] = $this->ctx();
        $weekStart = date('Y-m-d', strtotime('monday this week'));

        $lessons = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND updated_at >= ?", [$user->sub, $weekStart]);
        $posts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= ?", [$user->sub, $wid, $weekStart]);
        $chats = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= ?", [$user->sub, $wid, $weekStart]);
        $comments = $this->db->queryOne("SELECT COUNT(*) as cnt FROM comments WHERE user_id = ? AND created_at >= ?", [$user->sub, $weekStart]);
        // sessions hat kein created_at — nutze last_activity (Unix Timestamp)
        $logins = $this->db->queryOne("SELECT COUNT(DISTINCT DATE(FROM_UNIXTIME(last_activity))) as cnt FROM sessions WHERE user_id = ? AND last_activity >= UNIX_TIMESTAMP(?)", [$user->sub, $weekStart]);

        Response::success([
            'week_start' => $weekStart,
            'lessons_completed' => (int)($lessons->cnt ?? 0),
            'posts_created' => (int)($posts->cnt ?? 0),
            'chat_messages' => (int)($chats->cnt ?? 0),
            'comments_written' => (int)($comments->cnt ?? 0),
            'active_days' => (int)($logins->cnt ?? 0),
        ]);
    }

    /** GET /engagement/goals */
    public function getGoals(): void
    {
        [$user, $wid] = $this->ctx();
        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $goals = $this->db->query(
            "SELECT * FROM member_goals WHERE user_id = ? AND webapp_id = ? AND week_start = ? ORDER BY id ASC",
            [$user->sub, $wid, $weekStart]
        );
        Response::success(['goals' => $goals ?: [], 'week_start' => $weekStart]);
    }

    /** POST /engagement/goals */
    public function createGoal(): void
    {
        [$user, $wid] = $this->ctx();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $text = trim($input['goal_text'] ?? '');
        $target = max(1, (int)($input['target_value'] ?? 1));
        $type = in_array($input['goal_type'] ?? '', ['lessons','posts','logins','custom']) ? $input['goal_type'] : 'custom';
        if (!$text) Response::error('Ziel-Text fehlt', 422);

        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $count = $this->db->queryOne("SELECT COUNT(*) as cnt FROM member_goals WHERE user_id = ? AND webapp_id = ? AND week_start = ?", [$user->sub, $wid, $weekStart]);
        if ((int)$count->cnt >= 5) Response::error('Max 5 Ziele pro Woche', 422);

        $id = $this->db->insert(
            "INSERT INTO member_goals (user_id, webapp_id, goal_text, target_value, goal_type, week_start) VALUES (?, ?, ?, ?, ?, ?)",
            [$user->sub, $wid, $text, $target, $type, $weekStart]
        );
        Response::success(['id' => $id], 'Ziel erstellt');
    }

    /** PATCH /engagement/goals/{id} */
    public function updateGoal(array $params): void
    {
        [$user, $wid] = $this->ctx();
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $current = (int)($input['current_value'] ?? 0);
        $goal = $this->db->queryOne("SELECT * FROM member_goals WHERE id = ? AND user_id = ? AND webapp_id = ?", [$id, $user->sub, $wid]);
        if (!$goal) Response::error('Ziel nicht gefunden', 404);

        $completed = $current >= (int)$goal->target_value ? 1 : 0;
        $this->db->execute("UPDATE member_goals SET current_value = ?, completed = ? WHERE id = ?", [$current, $completed, $id]);
        Response::success(['completed' => (bool)$completed]);
    }

    /** DELETE /engagement/goals/{id} */
    public function deleteGoal(array $params): void
    {
        [$user, $wid] = $this->ctx();
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM member_goals WHERE id = ? AND user_id = ? AND webapp_id = ?", [$id, $user->sub, $wid]);
        Response::success(null, 'Ziel geloescht');
    }

    /** GET /engagement/buddies */
    public function buddies(): void
    {
        [$user, $wid] = $this->ctx();
        $myProfile = $this->db->queryOne("SELECT niche, intent FROM user_intent_profiles WHERE user_id = ?", [$user->sub]);
        if (!$myProfile || !$myProfile->niche) {
            Response::success(['buddies' => [], 'reason' => 'Kein Profil/Nische hinterlegt']);
            return;
        }

        $buddies = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.avatar_url, uip.niche, uip.intent,
                    (SELECT COUNT(*) FROM posts WHERE user_id = u.id AND webapp_id = ?) as posts_count
             FROM user_intent_profiles uip
             JOIN users u ON u.id = uip.user_id
             WHERE uip.user_id != ? AND u.tenant_id = (SELECT tenant_id FROM users WHERE id = ?)
               AND (uip.niche LIKE ? OR uip.intent LIKE ?)
             ORDER BY posts_count DESC LIMIT 5",
            [$wid, $user->sub, $user->sub, '%' . $myProfile->niche . '%', '%' . $myProfile->intent . '%']
        );

        Response::success(['buddies' => array_map(fn($b) => [
            'id' => $b->id, 'name' => $b->first_name ?: $b->name,
            'avatar' => $b->avatar_url, 'niche' => $b->niche,
            'posts_count' => (int)$b->posts_count,
        ], $buddies)]);
    }

    /** GET /engagement/tour-status + POST /engagement/tour-complete */
    public function tourStatus(): void
    {
        [$user, $wid] = $this->ctx();
        $status = $this->db->queryOne("SELECT completed FROM member_tour_status WHERE user_id = ? AND webapp_id = ?", [$user->sub, $wid]);
        Response::success(['completed' => (bool)($status->completed ?? false)]);
    }

    public function tourComplete(): void
    {
        [$user, $wid] = $this->ctx();
        $this->db->execute(
            "INSERT INTO member_tour_status (user_id, webapp_id, completed, completed_at) VALUES (?, ?, 1, NOW()) ON DUPLICATE KEY UPDATE completed = 1, completed_at = NOW()",
            [$user->sub, $wid]
        );
        Response::success(null, 'Tour abgeschlossen');
    }

    public static function getAgentContext(int $userId, int $webappId): ?string
    {
        $db = Database::getInstance();
        $lines = ["MEMBER-ENGAGEMENT-KONTEXT:"];

        $ach = $db->query("SELECT achievement_key, title FROM member_achievements WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        if (!empty($ach)) {
            $lines[] = "Freigeschaltete Achievements (" . count($ach) . "/" . count(self::ACHIEVEMENT_DEFS) . "): " . implode(', ', array_map(fn($a) => $a->title, $ach));
        } else {
            $lines[] = "Noch keine Achievements freigeschaltet.";
        }

        $weekStart = date('Y-m-d', strtotime('monday this week'));
        $goals = $db->query("SELECT goal_text, target_value, current_value, completed FROM member_goals WHERE user_id = ? AND webapp_id = ? AND week_start = ?", [$userId, $webappId, $weekStart]);
        if (!empty($goals)) {
            $lines[] = "Wochenziele:";
            foreach ($goals as $g) {
                $status = $g->completed ? 'erledigt' : "({$g->current_value}/{$g->target_value})";
                $lines[] = "  - {$g->goal_text} {$status}";
            }
        } else {
            $lines[] = "Keine Wochenziele gesetzt.";
        }

        $posts = $db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= ?", [$userId, $webappId, $weekStart]);
        $chats = $db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= ?", [$userId, $webappId, $weekStart]);
        $lines[] = "Diese Woche: " . ($posts->cnt ?? 0) . " Posts, " . ($chats->cnt ?? 0) . " Chat-Nachrichten";

        $lines[] = "\nVERHALTEN: Feiere Achievements! Erinnere an Wochenziele.";
        return implode("\n", $lines);
    }

    private function checkAndUnlock(int $userId, int $webappId): void
    {
        $counts = [
            'posts' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM posts WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId])->c ?? 0),
            'comments' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM comments WHERE user_id = ?", [$userId])->c ?? 0),
            'courses_started' => (int)($this->db->queryOne("SELECT COUNT(DISTINCT course_id) as c FROM course_progress WHERE user_id = ?", [$userId])->c ?? 0),
            'courses_completed' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM course_progress WHERE user_id = ? AND progress_percent = 100", [$userId])->c ?? 0),
            'credit_purchases' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM credit_transactions WHERE user_id = ? AND type = 'purchase'", [$userId])->c ?? 0),
            'chats' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user'", [$userId, $webappId])->c ?? 0),
            'bookmarks' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM post_bookmarks WHERE user_id = ?", [$userId])->c ?? 0),
            'login_streak' => $this->calcStreak($userId),
        ];

        foreach (self::ACHIEVEMENT_DEFS as $key => $def) {
            $val = $counts[$def['check']] ?? 0;
            if ($val >= $def['threshold']) {
                $this->db->execute(
                    "INSERT IGNORE INTO member_achievements (user_id, webapp_id, achievement_key, title, icon) VALUES (?, ?, ?, ?, ?)",
                    [$userId, $webappId, $key, $def['title'], $def['icon']]
                );
            }
        }
    }

    private function calcStreak(int $userId): int
    {
        // sessions hat kein created_at — nutze last_activity (Unix Timestamp)
        $days = $this->db->query("SELECT DISTINCT DATE(FROM_UNIXTIME(last_activity)) as d FROM sessions WHERE user_id = ? ORDER BY d DESC LIMIT 30", [$userId]);
        if (empty($days)) return 0;
        $streak = 1; $prev = new \DateTime($days[0]->d);
        for ($i = 1; $i < count($days); $i++) {
            $cur = new \DateTime($days[$i]->d);
            if ($prev->diff($cur)->days === 1) { $streak++; $prev = $cur; } else break;
        }
        return $streak;
    }

    private function ctx(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine WebApp', 404); exit; }
        return [$user, $webapp->id];
    }
}

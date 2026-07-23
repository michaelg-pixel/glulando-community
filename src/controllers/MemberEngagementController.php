<?php
/**
 * glulando — Member Engagement Controller v1.4
 * v1.4 (23.07.2026): BUGFIX Doppelvergabe von Badge-Punkten.
 *      Die Idempotenz-Pruefung in awardBadgePoints() filterte auf
 *      user_id + webapp_id. member_achievements ist aber PRO Community
 *      gescoped: wer in 4 Communities Mitglied ist, schaltet 'first_post'
 *      4x frei (einmal je webapp_id) und bekam die Punkte 4x.
 *      Der Punktestand ist jedoch global -> 100 Punkte zu viel bei
 *      einem Testaccount. Jetzt Pruefung NUR ueber user_id + reason:
 *      jedes Abzeichen zahlt genau einmal pro Person, egal in wievielen
 *      Communities es freigeschaltet wird. Das Abzeichen selbst bleibt
 *      bewusst pro Community (Anzeige ist community-spezifisch).
 *      Altbestand wurde per SQL bereinigt (aelteste Buchung behalten).
 * v1.3: Credits raus, Referral rein, Punkte pro Abzeichen.
 *      1) 'credit_buyer' ENTFERNT — es gibt kein Credits-Kaufmodell mehr
 *         (599EUR Lifetime). Das Badge war nicht mehr freischaltbar und
 *         blockierte dauerhaft einen von 12 Slots ("noch offen" fuer immer).
 *      2) 'referral_first' NEU als Ersatz: erste geworbene Person via
 *         affiliate_rewards (status='granted'). Haelt die Liste bei 12.
 *      3) Punkte-Belohnung: jedes Abzeichen vergibt jetzt Punkte
 *         (gestaffelt 25/50/100 je nach Aufwand). Vorher waren Badges
 *         rein kosmetisch — wer alle 12 hatte, bekam 0 Punkte.
 *         Alle 12 = 650 Punkte. Bewusst KEIN GamificationService::award(),
 *         weil dieser seinerseits AchievementService aufruft -> Rekursion.
 * v1.2: Icons als echte UTF-8 Emojis, Titel/Schwellen synchron zu
 *       AchievementService::DEFS, bookworm -> bookmark_collector.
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
     * v1.3: 'points' = Belohnung beim Freischalten.
     * Staffelung: 25 = schnell erreichbar, 50 = echter Einsatz,
     * 100 = Ausdauer/Wachstum. Summe aller 12 Badges = 650 Punkte.
     */
    private const ACHIEVEMENT_DEFS = [
        'first_post'         => ['icon' => "\u{1F4DD}",        'title' => 'Erster Post',           'check' => 'posts',             'threshold' => 1,  'points' => 25],
        'first_comment'      => ['icon' => "\u{1F4AC}",        'title' => 'Erster Kommentar',      'check' => 'comments',          'threshold' => 1,  'points' => 25],
        'chat_starter'       => ['icon' => "\u{1F916}",        'title' => 'Coach-Talk gestartet',  'check' => 'chats',             'threshold' => 1,  'points' => 25],
        'course_starter'     => ['icon' => "\u{1F4DA}",        'title' => 'Erster Kurs gestartet', 'check' => 'courses_started',   'threshold' => 1,  'points' => 25],
        'streak_3'           => ['icon' => "\u{1F525}",        'title' => '3-Tage-Streak',         'check' => 'login_streak',      'threshold' => 3,  'points' => 25],
        'bookmark_collector' => ['icon' => "\u{1F516}",        'title' => '5 Lesezeichen',         'check' => 'bookmarks',         'threshold' => 5,  'points' => 50],
        'course_complete'    => ['icon' => "\u{1F393}",        'title' => 'Kurs abgeschlossen',    'check' => 'courses_completed', 'threshold' => 1,  'points' => 50],
        'social_butterfly'   => ['icon' => "\u{1F98B}",        'title' => 'Community-Star',        'check' => 'posts',             'threshold' => 10, 'points' => 50],
        'streak_7'           => ['icon' => "\u{1F525}",        'title' => 'Wochenkrieger',         'check' => 'login_streak',      'threshold' => 7,  'points' => 50],
        'commentator'        => ['icon' => "\u{270D}\u{FE0F}", 'title' => 'Aktiver Schreiber',     'check' => 'comments',          'threshold' => 25, 'points' => 100],
        'power_chatter'      => ['icon' => "\u{1F4AA}",        'title' => '50 KI-Chats',           'check' => 'chats',             'threshold' => 50, 'points' => 100],
        'referral_first'     => ['icon' => "\u{1F517}",        'title' => 'Erste Empfehlung',      'check' => 'referrals',         'threshold' => 1,  'points' => 100],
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
                'points' => $def['points'],
                'unlocked' => in_array($key, $unlockedKeys),
                'unlocked_at' => array_values(array_filter($unlocked, fn($a) => $a->achievement_key === $key))[0]->unlocked_at ?? null,
            ];
        }

        Response::success([
            'achievements' => $all,
            'new_achievements' => array_map(fn($a) => ['key' => $a->achievement_key, 'icon' => $a->icon, 'title' => $a->title], $newOnes),
            'total_unlocked' => count($unlockedKeys),
            'total_available' => count(self::ACHIEVEMENT_DEFS),
            'points_max' => array_sum(array_column(self::ACHIEVEMENT_DEFS, 'points')),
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
            'chats' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user'", [$userId, $webappId])->c ?? 0),
            'bookmarks' => (int)($this->db->queryOne("SELECT COUNT(*) as c FROM post_bookmarks WHERE user_id = ?", [$userId])->c ?? 0),
            // v1.3: geworbene Personen — nur 'granted' zaehlt (blocked/pending = Fraud-Verdacht)
            'referrals' => (int)($this->db->queryOne("SELECT COUNT(DISTINCT referred_user_id) as c FROM affiliate_rewards WHERE affiliate_id = ? AND webapp_id = ? AND status = 'granted'", [$userId, $webappId])->c ?? 0),
            'login_streak' => $this->calcStreak($userId),
        ];

        foreach (self::ACHIEVEMENT_DEFS as $key => $def) {
            $val = $counts[$def['check']] ?? 0;
            if ($val < $def['threshold']) continue;

            $affected = $this->db->execute(
                "INSERT IGNORE INTO member_achievements (user_id, webapp_id, achievement_key, title, icon) VALUES (?, ?, ?, ?, ?)",
                [$userId, $webappId, $key, $def['title'], $def['icon']]
            );

            // Punkte NUR bei echtem Neu-Insert (INSERT IGNORE -> 0 wenn schon vorhanden).
            // Verhindert Punkte-Farming durch wiederholte Aufrufe des Endpoints.
            if ($affected > 0) {
                $this->awardBadgePoints($userId, $webappId, $key, $def);
            }
        }
    }

    /**
     * Punkte fuer ein neu freigeschaltetes Abzeichen.
     *
     * Bewusst KEIN GamificationService::award() — dieser ruft
     * AchievementService::checkAfterAward() auf, was wiederum Badges
     * vergibt: Rekursionsgefahr. Direkter Insert ist hier sicher.
     *
     * v1.4 WICHTIG: Die Idempotenz-Pruefung filtert NUR auf user_id +
     * reason, NICHT auf webapp_id. Grund: member_achievements ist pro
     * Community gescoped, d.h. ein Mitglied in 4 Communities schaltet
     * 'first_post' 4x frei. Der Punktestand ist aber global — mit
     * webapp_id im WHERE gaebe es die Punkte 4x (real aufgetreten).
     * Jedes Abzeichen zahlt genau einmal pro Person.
     */
    private function awardBadgePoints(int $userId, int $webappId, string $key, array $def): void
    {
        $pts = (int)($def['points'] ?? 0);
        if ($pts <= 0) return;

        try {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND reference_type = 'achievement' AND reason = ? LIMIT 1",
                [$userId, $key]
            );
            if ($exists) return;

            $this->db->insert(
                "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type)
                 VALUES (?, ?, ?, 'earn', ?, 'achievement')",
                [$webappId, $userId, $pts, $key]
            );
        } catch (\Throwable $e) {
            // Fail-silent: Punkte sind Bonus, das Abzeichen selbst darf nie scheitern
            error_log("awardBadgePoints [{$key}] Error: " . $e->getMessage());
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

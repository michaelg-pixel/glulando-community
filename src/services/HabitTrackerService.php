<?php
/**
 * glulando.de — Habit Tracker Service v1.0
 * Accountability-System: Members definieren Habits, Bubble erinnert + trackt Streaks.
 * Killer-Feature: KI-gestuetztes Coaching + Gamification.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class HabitTrackerService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ── HABITS CRUD ──

    public function create(int $userId, int $wid, string $title, string $frequency, ?array $customDays = null, ?string $reminderTime = null, string $source = 'user_created'): int
    {
        return $this->db->insert(
            "INSERT INTO member_habits (webapp_id, user_id, title, frequency, custom_days, reminder_time, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
            [$wid, $userId, mb_substr($title, 0, 200), $frequency, $customDays ? json_encode($customDays) : null, $reminderTime, $source]
        );
    }

    public function getActive(int $userId, int $wid): array
    {
        return $this->db->query(
            "SELECT h.*, (SELECT checked_at FROM habit_checkins WHERE habit_id = h.id ORDER BY checked_at DESC LIMIT 1) as last_checkin
             FROM member_habits h
             WHERE h.user_id = ? AND h.webapp_id = ? AND h.status = 'active'
             ORDER BY h.created_at ASC",
            [$userId, $wid]
        );
    }

    public function getById(int $id, int $userId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM member_habits WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );
    }

    public function update(int $id, int $userId, array $data): bool
    {
        $sets = [];
        $params = [];
        $allowed = ['title', 'frequency', 'custom_days', 'reminder_time', 'status'];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $sets[] = "{$field} = ?";
                $val = $data[$field];
                $params[] = is_array($val) ? json_encode($val) : $val;
            }
        }
        if (empty($sets)) return false;

        $params[] = $id;
        $params[] = $userId;
        $this->db->execute(
            "UPDATE member_habits SET " . implode(', ', $sets) . ", updated_at = NOW() WHERE id = ? AND user_id = ?",
            $params
        );
        return true;
    }

    public function delete(int $id, int $userId): bool
    {
        $this->db->execute("DELETE FROM habit_checkins WHERE habit_id = ? AND user_id = ?", [$id, $userId]);
        $this->db->execute("DELETE FROM member_habits WHERE id = ? AND user_id = ?", [$id, $userId]);
        return true;
    }

    // ── CHECK-INS ──

    public function checkIn(int $habitId, int $userId, ?string $date = null, ?string $mood = null, ?string $note = null): array
    {
        $date = $date ?: date('Y-m-d');

        // Duplikat-Check
        $existing = $this->db->queryOne(
            "SELECT id FROM habit_checkins WHERE habit_id = ? AND checked_at = ?",
            [$habitId, $date]
        );
        if ($existing) return ['success' => false, 'error' => 'Bereits eingecheckt'];

        $this->db->insert(
            "INSERT INTO habit_checkins (habit_id, user_id, checked_at, mood, note, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$habitId, $userId, $date, $mood, $note ? mb_substr($note, 0, 500) : null]
        );

        // Streak updaten
        $streak = $this->calculateStreak($habitId);
        $habit = $this->getById($habitId, $userId);
        $newBest = $streak > (int) ($habit->streak_best ?? 0);

        $this->db->execute(
            "UPDATE member_habits SET streak_current = ?, streak_best = GREATEST(streak_best, ?), total_checkins = total_checkins + 1, updated_at = NOW()
             WHERE id = ?",
            [$streak, $streak, $habitId]
        );

        // Gamification-Punkte
        $this->awardPoints($userId, $habit->webapp_id, $streak);

        return [
            'success'    => true,
            'streak'     => $streak,
            'new_best'   => $newBest,
            'celebrate'  => $streak % 7 === 0 || $streak === 21 || $newBest,
        ];
    }

    /**
     * Streak berechnen (aufeinanderfolgende Check-in Tage).
     */
    private function calculateStreak(int $habitId): int
    {
        $checkins = $this->db->query(
            "SELECT checked_at FROM habit_checkins WHERE habit_id = ? ORDER BY checked_at DESC LIMIT 60",
            [$habitId]
        );

        if (empty($checkins)) return 0;

        $streak = 1;
        $prev = strtotime($checkins[0]->checked_at);

        // Heute nicht eingecheckt = Streak bei 0
        $today = strtotime(date('Y-m-d'));
        if ($prev < $today - 86400) return 0;

        for ($i = 1; $i < count($checkins); $i++) {
            $curr = strtotime($checkins[$i]->checked_at);
            $diff = ($prev - $curr) / 86400;

            if ($diff <= 1.5) { // Toleranz fuer Zeitzonen
                $streak++;
                $prev = $curr;
            } else {
                break;
            }
        }
        return $streak;
    }

    // ── STATS ──

    public function getStats(int $habitId, int $userId): array
    {
        $habit = $this->getById($habitId, $userId);
        if (!$habit) return [];

        $last30 = $this->db->query(
            "SELECT checked_at, mood FROM habit_checkins WHERE habit_id = ? AND checked_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) ORDER BY checked_at ASC",
            [$habitId]
        );

        $daysActive = max(1, (int) ceil((time() - strtotime($habit->created_at)) / 86400));
        $completionRate = min(100, round(count($last30) / min($daysActive, 30) * 100));

        $moods = array_filter(array_column($last30, 'mood'));
        $moodCounts = array_count_values($moods);

        return [
            'streak_current'  => (int) $habit->streak_current,
            'streak_best'     => (int) $habit->streak_best,
            'total_checkins'  => (int) $habit->total_checkins,
            'completion_30d'  => $completionRate,
            'checkins_30d'    => count($last30),
            'mood_breakdown'  => $moodCounts,
            'days_since_start' => $daysActive,
        ];
    }

    // ── REMINDERS (fuer Cron) ──

    public function getDueReminders(): array
    {
        $now = date('H:i');
        return $this->db->query(
            "SELECT h.id, h.user_id, h.webapp_id, h.title, h.streak_current, u.name as user_name
             FROM member_habits h
             JOIN users u ON u.id = h.user_id
             WHERE h.status = 'active' AND h.reminder_time IS NOT NULL
               AND TIME_FORMAT(h.reminder_time, '%H:%i') = ?
               AND h.id NOT IN (SELECT habit_id FROM habit_checkins WHERE checked_at = CURDATE())",
            [$now]
        );
    }

    /**
     * Missed Checkins von gestern finden (fuer proaktive Bubble-Nachricht).
     */
    public function getMissedYesterday(int $webappId): array
    {
        return $this->db->query(
            "SELECT h.id, h.user_id, h.title, h.streak_current
             FROM member_habits h
             WHERE h.webapp_id = ? AND h.status = 'active'
               AND h.id NOT IN (SELECT habit_id FROM habit_checkins WHERE checked_at = DATE_SUB(CURDATE(), INTERVAL 1 DAY))
               AND DATEDIFF(CURDATE(), h.created_at) > 0",
            [$webappId]
        );
    }

    // ── GAMIFICATION ──

    private function awardPoints(int $userId, int $wid, int $streak): void
    {
        $points = 5; // Basis
        if ($streak >= 7) $points = 10;
        if ($streak >= 21) $points = 20;
        if ($streak >= 30) $points = 30;

        try {
            $this->db->execute(
                "INSERT INTO gamification_points (user_id, webapp_id, points, source, description, created_at)
                 VALUES (?, ?, ?, 'habit_checkin', ?, NOW())",
                [$userId, $wid, $points, "Habit Check-in (Streak: {$streak})"]
            );
        } catch (\Throwable $e) {
            // Gamification ist optional, Fehler nicht fatal
        }
    }
}

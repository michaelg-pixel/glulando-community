<?php
/**
 * glulando.de — Habit Controller v1.0
 * REST API fuer das Accountability/Habit-Tracking System.
 * Members erstellen Habits, checken ein, sehen Streaks.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\HabitTrackerService;

class HabitController
{
    private Database $db;
    private HabitTrackerService $habits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->habits = new HabitTrackerService();
    }

    /** GET /api/v1/member/habits — Alle aktiven Habits */
    public function index(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $habits = $this->habits->getActive($user->sub, $wid);

        // Heutigen Check-in Status anhaengen
        $today = date('Y-m-d');
        foreach ($habits as &$h) {
            $checkin = $this->db->queryOne(
                "SELECT id, mood FROM habit_checkins WHERE habit_id = ? AND checked_at = ?",
                [$h->id, $today]
            );
            $h->checked_today = (bool) $checkin;
            $h->today_mood = $checkin->mood ?? null;
        }

        Response::success(['habits' => $habits]);
    }

    /** POST /api/v1/member/habits — Habit erstellen */
    public function create(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $input = $this->json();

        $title = trim($input['title'] ?? '');
        if (!$title) Response::error('Titel erforderlich.', 422);

        $frequency = $input['frequency'] ?? 'daily';
        $allowed = ['daily', 'weekly_2', 'weekly_3', 'weekly_5', 'custom'];
        if (!in_array($frequency, $allowed)) Response::error('Ungueltige Frequenz.', 422);

        // Max 10 aktive Habits
        $count = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM member_habits WHERE user_id = ? AND webapp_id = ? AND status = 'active'",
            [$user->sub, $wid]
        );
        if ((int) $count->cnt >= 10) Response::error('Maximal 10 aktive Habits.', 422);

        $id = $this->habits->create(
            $user->sub, $wid, $title, $frequency,
            $input['custom_days'] ?? null,
            $input['reminder_time'] ?? null,
            $input['source'] ?? 'user_created'
        );

        Response::success(['id' => $id], 'Habit erstellt!', 201);
    }

    /** PATCH /api/v1/member/habits/{id} — Habit bearbeiten/pausieren */
    public function update(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) Response::error('ID erforderlich.', 422);

        $input = $this->json();
        $ok = $this->habits->update($id, $user->sub, $input);
        if (!$ok) Response::error('Keine Aenderungen.', 422);

        Response::success(null, 'Habit aktualisiert.');
    }

    /** DELETE /api/v1/member/habits/{id} — Habit loeschen */
    public function destroy(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) Response::error('ID erforderlich.', 422);

        $this->habits->delete($id, $user->sub);
        Response::success(null, 'Habit geloescht.');
    }

    /** POST /api/v1/member/habits/{id}/checkin — Check-in */
    public function checkIn(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) Response::error('ID erforderlich.', 422);

        // Gehoert Habit dem User?
        $habit = $this->habits->getById($id, $user->sub);
        if (!$habit) Response::error('Habit nicht gefunden.', 404);

        $input = $this->json();
        $result = $this->habits->checkIn(
            $id, $user->sub,
            $input['date'] ?? null,
            $input['mood'] ?? null,
            $input['note'] ?? null
        );

        if (!$result['success']) Response::error($result['error'], 409);
        Response::success($result);
    }

    /** GET /api/v1/member/habits/{id}/stats — Streak + Statistiken */
    public function stats(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) Response::error('ID erforderlich.', 422);

        $stats = $this->habits->getStats($id, $user->sub);
        if (empty($stats)) Response::error('Habit nicht gefunden.', 404);

        Response::success($stats);
    }

    /** GET /api/v1/member/habits/{id}/checkins — Check-in Verlauf */
    public function checkins(array $params = []): void
    {
        [$user, $wid] = $this->auth();
        $id = (int) ($params['id'] ?? 0);

        $rows = $this->db->query(
            "SELECT checked_at, mood, note FROM habit_checkins
             WHERE habit_id = ? AND user_id = ? ORDER BY checked_at DESC LIMIT 60",
            [$id, $user->sub]
        );
        Response::success(['checkins' => $rows]);
    }

    // ── Helpers ──

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) {
            $webapp = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
                [$user->sub]
            );
            $wid = $webapp->id ?? null;
        }
        if (!$wid) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, (int) $wid];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

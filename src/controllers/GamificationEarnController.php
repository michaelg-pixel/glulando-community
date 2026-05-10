<?php
/**
 * glulando.de — Gamification Earn Rules + Profile Controller v1.1
 * v1.1: + balance() Endpoint — leichtgewichtig, für Chip-Polling
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class GamificationEarnController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── MEMBER: Nur Punktestand (leichtgewichtig für Chip) ─
    public function balance(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$user->sub, $webapp->id]
        );
        Response::success(['points' => (int)$bal->total]);
    }

    // ─── MEMBER: Profil (Balance, Level, Streak) ────────────
    public function profile(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $svc = new GamificationService();
        Response::success($svc->getProfile($webapp->id, $user->sub));
    }

    // ─── MEMBER: Earn Rules anzeigen ────────────────────────
    public function earnRules(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $svc = new GamificationService();
        $rules = $svc->getEarnRules($webapp->id);
        $streakBonuses = [
            ['days' => 7,  'bonus' => 50,  'badge' => "\xF0\x9F\x94\xA5", 'label' => '7-Tage-Streak'],
            ['days' => 30, 'bonus' => 200, 'badge' => "\xF0\x9F\x92\x8E", 'label' => '30-Tage-Streak'],
            ['days' => 90, 'bonus' => 500, 'badge' => "\xF0\x9F\x91\x91", 'label' => '90-Tage-Streak'],
        ];
        Response::success(['rules' => $rules, 'streak_bonuses' => $streakBonuses]);
    }

    // ─── MEMBER: Leaderboard ────────────────────────────────
    public function leaderboard(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $svc = new GamificationService();
        $board = $svc->getLeaderboard($webapp->id);
        foreach ($board as &$row) {
            $row->is_you = ((int)$row->user_id === (int)$user->sub);
        }
        Response::success(['leaderboard' => $board, 'my_id' => $user->sub]);
    }

    // ─── MEMBER: Achievements ───────────────────────────────
    public function achievements(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT achievement_key, title, icon, unlocked_at FROM member_achievements
             WHERE user_id = ? AND webapp_id = ? ORDER BY unlocked_at DESC",
            [$user->sub, $webapp->id]
        );
        Response::success(['achievements' => $rows]);
    }

    // ─── ADMIN: Earn Rules auflisten ────────────────────────
    public function adminListRules(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rules = $this->db->query(
            "SELECT * FROM gamification_earn_rules WHERE webapp_id = ? ORDER BY sort_order ASC",
            [$webapp->id]
        );
        Response::success(['rules' => $rules]);
    }

    // ─── ADMIN: Earn Rule erstellen ─────────────────────────
    public function adminCreateRule(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $key = trim($input['action_key'] ?? '');
        $label = trim($input['label'] ?? '');
        if (!$key || !$label) Response::error('action_key und label sind Pflicht.', 422);

        $exists = $this->db->queryOne(
            "SELECT id FROM gamification_earn_rules WHERE webapp_id = ? AND action_key = ?",
            [$webapp->id, $key]
        );
        if ($exists) Response::error('Action-Key existiert bereits.', 409);

        $id = $this->db->insert(
            "INSERT INTO gamification_earn_rules (webapp_id, action_key, label, icon, points, category, max_per_day, is_once, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $webapp->id, $key, $label,
                $input['icon'] ?? '⭐',
                (int)($input['points'] ?? 10),
                $input['category'] ?? 'daily',
                $input['max_per_day'] ?? null,
                $input['is_once'] ?? false,
                (int)($input['sort_order'] ?? 0)
            ]
        );
        Response::success(['id' => $id], 'Earn Rule erstellt.', 201);
    }

    // ─── ADMIN: Earn Rule aktualisieren ─────────────────────
    public function adminUpdateRule(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $input = $this->json();

        $rule = $this->db->queryOne("SELECT id FROM gamification_earn_rules WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$rule) Response::error('Nicht gefunden.', 404);

        $fields = []; $vals = [];
        foreach (['label','icon','category','action_key'] as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "$f = ?"; $vals[] = $input[$f]; }
        }
        foreach (['points','max_per_day','sort_order'] as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "$f = ?"; $vals[] = $input[$f] !== null ? (int)$input[$f] : null; }
        }
        if (array_key_exists('is_once', $input)) { $fields[] = "is_once = ?"; $vals[] = $input['is_once'] ? 1 : 0; }
        if (array_key_exists('status', $input)) { $fields[] = "status = ?"; $vals[] = $input['status']; }

        if (empty($fields)) Response::error('Keine \u00c4nderungen.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE gamification_earn_rules SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Earn Rule aktualisiert.');
    }

    // ─── ADMIN: Earn Rule löschen ───────────────────────────
    public function adminDeleteRule(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $rule = $this->db->queryOne("SELECT id FROM gamification_earn_rules WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$rule) Response::error('Nicht gefunden.', 404);
        $this->db->execute("DELETE FROM gamification_earn_rules WHERE id = ?", [$id]);
        Response::success(null, 'Earn Rule gel\u00f6scht.');
    }

    // ─── ADMIN: Standard-Rules kopieren ─────────────────────
    public function adminSeedRules(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $svc = new GamificationService();
        $count = $svc->seedEarnRules($webapp->id);
        Response::success(['seeded' => $count], "$count Standard-Regeln erstellt.");
    }

    // ─── ADMIN: Punkte via Service vergeben ─────────────────
    public function adminAwardAction(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $userId = (int)($input['user_id'] ?? 0);
        $actionKey = $input['action_key'] ?? '';
        if (!$userId || !$actionKey) Response::error('user_id und action_key erforderlich.', 422);

        $svc = new GamificationService();
        $result = $svc->award($webapp->id, $userId, $actionKey);
        if (!$result) Response::error('Aktion konnte nicht vergeben werden (Limit/Regel).', 422);
        Response::success($result, $result['points'] . ' Punkte vergeben!');
    }

    // ─── Helpers ────────────────────────────────────────────
    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

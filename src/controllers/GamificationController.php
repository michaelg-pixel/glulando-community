<?php
/**
 * glulando.de — Gamification Controller v2.4
 *
 * v2.4: + Tool-Einloesung mit Punkten. reward_type 'tool' schaltet ein
 *       generated_tool via tool_purchases frei (source-analog course-Block,
 *       amount_eur 0). + adminToolsList() liefert aktive Tools fuer das
 *       Reward-Dropdown im Admin. Ein Tool wird pro User nur einmal
 *       freigeschaltet (nicht repeatable, idempotent).
 * v2.3: rewards() liefert zusaetzlich einen 'levels'-Block (Fortschritt +
 *       Level-Leiter). Grund: Mitglieder erreichen die /rewards-SEITE gar
 *       nicht — member-wa-nav-cleanup.js entfernt den Link aus der
 *       Community-Navigation. Der einzige Weg fuer Mitglieder ist der
 *       Punkte-Chip oben rechts, der ein Bottom-Sheet oeffnet und dabei
 *       genau diesen Endpunkt aufruft. Die Stufen-Uebersicht kommt damit
 *       ohne zusaetzlichen Request dorthin, wo sie tatsaechlich gesehen wird.
 *       Der Block ist fail-silent: schlaegt die Profil-Ermittlung fehl,
 *       laedt die Rewards-Liste trotzdem (levels = null).
 * v2.2: balance() liefert zusaetzlich level + level_name aus user_gamification,
 *       damit das Level-Abzeichen im Punkte-Chip sichtbar gemacht werden kann
 *       (vorher war das Level nur im aufklappbaren my_points-Widget sichtbar).
 * v2.1: + adminSeedRewards() — kopiert Standard-Rewards aus Master-Template
 *       (webapp_id = TEMPLATE_WEBAPP_ID) in die aktuelle WebApp.
 *       Duplikate (gleicher title + reward_type) werden uebersprungen.
 * v2.0: + DB-Transaktion um redeem(), Repeatable-Logik, myPerks/publicPerks
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\RewardEffectService;
use Glulando\Services\GamificationService;

class GamificationController
{
    /** Master-WebApp aus der Reward-Templates kopiert werden (Glulando-Master) */
    private const TEMPLATE_WEBAPP_ID = 1;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── MEMBER: Punktestand ────────────────────────────────
    public function balance(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$user->sub, $webapp->id]
        );
        // v2.2: Level-Info fuer sichtbares Level-Badge (fail-silent -> Defaults)
        $level = 1;
        $levelName = 'Einsteiger';
        try {
            $g = $this->db->queryOne(
                "SELECT level, level_name FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
                [$user->sub, $webapp->id]
            );
            if ($g) {
                $level = max(1, (int)($g->level ?? 1));
                if (!empty($g->level_name)) $levelName = (string)$g->level_name;
            }
        } catch (\Throwable $e) { /* Defaults behalten */ }

        Response::success([
            'points'     => (int)$row->total,
            'level'      => $level,
            'level_name' => $levelName,
        ]);
    }

    // ─── MEMBER: Punkte-Historie ────────────────────────────
    public function history(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT id, points, type, reason, reference_type, reference_id, created_at
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?
             ORDER BY created_at DESC LIMIT 50",
            [$user->sub, $webapp->id]
        );
        Response::success(['history' => $rows]);
    }

    // ─── MEMBER: Verfügbare Rewards ─────────────────────────
    //
    // v2.3: liefert zusaetzlich den Level-Fortschritt + die Level-Leiter.
    // Das Punkte-Sheet ruft diesen Endpunkt ohnehin auf — so bekommt es die
    // Stufen-Uebersicht ohne zusaetzlichen Request. Quelle ist der
    // GamificationService, damit die Schwellen NUR dort definiert sind.
    public function rewards(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rewards = $this->db->query(
            "SELECT r.*, (SELECT COUNT(*) FROM gamification_redemptions WHERE user_id = ? AND reward_id = r.id) as already_redeemed
             FROM gamification_rewards r
             WHERE r.webapp_id = ? AND r.status = 'active'
             ORDER BY r.sort_order ASC, r.points_cost ASC",
            [$user->sub, $webapp->id]
        );
        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$user->sub, $webapp->id]
        );

        // Fail-silent: die Rewards-Liste muss auch dann laden, wenn die
        // Profil-Ermittlung scheitert (levels bleibt dann null).
        $levels = null;
        try {
            $svc = new GamificationService();
            $p = $svc->getProfile((int)$webapp->id, (int)$user->sub);
            $levels = [
                'level'           => $p['level'],
                'level_name'      => $p['level_name'],
                'level_progress'  => $p['level_progress'],
                'points_to_next'  => $p['points_to_next'],
                'next_level_at'   => $p['next_level_at'],
                'next_level_name' => $p['next_level_name'],
                'is_max_level'    => $p['is_max_level'],
                'max_level'       => $p['max_level'],
                'ladder'          => $svc->getLevelLadder(),
            ];
        } catch (\Throwable $e) {
            error_log('[GamificationController::rewards] Level-Block: ' . $e->getMessage());
        }

        Response::success([
            'rewards' => $rewards,
            'balance' => (int)$bal->total,
            'levels'  => $levels,
        ]);
    }

    // ─── MEMBER: Reward einlösen (TRANSAKTIONAL ATOMAR) ─────
    public function redeem(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rewardId = (int)($params['id'] ?? 0);

        $reward = $this->db->queryOne(
            "SELECT * FROM gamification_rewards WHERE id = ? AND webapp_id = ? AND status = 'active'",
            [$rewardId, $webapp->id]
        );
        if (!$reward) Response::error('Reward nicht gefunden.', 404);

        $repeatable = ['post_boost','super_like','coach_dm','ai_premium','coaching_discount','multiplier','referral_boost'];
        $isRepeatable = in_array($reward->reward_type, $repeatable, true);

        if (!$isRepeatable) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_redemptions WHERE user_id = ? AND reward_id = ?",
                [$user->sub, $rewardId]
            );
            if ($exists) Response::error('Bereits eingelöst.', 409);
        }

        if ($reward->max_redemptions && $reward->current_redemptions >= $reward->max_redemptions) {
            Response::error('Maximale Einlösungen erreicht.', 409);
        }

        $bal = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$user->sub, $webapp->id]
        );
        if ((int)$bal->total < $reward->points_cost) {
            Response::error('Nicht genug Punkte. Du brauchst ' . $reward->points_cost . ', hast aber nur ' . (int)$bal->total . '.', 422);
        }

        $effect = ['type' => $reward->reward_type, 'message' => 'Eingelöst.'];
        $this->db->beginTransaction();
        try {
            $this->db->insert(
                "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                 VALUES (?, ?, ?, 'spend', ?, 'reward', ?)",
                [$webapp->id, $user->sub, $reward->points_cost, 'Eingelöst: ' . $reward->title, $rewardId]
            );
            $redemptionId = (int)$this->db->insert(
                "INSERT INTO gamification_redemptions (webapp_id, user_id, reward_id, points_spent) VALUES (?, ?, ?, ?)",
                [$webapp->id, $user->sub, $rewardId, $reward->points_cost]
            );
            $this->db->execute(
                "UPDATE gamification_rewards SET current_redemptions = current_redemptions + 1 WHERE id = ?",
                [$rewardId]
            );
            $svc = new RewardEffectService();
            $effect = $svc->apply($reward, (int)$user->sub, (int)$webapp->id, $redemptionId);

            if ($reward->reward_type === 'course' && $reward->reward_reference_id) {
                $courseId = (int)$reward->reward_reference_id;
                $alreadyEnrolled = $this->db->queryOne(
                    "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ? AND webapp_id = ?",
                    [$user->sub, $courseId, $webapp->id]
                );
                if (!$alreadyEnrolled) {
                    $this->db->insert(
                        "INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status) VALUES (?, ?, ?, 'points', 'active')",
                        [$user->sub, $courseId, $webapp->id]
                    );
                }
            }

            // v2.4: Tool per Punkte freischalten. Schreibt tool_purchases
            // (dieselbe Tabelle, die auch ToolSalesController::myAccess/access
            // prueft) — amount_eur 0, order_id 'points-{redemptionId}'.
            // Idempotent via ON DUPLICATE KEY (tool_id+user_id).
            if ($reward->reward_type === 'tool' && $reward->reward_reference_id) {
                $toolId = (int)$reward->reward_reference_id;
                $tool = $this->db->queryOne(
                    "SELECT id, webapp_id, linked_course_id FROM generated_tools WHERE id = ? AND webapp_id = ?",
                    [$toolId, $webapp->id]
                );
                if ($tool) {
                    $this->db->execute(
                        "INSERT INTO tool_purchases (webapp_id, tool_id, user_id, order_id, amount_eur, status)
                         VALUES (?, ?, ?, ?, 0, 'active')
                         ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
                        [$webapp->id, $toolId, $user->sub, 'points-' . $redemptionId]
                    );
                    // Enthaltenen Kurs (Bundle) mit freischalten — fail-silent.
                    $courseId = (int)($tool->linked_course_id ?? 0);
                    if ($courseId > 0) {
                        $enrolled = $this->db->queryOne(
                            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?",
                            [$user->sub, $courseId]
                        );
                        if (!$enrolled) {
                            $this->db->insert(
                                "INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status) VALUES (?, ?, ?, 'points', 'active')",
                                [$user->sub, $courseId, $webapp->id]
                            );
                        }
                    }
                    $effect = ['type' => 'tool', 'tool_id' => $toolId, 'message' => 'Tool freigeschaltet! Du findest es jetzt in deinen Tools.'];
                }
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[GamificationController::redeem] Rollback: ' . $e->getMessage());
            Response::error('Einlösung fehlgeschlagen — Punkte wurden nicht abgezogen. Bitte erneut versuchen.', 500);
            return;
        }

        $remaining = (int)$bal->total - $reward->points_cost;
        Response::success([
            'reward' => $reward->title,
            'points_spent' => $reward->points_cost,
            'points_remaining' => $remaining,
            'effect' => $effect,
        ], $effect['message'] ?? '🎉 Erfolgreich eingelöst!');
    }

    // ─── MEMBER: Meine Einlösungen ──────────────────────────
    public function myRedemptions(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT r.id, rw.title, rw.reward_type, rw.reward_reference_id, rw.image_url, r.points_spent, r.redeemed_at
             FROM gamification_redemptions r
             JOIN gamification_rewards rw ON rw.id = r.reward_id
             WHERE r.user_id = ? AND r.webapp_id = ?
             ORDER BY r.redeemed_at DESC",
            [$user->sub, $webapp->id]
        );
        Response::success(['redemptions' => $rows]);
    }

    // ─── MEMBER: Aktive Perks (fuer Frontend-Rendering) ─────
    public function myPerks(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT id, perk_type, perk_value, meta, expires_at, consumed_at, created_at
             FROM user_perks
             WHERE user_id = ? AND webapp_id = ?
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at DESC",
            [$user->sub, $webapp->id]
        );
        foreach ($rows as $r) {
            if (!empty($r->meta) && is_string($r->meta)) {
                $r->meta = json_decode($r->meta, true);
            }
        }
        Response::success(['perks' => $rows]);
    }

    // ─── MEMBER: Perks anderer User (fuer Feed-Rendering) ───
    public function publicPerks(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $userIds = $params['user_ids'] ?? '';
        $ids = array_filter(array_map('intval', explode(',', $userIds)));
        if (empty($ids)) Response::success(['perks' => []]);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->query(
            "SELECT user_id, perk_type, perk_value, meta
             FROM user_perks
             WHERE webapp_id = ? AND user_id IN ($placeholders)
               AND perk_type IN ('badge','avatar_frame')
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())",
            array_merge([$webapp->id], $ids)
        );
        foreach ($rows as $r) {
            if (!empty($r->meta) && is_string($r->meta)) {
                $r->meta = json_decode($r->meta, true);
            }
        }
        Response::success(['perks' => $rows]);
    }

    // ─── ADMIN: Rewards CRUD ────────────────────────────────
    public function adminRewards(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rewards = $this->db->query(
            "SELECT * FROM gamification_rewards WHERE webapp_id = ? ORDER BY sort_order ASC, created_at DESC",
            [$webapp->id]
        );
        Response::success(['rewards' => $rewards]);
    }

    // ─── ADMIN: Aktive Tools (fuer Reward-Dropdown 'tool') ──
    // v2.4: liefert die aktiven generated_tools der WebApp, damit der Admin
    // im Reward-Editor auswaehlen kann, WELCHES Tool per Punkte einloesbar ist.
    public function adminToolsList(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $tools = $this->db->query(
            "SELECT id, title, is_paid, price_eur
             FROM generated_tools
             WHERE webapp_id = ? AND status = 'active'
             ORDER BY title ASC",
            [$webapp->id]
        );
        Response::success(['tools' => $tools]);
    }

    public function adminCreateReward(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $title = trim($input['title'] ?? '');
        if (!$title) Response::error('Titel erforderlich.', 422);

        $id = $this->db->insert(
            "INSERT INTO gamification_rewards (webapp_id, title, description, points_cost, reward_type, reward_reference_id, image_url, max_redemptions, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $webapp->id, $title, $input['description'] ?? '',
                (int)($input['points_cost'] ?? 100),
                $input['reward_type'] ?? 'custom',
                $input['reward_reference_id'] ?? null,
                $input['image_url'] ?? null,
                $input['max_redemptions'] ?? null,
                (int)($input['sort_order'] ?? 0)
            ]
        );
        Response::success(['id' => $id], 'Reward erstellt.', 201);
    }

    public function adminUpdateReward(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $input = $this->json();

        $reward = $this->db->queryOne("SELECT id FROM gamification_rewards WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$reward) Response::error('Nicht gefunden.', 404);

        $fields = []; $vals = [];
        foreach (['title','description','image_url','reward_type'] as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "$f = ?"; $vals[] = $input[$f]; }
        }
        foreach (['points_cost','max_redemptions','sort_order'] as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "$f = ?"; $vals[] = $input[$f] !== null ? (int)$input[$f] : null; }
        }
        if (array_key_exists('reward_reference_id', $input)) { $fields[] = "reward_reference_id = ?"; $vals[] = $input['reward_reference_id']; }
        if (array_key_exists('status', $input)) { $fields[] = "status = ?"; $vals[] = $input['status']; }

        if (empty($fields)) Response::error('Keine Änderungen.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE gamification_rewards SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Reward aktualisiert.');
    }

    public function adminDeleteReward(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $reward = $this->db->queryOne("SELECT id FROM gamification_rewards WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$reward) Response::error('Nicht gefunden.', 404);

        $this->db->execute("DELETE FROM gamification_redemptions WHERE reward_id = ?", [$id]);
        $this->db->execute("DELETE FROM gamification_rewards WHERE id = ?", [$id]);
        Response::success(null, 'Reward gelöscht.');
    }

    // ─── ADMIN: Standard-Rewards importieren (v2.1) ─────────
    //
    // Kopiert alle aktiven Rewards aus der Master-WebApp
    // (TEMPLATE_WEBAPP_ID = 1) in die aktuelle WebApp.
    // Duplikate (gleicher title + reward_type) werden uebersprungen.
    public function adminSeedRewards(array $params): void
    {
        [$user, $webapp] = $this->auth();

        if ((int)$webapp->id === self::TEMPLATE_WEBAPP_ID) {
            Response::error('Diese Community ist bereits das Master-Template.', 422);
            return;
        }

        $templates = $this->db->query(
            "SELECT title, description, points_cost, reward_type, reward_reference_id,
                    image_url, max_redemptions, sort_order
             FROM gamification_rewards
             WHERE webapp_id = ? AND status = 'active'
             ORDER BY sort_order ASC, id ASC",
            [self::TEMPLATE_WEBAPP_ID]
        );

        $seeded = 0; $skipped = 0;
        foreach ($templates as $t) {
            $exists = $this->db->queryOne(
                "SELECT id FROM gamification_rewards
                 WHERE webapp_id = ? AND title = ? AND reward_type = ?",
                [$webapp->id, $t->title, $t->reward_type]
            );
            if ($exists) { $skipped++; continue; }

            // reward_reference_id NICHT mitkopieren — verweist auf Master-Kurs
            // und wuerde in der neuen WebApp ins Leere zeigen.
            $this->db->insert(
                "INSERT INTO gamification_rewards
                    (webapp_id, title, description, points_cost, reward_type,
                     reward_reference_id, image_url, max_redemptions, sort_order, status)
                 VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?, 'active')",
                [
                    $webapp->id, $t->title, $t->description, (int)$t->points_cost,
                    $t->reward_type, $t->image_url, $t->max_redemptions, (int)$t->sort_order
                ]
            );
            $seeded++;
        }

        Response::success(
            ['seeded' => $seeded, 'skipped' => $skipped, 'total' => count($templates)],
            "$seeded Rewards importiert" . ($skipped ? " ($skipped übersprungen, da bereits vorhanden)" : '') . '.'
        );
    }

    // ─── ADMIN: Punkte vergeben ─────────────────────────────
    public function adminAwardPoints(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $userId = (int)($input['user_id'] ?? 0);
        $points = (int)($input['points'] ?? 0);
        $reason = trim($input['reason'] ?? 'Admin-Vergabe');

        if (!$userId || !$points) Response::error('user_id und points erforderlich.', 422);

        $this->db->insert(
            "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason) VALUES (?, ?, ?, 'admin', ?)",
            [$webapp->id, $userId, abs($points), $reason]
        );
        Response::success(null, $points . ' Punkte vergeben.');
    }

    // ─── ADMIN: Leaderboard ─────────────────────────────────
    public function adminLeaderboard(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $rows = $this->db->query(
            "SELECT gp.user_id, u.name, u.email, u.avatar_url,
                    COALESCE(SUM(CASE WHEN gp.type IN ('earn','admin','refund') THEN gp.points ELSE -gp.points END), 0) as total_points
             FROM gamification_points gp
             JOIN users u ON u.id = gp.user_id
             WHERE gp.webapp_id = ?
             GROUP BY gp.user_id
             ORDER BY total_points DESC LIMIT 50",
            [$webapp->id]
        );
        Response::success(['leaderboard' => $rows]);
    }

    // ─── ADMIN: Stats ───────────────────────────────────────
    public function adminStats(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $totalRewards = $this->db->queryOne("SELECT COUNT(*) as c FROM gamification_rewards WHERE webapp_id = ?", [$webapp->id]);
        $totalRedemptions = $this->db->queryOne("SELECT COUNT(*) as c FROM gamification_redemptions WHERE webapp_id = ?", [$webapp->id]);
        $totalPointsGiven = $this->db->queryOne("SELECT COALESCE(SUM(points),0) as s FROM gamification_points WHERE webapp_id = ? AND type IN ('earn','admin')", [$webapp->id]);
        $activeMembers = $this->db->queryOne("SELECT COUNT(DISTINCT user_id) as c FROM gamification_points WHERE webapp_id = ?", [$webapp->id]);

        Response::success([
            'total_rewards' => (int)$totalRewards->c,
            'total_redemptions' => (int)$totalRedemptions->c,
            'total_points_given' => (int)$totalPointsGiven->s,
            'active_members' => (int)$activeMembers->c,
        ]);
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

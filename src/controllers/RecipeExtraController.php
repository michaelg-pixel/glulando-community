<?php
/**
 * glulando.de — RecipeExtraController v1.2 (25.07.2026)
 * v1.2: + Punkte-Kreislauf (Idee 7): fuer die erste abgehakte Mahlzeit des
 *       Tages gibt es Punkte (Default 5, per webapp_settings
 *       'mealplan_log_points' anpassbar, 0 = aus). Damit schliesst sich der
 *       Kreis: kochen -> abhaken -> Punkte -> Wochenplan freischalten.
 *       Tages-Dedup ueber gamification_points.reference_type='meal_log_day'.
 * v1.1: + Mahlzeiten-Log (Idee 5) und Ernaehrungs-Praeferenzen (Idee 6).
 * v1.0: Kuehlschrank-Treffer.
 *
 *  POST /api/v1/recipes/match      — Kuehlschrank-Treffer
 *  GET  /api/v1/recipes/log        — heutige Mahlzeiten + Tagessumme
 *  POST /api/v1/recipes/log        — Mahlzeit an/abhaken {recipe_id, slot, on}
 *  GET  /api/v1/recipes/prefs      — Ernaehrungsform + Ausschlussliste
 *  POST /api/v1/recipes/prefs      — speichern {diet, avoid}
 *
 * Das Mahlzeiten-Log liegt in einer EIGENEN Tabelle (meal_log) — das
 * bestehende Tagebuch (diary_entries, Streak-Logik, Widget, Cron) wird
 * bewusst nicht angefasst.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MealPlanService;
use Glulando\Services\RecipeMatchService;
use Glulando\Services\RecipeSpaceHelper;
use Glulando\Services\FoodPrefsHelper;
use Glulando\Services\GamificationService;

class RecipeExtraController
{
    private const LOG_POINTS_DEFAULT = 5;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** ═══ Idee 4: Kuehlschrank-Treffer ═══ */
    public function match(): void
    {
        [$uid, $wid] = $this->ctx();
        if (!$wid) return;

        $body  = json_decode(file_get_contents('php://input'), true) ?: [];
        $items = $body['items'] ?? [];
        if (!is_array($items) || !$items) { Response::success(['matches' => []]); return; }

        $clean = [];
        foreach (array_slice($items, 0, 40) as $i) {
            $s = trim((string)(is_array($i) ? ($i['name'] ?? '') : $i));
            if ($s !== '') $clean[] = mb_substr($s, 0, 60);
        }
        if (!$clean) { Response::success(['matches' => []]); return; }

        try {
            $matches = RecipeMatchService::match($clean, MealPlanService::recipes($wid), 3);
        } catch (\Throwable $e) {
            error_log('[RecipeMatch] ' . $e->getMessage());
            $matches = [];
        }
        Response::success(['matches' => $matches]);
    }

    /** ═══ Idee 5: Mahlzeiten-Log ═══ */
    public function logToday(): void
    {
        [$uid, $wid] = $this->ctx();
        if (!$wid) return;
        Response::success($this->todayData($wid, $uid));
    }

    public function logToggle(): void
    {
        [$uid, $wid] = $this->ctx();
        if (!$wid) return;

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $rid  = (int)($body['recipe_id'] ?? 0);
        $slot = mb_substr(trim((string)($body['slot'] ?? 'Mahlzeit')), 0, 30) ?: 'Mahlzeit';
        $on   = !isset($body['on']) || !empty($body['on']);
        if ($rid < 1) { Response::error('Ungültiges Rezept.', 422); return; }

        if (!$on) {
            $this->db->execute(
                "DELETE FROM meal_log WHERE user_id = ? AND webapp_id = ? AND log_date = CURDATE()
                 AND slot = ? AND recipe_id = ?",
                [$uid, $wid, $slot, $rid]
            );
            // Bereits gutgeschriebene Tagespunkte bleiben bestehen (kein Punkte-Ping-Pong).
            Response::success($this->todayData($wid, $uid), 'Eintrag entfernt');
            return;
        }

        $r = $this->recipeFacts($wid, $rid);
        if (!$r) { Response::error('Rezept nicht gefunden.', 404); return; }

        try {
            $this->db->execute(
                "INSERT IGNORE INTO meal_log (webapp_id, user_id, log_date, slot, recipe_id, title, kcal, protein, carbs, fat)
                 VALUES (?,?,CURDATE(),?,?,?,?,?,?,?)",
                [$wid, $uid, $slot, $rid, $r['title'], $r['kcal'], $r['protein'], $r['carbs'], $r['fat']]
            );
        } catch (\Throwable $e) {
            error_log('[MealLog] ' . $e->getMessage());
            Response::error('Konnte nicht gespeichert werden.', 500);
            return;
        }

        $data = $this->todayData($wid, $uid);
        $data['points_awarded'] = $this->awardDailyLogPoints($wid, $uid);
        Response::success($data, 'Gespeichert');
    }

    /** ═══ Idee 6: Praeferenzen ═══ */
    public function prefsGet(): void
    {
        [$uid, $wid] = $this->ctx();
        if (!$wid) return;
        $p = FoodPrefsHelper::load($this->db, $wid, $uid);
        $p['diets'] = FoodPrefsHelper::DIETS;
        Response::success($p);
    }

    public function prefsSave(): void
    {
        [$uid, $wid] = $this->ctx();
        if (!$wid) return;

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        try {
            $p = FoodPrefsHelper::save(
                $this->db, $wid, $uid,
                (string)($body['diet'] ?? 'standard'),
                (string)($body['avoid'] ?? '')
            );
        } catch (\Throwable $e) {
            error_log('[FoodPrefs] ' . $e->getMessage());
            Response::error('Konnte nicht gespeichert werden.', 500);
            return;
        }
        Response::success($p, 'Gespeichert');
    }

    /** ═══ Helfer ═══ */

    /** Punkte fuer die erste abgehakte Mahlzeit des Tages. 0 = nichts vergeben. */
    private function awardDailyLogPoints(int $wid, int $uid): int
    {
        try {
            $pts = self::LOG_POINTS_DEFAULT;
            $s = $this->db->queryOne(
                "SELECT setting_value FROM webapp_settings
                 WHERE webapp_id = ? AND setting_key = 'mealplan_log_points' LIMIT 1",
                [$wid]
            );
            if ($s !== null && $s->setting_value !== null && $s->setting_value !== '') {
                $pts = max(0, (int)$s->setting_value);
            }
            if ($pts < 1) return 0;

            $done = $this->db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE webapp_id = ? AND user_id = ? AND reference_type = 'meal_log_day'
                   AND DATE(created_at) = CURDATE() LIMIT 1",
                [$wid, $uid]
            );
            if ($done) return 0;

            $this->db->insert(
                "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                 VALUES (?,?,?,'earn',?,'meal_log_day',0)",
                [$wid, $uid, $pts, 'Mahlzeit aus dem Plan abgehakt']
            );
            (new GamificationService())->updateLevel($wid, $uid);
            return $pts;
        } catch (\Throwable $e) {
            error_log('[MealLogPoints] ' . $e->getMessage());
            return 0;
        }
    }

    private function todayData(int $wid, int $uid): array
    {
        $rows = $this->db->query(
            "SELECT recipe_id, slot, title, kcal, protein, carbs, fat FROM meal_log
             WHERE webapp_id = ? AND user_id = ? AND log_date = CURDATE() ORDER BY id ASC",
            [$wid, $uid]
        );
        $sum = ['kcal' => 0, 'protein' => 0, 'carbs' => 0, 'fat' => 0];
        $items = [];
        foreach ($rows as $r) {
            $items[] = [
                'recipe_id' => (int)$r->recipe_id,
                'slot'      => $r->slot,
                'title'     => $r->title,
                'kcal'      => (int)$r->kcal,
            ];
            foreach (['kcal','protein','carbs','fat'] as $k) $sum[$k] += (int)$r->$k;
        }
        return ['items' => $items, 'totals' => $sum, 'date' => date('Y-m-d')];
    }

    /** Naehrwerte + Titel eines Rezept-Posts (metadata, sonst Text-Parsing). */
    private function recipeFacts(int $wid, int $rid): ?array
    {
        $row = $this->db->queryOne(
            "SELECT id, content, metadata FROM posts WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$rid, $wid]
        );
        if (!$row) return null;

        $m   = json_decode((string)$row->metadata, true) ?: [];
        $nut = $m['nutrition'] ?? null;
        if (!$nut) {
            $p = RecipeSpaceHelper::parse((string)$row->content);
            $nut = $p['nutrition'];
        }
        $title = $m['title'] ?? '';
        if ($title === '' && preg_match('/Tagesrezept:\s*(.+)/u', (string)$row->content, $tm)) {
            $title = trim(mb_substr($tm[1], 0, 80));
        }
        if ($title === '') $title = 'Mahlzeit';

        return [
            'title'   => mb_substr($title, 0, 160),
            'kcal'    => (int)($nut['kcal'] ?? 0),
            'protein' => (int)($nut['protein'] ?? 0),
            'carbs'   => (int)($nut['carbs'] ?? 0),
            'fat'     => (int)($nut['fat'] ?? 0),
        ];
    }

    /** @return array{0:int,1:int} — bei Fehler wurde die Response bereits gesendet. */
    private function ctx(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return [0, 0]; }
        $uid = (int)$user->sub;

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            $wid = (int)($u->active_webapp_id ?? 0);
        }
        if (!$wid) {
            $w = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                 WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$uid]
            );
            $wid = (int)($w->id ?? 0);
        }
        if (!$wid) { Response::error('Keine aktive Community.', 404); return [$uid, 0]; }
        return [$uid, $wid];
    }
}

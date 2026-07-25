<?php
/**
 * glulando.de — MealPlanController v1.1 (25.07.2026)
 * v1.1: + SuperAdmin-Einstellungen direkt im Wochenplan-Sheet.
 *       config() liefert zusaetzlich is_superadmin; POST /mealplan/settings
 *       schreibt Modus + Punktepreis nach webapp_settings. Bewusst NUR fuer
 *       role='superadmin' — Tenant-Admins bekommen die Felder nicht zu sehen
 *       und koennen sie auch per Direktaufruf nicht setzen (403).
 * v1.0: Config / Generate / Liste / Detail.
 *
 * Phase 2 Tagesrezept: 7-Tage-Ernaehrungsplan aus den gesammelten Rezepten.
 *
 *  GET  /api/v1/mealplan/config    — Zugangsmodus, Punktepreis, Guthaben, Rezeptanzahl
 *  POST /api/v1/mealplan/settings  — (SuperAdmin) Modus + Punktepreis speichern
 *  POST /api/v1/mealplan/generate  — Plan erzeugen  Body: {portions, kcal_target}
 *  GET  /api/v1/mealplan/my        — eigene Plaene (letzte 10)
 *  GET  /api/v1/mealplan/{id}      — einzelnen Plan laden
 *
 * Zugangsmodell (webapp_settings):
 *   mealplan_access       = 'free' | 'points'   (Default: free)
 *   mealplan_points_cost  = int                 (Default: 100, nur bei 'points')
 * Bezahl-Monetarisierung laeuft ueber den bestehenden Space-Paywall:
 * steht der Space "Rezepte" auf paid/credits, sehen nur zahlende Mitglieder
 * die Rezepte und damit auch den Wochenplan-Button.
 *
 * Punktabzug identisch zu SpacePaymentService::unlockByPoints
 * (gamification_points, type='spend' + GamificationService::updateLevel).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MealPlanService;
use Glulando\Services\GamificationService;

class MealPlanController
{
    private const DEFAULT_COST = 100;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function config(): void
    {
        [$user, $wid] = $this->context();
        if (!$wid) return;

        $cfg = $this->accessConfig($wid);
        $balance = $this->balance($wid, (int)$user->sub);
        $count = count(MealPlanService::recipes($wid));

        Response::success([
            'access'        => $cfg['access'],
            'points_cost'   => $cfg['cost'],
            'balance'       => $balance,
            'recipe_count'  => $count,
            'min_recipes'   => 5,
            'can_generate'  => $count >= 5 && ($cfg['access'] !== 'points' || $balance >= $cfg['cost']),
            'is_superadmin' => $this->isSuperAdmin((int)$user->sub),
        ]);
    }

    /** v1.1: nur SuperAdmin. Body: {access:'free'|'points', points_cost:int} */
    public function saveSettings(): void
    {
        [$user, $wid] = $this->context();
        if (!$wid) return;
        if (!$this->isSuperAdmin((int)$user->sub)) { Response::error('Keine Berechtigung.', 403); return; }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $access = (string)($body['access'] ?? 'free');
        if (!in_array($access, ['free', 'points'], true)) $access = 'free';
        $cost = (int)($body['points_cost'] ?? self::DEFAULT_COST);
        if ($cost < 1 || $cost > 100000) $cost = self::DEFAULT_COST;

        $this->putSetting($wid, 'mealplan_access', $access);
        $this->putSetting($wid, 'mealplan_points_cost', (string)$cost);

        Response::success(['access' => $access, 'points_cost' => $cost], 'Gespeichert');
    }

    public function generate(): void
    {
        [$user, $wid] = $this->context();
        if (!$wid) return;

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $portions = (int)($body['portions'] ?? 2);
        if ($portions < 1 || $portions > 12) $portions = 2;
        $kcal = isset($body['kcal_target']) ? (int)$body['kcal_target'] : 0;
        if ($kcal < 800 || $kcal > 4000) $kcal = 0;

        $cfg = $this->accessConfig($wid);
        $userId = (int)$user->sub;
        $spent = 0;

        if ($cfg['access'] === 'points') {
            $balance = $this->balance($wid, $userId);
            if ($balance < $cfg['cost']) {
                Response::error("Nicht genug Punkte. Du hast {$balance}, benötigt werden {$cfg['cost']}.", 402);
                return;
            }
        }

        $res = MealPlanService::generate($wid, $userId, $portions, $kcal ?: null, $cfg['access'], $cfg['access'] === 'points' ? $cfg['cost'] : 0);
        if (empty($res['ok'])) {
            Response::error($res['error'] ?? 'Plan konnte nicht erstellt werden.', (int)($res['code'] ?? 500));
            return;
        }

        // Punkte erst nach erfolgreicher Generierung abziehen.
        if ($cfg['access'] === 'points') {
            try {
                $this->db->insert(
                    "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                     VALUES (?, ?, ?, 'spend', ?, 'meal_plan', ?)",
                    [$wid, $userId, $cfg['cost'], 'Ernährungsplan erstellt', $res['plan']['id']]
                );
                (new GamificationService())->updateLevel($wid, $userId);
                $spent = $cfg['cost'];
            } catch (\Throwable $e) {
                error_log('[MealPlan] Punktabzug: ' . $e->getMessage());
            }
        }

        Response::success([
            'plan'         => $res['plan'],
            'points_spent' => $spent,
            'balance'      => $this->balance($wid, $userId),
        ], 'Wochenplan erstellt', 201);
    }

    public function my(): void
    {
        [$user, $wid] = $this->context();
        if (!$wid) return;

        $rows = $this->db->query(
            "SELECT id, title, portions, kcal_target, created_at FROM meal_plans
             WHERE webapp_id = ? AND user_id = ? ORDER BY id DESC LIMIT 10",
            [$wid, (int)$user->sub]
        );
        Response::success(['plans' => array_map(fn($r) => [
            'id'          => (int)$r->id,
            'title'       => $r->title,
            'portions'    => (int)$r->portions,
            'kcal_target' => $r->kcal_target ? (int)$r->kcal_target : null,
            'created_at'  => $r->created_at,
        ], $rows)]);
    }

    public function show(array $params): void
    {
        [$user, $wid] = $this->context();
        if (!$wid) return;

        $row = $this->db->queryOne(
            "SELECT * FROM meal_plans WHERE id = ? AND user_id = ?",
            [(int)($params['id'] ?? 0), (int)$user->sub]
        );
        if (!$row) { Response::error('Plan nicht gefunden.', 404); return; }

        $days = json_decode((string)$row->days, true) ?: [];
        Response::success(['plan' => [
            'id'         => (int)$row->id,
            'title'      => $row->title,
            'tipp'       => $days['tipp'] ?? '',
            'portions'   => (int)$row->portions,
            'days'       => $days['days'] ?? [],
            'shopping'   => json_decode((string)$row->shopping, true) ?: [],
            'created_at' => $row->created_at,
        ]]);
    }

    /** ═══ Helfer ═══ */

    /** @return array{0:object,1:int} — bei Fehler wurde die Response bereits gesendet. */
    private function context(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return [(object)[], 0]; }

        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$user->sub]);
            $wid = (int)($u->active_webapp_id ?? 0);
        }
        if (!$wid) {
            $w = $this->db->queryOne(
                "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
                 WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]
            );
            $wid = (int)($w->id ?? 0);
        }
        if (!$wid) { Response::error('Keine aktive Community.', 404); return [$user, 0]; }
        return [$user, $wid];
    }

    private function isSuperAdmin(int $userId): bool
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$userId]);
        return ($u->role ?? '') === 'superadmin';
    }

    private function putSetting(int $wid, string $key, string $val): void
    {
        $row = $this->db->queryOne(
            "SELECT id FROM webapp_settings WHERE webapp_id = ? AND setting_key = ? LIMIT 1",
            [$wid, $key]
        );
        if ($row) {
            $this->db->execute("UPDATE webapp_settings SET setting_value = ? WHERE id = ?", [$val, $row->id]);
        } else {
            $this->db->insert(
                "INSERT INTO webapp_settings (webapp_id, setting_key, setting_value) VALUES (?,?,?)",
                [$wid, $key, $val]
            );
        }
    }

    /** @return array{access:string,cost:int} */
    private function accessConfig(int $wid): array
    {
        $access = 'free'; $cost = self::DEFAULT_COST;
        try {
            $rows = $this->db->query(
                "SELECT setting_key, setting_value FROM webapp_settings
                 WHERE webapp_id = ? AND setting_key IN ('mealplan_access','mealplan_points_cost')",
                [$wid]
            );
            foreach ($rows as $r) {
                if ($r->setting_key === 'mealplan_access' && in_array($r->setting_value, ['free','points'], true)) {
                    $access = $r->setting_value;
                }
                if ($r->setting_key === 'mealplan_points_cost' && (int)$r->setting_value > 0) {
                    $cost = (int)$r->setting_value;
                }
            }
        } catch (\Throwable $e) { /* Defaults */ }
        return ['access' => $access, 'cost' => $cost];
    }

    private function balance(int $wid, int $userId): int
    {
        try {
            $p = (new GamificationService())->getProfile($wid, $userId);
            return (int)($p['balance'] ?? 0);
        } catch (\Throwable $e) { return 0; }
    }
}

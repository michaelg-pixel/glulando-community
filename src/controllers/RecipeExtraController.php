<?php
/**
 * glulando.de — RecipeExtraController v1.0 (25.07.2026)
 *
 * Zusatz-Endpoints rund um die gesammelten Rezepte. Bewusst eigener
 * Controller, damit MealPlanController v1.1 unangetastet bleibt und beide
 * Dateien klein bleiben.
 *
 *  POST /api/v1/recipes/match  — Kuehlschrank-Treffer
 *      Body: {items: ["Zucchini","Tomaten", ...]}
 *      Antwort: {matches: [{id,title,have,total,percent,missing[]}]}
 *
 * Matching ist deterministisch (RecipeMatchService), kein AI-Call.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MealPlanService;
use Glulando\Services\RecipeMatchService;

class RecipeExtraController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function match(): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }

        $wid = $this->webappId((int)$user->sub);
        if (!$wid) { Response::error('Keine aktive Community.', 404); return; }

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
            $recipes = MealPlanService::recipes($wid);
            $matches = RecipeMatchService::match($clean, $recipes, 3);
        } catch (\Throwable $e) {
            error_log('[RecipeMatch] ' . $e->getMessage());
            $matches = [];
        }

        Response::success(['matches' => $matches]);
    }

    private function webappId(int $userId): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid) return $wid;
        $u = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$userId]);
        $wid = (int)($u->active_webapp_id ?? 0);
        if ($wid) return $wid;
        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$userId]
        );
        return (int)($w->id ?? 0);
    }
}

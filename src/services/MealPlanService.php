<?php
/**
 * glulando.de — MealPlanService v1.4 (30.07.2026)
 * v1.4: BUGFIX Einkaufsliste. Zutaten tauchten mehrfach auf, weil der
 *       Aggregat-Key name|unit war (9 TL Salz vs. 7 Prise Salz) und weil
 *       Namensvarianten ("Kichererbsen (aus der Dose)" /
 *       "... (aus der Dose, abgetropft)") als verschiedene Zutaten galten.
 *       Jetzt uebernimmt IngredientAggregator die Zusammenfassung inkl.
 *       Einheiten-Umrechnung (Prise/TL/EL, g/kg, ml/l).
 * v1.3: BUGFIX "0 Rezepte gesammelt". posts.metadata ist eine JSON-SPALTE —
 *       MySQL normalisiert den Inhalt zu {"type": "daily_recipe"} MIT
 *       Leerzeichen nach dem Doppelpunkt. Das Muster
 *       LIKE '%"type":"daily_recipe"%' hat deshalb NIE gematcht.
 *       Jetzt: JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.type')) = 'daily_recipe'
 *       (gleiche Projektregel wie beim DS24-Dedup).
 * v1.2: + Persoenliche Praeferenzen (FoodPrefsHelper) filtern Rezepte
 *       deterministisch, bevor die KI plant.
 * v1.1: + Einkaufsliste nach Supermarkt-Abteilung, + Meal-Prep-Hinweise.
 * v1.0: 7-Tage-Plan aus den gesammelten Rezepten.
 *
 * WICHTIG — kein Halluzinieren: die KI erfindet KEINE Rezepte. Sie bekommt die
 * Liste real vorhandener Rezept-Posts (ID, Titel, Mahlzeit, kcal, Makros) und
 * darf ausschliesslich diese IDs auf die Tage verteilen. Titel, Zutaten und
 * Naehrwerte stammen danach 1:1 aus der DB, die Einkaufsliste wird
 * deterministisch berechnet.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MealPlanService
{
    private const MIN_RECIPES = 5;
    private const MAX_RECIPES = 40;
    private const SLOTS       = ['Frühstück', 'Mittagessen', 'Abendessen'];
    private const DAYS        = ['Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag','Sonntag'];

    /** WHERE-Fragment fuer daily_recipe-Posts (JSON-Spalte, kein LIKE!). */
    public const TYPE_SQL = "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'daily_recipe'";

    /** Alle nutzbaren Rezepte einer Community (neueste zuerst). */
    public static function recipes(int $wid): array
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT id, content, metadata FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1 AND archived_at IS NULL
               AND " . self::TYPE_SQL . "
             ORDER BY id DESC LIMIT " . self::MAX_RECIPES,
            [$wid]
        );

        $out = [];
        foreach ($rows as $r) {
            $m = json_decode((string)$r->metadata, true) ?: [];
            $ings = $m['recipe']['ingredients'] ?? null;
            $nut  = $m['nutrition'] ?? null;

            if (!$ings || !$nut) {
                $p    = RecipeSpaceHelper::parse((string)$r->content);
                $ings = $ings ?: $p['ingredients'];
                $nut  = $nut  ?: $p['nutrition'];
            }
            if (empty($ings)) continue;

            $title = $m['title'] ?? '';
            if ($title === '' && preg_match('/Tagesrezept:\s*(.+)/u', (string)$r->content, $tm)) {
                $title = trim(mb_substr($tm[1], 0, 80));
            }
            if ($title === '') continue;

            $out[] = [
                'id'          => (int)$r->id,
                'title'       => $title,
                'meal'        => $m['meal'] ?? '',
                'portions'    => max(1, (int)($nut['portions'] ?? 2)),
                'kcal'        => (int)($nut['kcal'] ?? 0),
                'protein'     => (int)($nut['protein'] ?? 0),
                'carbs'       => (int)($nut['carbs'] ?? 0),
                'fat'         => (int)($nut['fat'] ?? 0),
                'ingredients' => $ings,
            ];
        }
        return $out;
    }

    /** Plan erzeugen: ['ok'=>true,'plan'=>[...]] oder ['ok'=>false,'error'=>..,'code'=>..]. */
    public static function generate(int $wid, int $userId, int $portions = 2, ?int $kcalTarget = null, string $source = 'free', int $pointsSpent = 0): array
    {
        $db      = Database::getInstance();
        $all     = self::recipes($wid);
        $prefs   = FoodPrefsHelper::load($db, $wid, $userId);
        $recipes = FoodPrefsHelper::filter($all, $prefs);

        if (count($recipes) < self::MIN_RECIPES) {
            $msg = count($all) >= self::MIN_RECIPES
                ? 'Mit deinen Ernährungs-Einstellungen passen nur ' . count($recipes) . ' der ' . count($all)
                  . ' Rezepte. Lockere die Einstellungen oder warte auf weitere Rezepte.'
                : 'Es sind erst ' . count($all) . ' Rezepte gesammelt. Ab ' . self::MIN_RECIPES
                  . ' Rezepten kann die KI einen Wochenplan bauen.';
            return ['ok' => false, 'code' => 422, 'error' => $msg];
        }

        $byId = [];
        $lines = [];
        foreach ($recipes as $r) {
            $byId[$r['id']] = $r;
            $lines[] = '#' . $r['id'] . ' | ' . $r['title']
                . ' | ' . ($r['meal'] ?: 'beliebig')
                . ' | ' . ($r['kcal'] ?: '?') . ' kcal/Portion'
                . ' | E ' . $r['protein'] . 'g / KH ' . $r['carbs'] . 'g / F ' . $r['fat'] . 'g';
        }

        $sys  = "Du bist Ernährungsberaterin und erstellst einen 7-Tage-Ernährungsplan.";
        $sys .= "\nDu darfst AUSSCHLIESSLICH die folgenden vorhandenen Rezepte verwenden (nur deren IDs):\n";
        $sys .= implode("\n", $lines);
        $sys .= "\n\nREGELN:";
        $sys .= "\n- Verwende NUR IDs aus der Liste. Erfinde keine Rezepte, keine neuen Titel.";
        $sys .= "\n- 7 Tage (Montag bis Sonntag), pro Tag die Slots: Frühstück, Mittagessen, Abendessen.";
        $sys .= "\n- Passe die Zuordnung zur Mahlzeit an (Frühstücks-Rezepte morgens usw.). Reicht die Auswahl nicht, darfst du Rezepte mehrfach verwenden — aber nie zweimal am selben Tag und möglichst nicht an zwei Tagen hintereinander.";
        if ($kcalTarget) $sys .= "\n- Zieh-Wert: ca. {$kcalTarget} kcal pro Tag. Wähle die Kombination so, dass die Tagessumme möglichst nah dran liegt.";
        $hint = FoodPrefsHelper::promptHint($prefs);
        if ($hint !== '') $sys .= "\n- Persönliche Vorgaben des Mitglieds: " . $hint;
        $sys .= "\n\nANTWORTE NUR mit reinem JSON, ohne Markdown, ohne Text davor oder danach:";
        $sys .= "\n{\"titel\":\"kurzer Plantitel\",\"tage\":[{\"tag\":\"Montag\",\"mahlzeiten\":[{\"slot\":\"Frühstück\",\"id\":123}]}],\"tipp\":\"ein kurzer Praxistipp\"}";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Erstelle den Wochenplan.']], $model, $wid, 0.6, 1500);
            $raw    = trim((string)($result['content'] ?? ''));
        } catch (\Throwable $e) {
            error_log("[MealPlan] AI wid={$wid}: " . $e->getMessage());
            return ['ok' => false, 'code' => 503, 'error' => 'Die KI ist gerade nicht erreichbar. Bitte später erneut versuchen.'];
        }

        $data = self::decodeJson($raw);
        if (!$data || empty($data['tage']) || !is_array($data['tage'])) {
            return ['ok' => false, 'code' => 502, 'error' => 'Der Plan konnte nicht gelesen werden. Bitte erneut versuchen.'];
        }

        $days = [];
        $used = [];
        foreach (array_slice($data['tage'], 0, 7) as $i => $d) {
            $meals = [];
            $sum = ['kcal' => 0, 'protein' => 0, 'carbs' => 0, 'fat' => 0];
            foreach ((array)($d['mahlzeiten'] ?? []) as $mm) {
                $rid = (int)($mm['id'] ?? 0);
                if (!isset($byId[$rid])) continue;              // Halluzination/gefiltert -> raus
                $r = $byId[$rid];
                $slot = (string)($mm['slot'] ?? '');
                if (!in_array($slot, self::SLOTS, true)) $slot = $r['meal'] ?: 'Mahlzeit';
                $meals[] = ['slot' => $slot, 'id' => $rid, 'title' => $r['title'], 'kcal' => $r['kcal']];
                foreach (['kcal','protein','carbs','fat'] as $k) $sum[$k] += (int)$r[$k];
                $used[$rid] = ($used[$rid] ?? 0) + 1;
            }
            if (!$meals) continue;
            $days[] = ['day' => self::DAYS[$i] ?? (string)($d['tag'] ?? ('Tag ' . ($i + 1))), 'meals' => $meals, 'totals' => $sum];
        }
        if (count($days) < 3) {
            return ['ok' => false, 'code' => 502, 'error' => 'Der Plan war unvollständig. Bitte erneut versuchen.'];
        }

        $shopping = self::shoppingList($byId, $used, $portions);
        $prep     = self::prepHints($byId, $days);
        $title = trim((string)($data['titel'] ?? '')) ?: 'Wochenplan';
        $tipp  = trim((string)($data['tipp'] ?? ''));

        $planId = $db->insert(
            "INSERT INTO meal_plans (webapp_id, user_id, title, kcal_target, portions, days, shopping, source, points_spent, created_at)
             VALUES (?,?,?,?,?,?,?,?,?,NOW())",
            [
                $wid, $userId, mb_substr($title, 0, 160), $kcalTarget ?: null, $portions,
                json_encode(['days' => $days, 'tipp' => $tipp, 'prep' => $prep], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($shopping, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $source, $pointsSpent,
            ]
        );

        return ['ok' => true, 'plan' => [
            'id' => (int)$planId, 'title' => $title, 'tipp' => $tipp, 'portions' => $portions,
            'days' => $days, 'prep' => $prep, 'shopping' => $shopping,
        ]];
    }

    /** Meal-Prep: mehrfach verwendete Rezepte mit ihren Tagen. */
    private static function prepHints(array $byId, array $days): array
    {
        $map = [];
        foreach ($days as $d) {
            foreach ($d['meals'] as $m) $map[(int)$m['id']][] = $d['day'];
        }
        $out = [];
        foreach ($map as $rid => $dayList) {
            if (count($dayList) < 2 || !isset($byId[$rid])) continue;
            $out[] = [
                'title' => $byId[$rid]['title'],
                'days'  => array_values(array_unique($dayList)),
                'count' => count($dayList),
            ];
        }
        usort($out, fn($a, $b) => $b['count'] <=> $a['count']);
        return array_slice($out, 0, 5);
    }

    /** Kumulierte Einkaufsliste, skaliert und nach Supermarkt-Abteilung sortiert. */
    private static function shoppingList(array $byId, array $used, int $portions): array
    {
        $items = [];
        foreach ($used as $rid => $times) {
            $r = $byId[$rid] ?? null;
            if (!$r) continue;
            $factor = ($portions / max(1, (int)$r['portions'])) * $times;
            foreach ((array)$r['ingredients'] as $ing) {
                $name = trim((string)($ing['name'] ?? ''));
                if ($name === '') continue;
                $items[] = [
                    'name'   => $name,
                    'unit'   => trim((string)($ing['unit'] ?? '')),
                    'amount' => (float)($ing['amount'] ?? 0) * $factor,
                ];
            }
        }

        $out = [];
        foreach (IngredientAggregator::aggregate($items) as $a) {
            $out[] = [
                'name'   => $a['name'],
                'unit'   => $a['unit'],
                'amount' => $a['amount'],
                'cat'    => ShoppingCategoryHelper::categorize($a['base_name'] ?? $a['name']),
            ];
        }
        usort($out, function ($x, $y) {
            $rx = ShoppingCategoryHelper::rank($x['cat']);
            $ry = ShoppingCategoryHelper::rank($y['cat']);
            return $rx === $ry ? strcmp($x['name'], $y['name']) : $rx <=> $ry;
        });
        return $out;
    }

    /** JSON aus AI-Antwort holen (auch in ```-Bloecken oder mit Text drumherum). */
    private static function decodeJson(string $raw): ?array
    {
        $raw = trim(preg_replace('/```(?:json)?/i', '', $raw));
        $d = json_decode($raw, true);
        if (is_array($d)) return $d;
        $s = strpos($raw, '{'); $e = strrpos($raw, '}');
        if ($s === false || $e === false || $e <= $s) return null;
        $d = json_decode(substr($raw, $s, $e - $s + 1), true);
        return is_array($d) ? $d : null;
    }
}

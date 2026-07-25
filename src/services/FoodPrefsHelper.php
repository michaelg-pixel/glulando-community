<?php
/**
 * glulando.de — FoodPrefsHelper v1.0 (25.07.2026)
 *
 * Idee 6/7: persoenliche Ernaehrungs-Praeferenzen (Ernaehrungsform +
 * "mag ich nicht / vertrage ich nicht"-Liste) pro Mitglied und Community.
 *
 * Der Filter arbeitet DETERMINISTISCH auf den Zutatenlisten: Rezepte mit
 * verbotenen Zutaten fliegen raus, BEVOR die KI ueberhaupt einen Plan baut.
 * Das ist verlaesslicher als eine Prompt-Bitte ("bitte kein Fleisch") und
 * kostet nichts. Zusaetzlich bekommt die KI einen kurzen Hinweistext.
 *
 * Die Schluessel der Ernaehrungsformen sind bewusst identisch zum
 * Kuehlschrank-Check (member-fridge-recipes.js), damit sich beides gleich
 * anfuehlt.
 *
 * Tabelle: member_food_prefs (webapp_id, user_id, diet, avoid).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FoodPrefsHelper
{
    public const DIETS = [
        'standard'    => 'Keine Einschränkung',
        'vegetarisch' => 'Vegetarisch',
        'vegan'       => 'Vegan',
        'lowcarb'     => 'Low Carb',
        'glutenfrei'  => 'Glutenfrei',
        'laktosefrei' => 'Laktosefrei',
    ];

    private const MEAT = [
        'fleisch','hähnchen','haehnchen','huhn','hühner','pute','rind','hack','schwein',
        'schinken','speck','wurst','salami','lachs','thunfisch','fisch','garnele',
        'kabeljau','forelle','gelatine',
    ];
    private const DAIRY = [
        'milch','quark','joghurt','skyr','sahne','schmand','butter','käse','kaese',
        'feta','mozzarella','parmesan','frischkäse','frischkaese','hüttenkäse',
    ];
    private const GLUTEN = [
        'weizen','dinkel','gerste','roggen','nudel','pasta','spaghetti','penne',
        'brot','toast','couscous','bulgur','mehl','panade','semmelbrösel',
    ];
    private const CARBS = [
        'nudel','pasta','spaghetti','penne','reis','kartoffel','brot','toast',
        'couscous','bulgur','zucker',
    ];

    /** Verbotene Stichwoerter fuer eine Ernaehrungsform. */
    public static function banned(string $diet): array
    {
        return match ($diet) {
            'vegetarisch' => self::MEAT,
            'vegan'       => array_merge(self::MEAT, self::DAIRY, ['ei','eier','honig']),
            'glutenfrei'  => self::GLUTEN,
            'laktosefrei' => self::DAIRY,
            'lowcarb'     => self::CARBS,
            default       => [],
        };
    }

    /** Praeferenzen laden. Immer ein vollstaendiges Array. */
    public static function load(Database $db, int $wid, int $userId): array
    {
        try {
            $r = $db->queryOne(
                "SELECT diet, avoid FROM member_food_prefs WHERE webapp_id = ? AND user_id = ? LIMIT 1",
                [$wid, $userId]
            );
        } catch (\Throwable $e) { $r = null; }

        $diet = $r->diet ?? 'standard';
        if (!isset(self::DIETS[$diet])) $diet = 'standard';
        return [
            'diet'  => $diet,
            'avoid' => trim((string)($r->avoid ?? '')),
        ];
    }

    public static function save(Database $db, int $wid, int $userId, string $diet, string $avoid): array
    {
        if (!isset(self::DIETS[$diet])) $diet = 'standard';
        $avoid = mb_substr(trim($avoid), 0, 500);

        $row = $db->queryOne(
            "SELECT id FROM member_food_prefs WHERE webapp_id = ? AND user_id = ? LIMIT 1",
            [$wid, $userId]
        );
        if ($row) {
            $db->execute("UPDATE member_food_prefs SET diet = ?, avoid = ? WHERE id = ?", [$diet, $avoid, $row->id]);
        } else {
            $db->insert(
                "INSERT INTO member_food_prefs (webapp_id, user_id, diet, avoid) VALUES (?,?,?,?)",
                [$wid, $userId, $diet, $avoid]
            );
        }
        return ['diet' => $diet, 'avoid' => $avoid];
    }

    /** Vom Nutzer eingetippte Ausschluesse als normalisierte Stichwortliste. */
    public static function avoidTerms(string $avoid): array
    {
        $out = [];
        foreach (preg_split('/[,;\n]+/', mb_strtolower($avoid)) as $t) {
            $t = trim($t);
            if (mb_strlen($t) >= 3) $out[] = $t;
        }
        return array_slice($out, 0, 20);
    }

    /**
     * Rezepte filtern. Gibt nur Rezepte zurueck, die zur Ernaehrungsform passen
     * und keine ausgeschlossene Zutat enthalten.
     */
    public static function filter(array $recipes, array $prefs): array
    {
        $banned = array_merge(
            self::banned($prefs['diet'] ?? 'standard'),
            self::avoidTerms((string)($prefs['avoid'] ?? ''))
        );
        if (!$banned) return $recipes;

        $out = [];
        foreach ($recipes as $r) {
            $hay = mb_strtolower($r['title'] ?? '');
            foreach ($r['ingredients'] as $ing) {
                $hay .= ' ' . mb_strtolower((string)($ing['name'] ?? ''));
            }
            $ok = true;
            foreach ($banned as $b) {
                if ($b !== '' && str_contains($hay, $b)) { $ok = false; break; }
            }
            if ($ok) $out[] = $r;
        }
        return $out;
    }

    /** Kurzer Klartext-Hinweis fuer den KI-Prompt. */
    public static function promptHint(array $prefs): string
    {
        $parts = [];
        $diet = $prefs['diet'] ?? 'standard';
        if ($diet !== 'standard') $parts[] = 'Ernährungsform: ' . (self::DIETS[$diet] ?? $diet);
        $avoid = trim((string)($prefs['avoid'] ?? ''));
        if ($avoid !== '') $parts[] = 'Nicht verwenden: ' . mb_substr($avoid, 0, 200);
        return $parts ? implode('. ', $parts) . '.' : '';
    }
}

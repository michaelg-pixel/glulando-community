<?php
/**
 * glulando.de — RecipeMatchService v1.1 (25.07.2026)
 * v1.1: BUGFIX isPantry() — der Teilstring-Vergleich lief in beide Richtungen.
 *       Dadurch galt z.B. "Kohl" als Vorratszutat, weil das normalisierte
 *       "öl" -> "ol" in "kohl" enthalten ist. Jetzt: exakte Gleichheit, oder
 *       das Vorratswort steckt in der Zutat und ist mindestens 4 Zeichen lang
 *       ("Meersalz" -> salz zaehlt weiter, "Kohl" nicht mehr).
 * v1.0: Kuehlschrank-Scan gegen die gesammelten Community-Rezepte matchen.
 *
 * Idee 4/7: Aus den erkannten Lebensmitteln wird KEIN neues Rezept generiert
 * (das macht member-fridge-recipes.js bereits per KI), sondern es werden die
 * real vorhandenen Tagesrezepte gematcht:
 *   "Zucchini-Nudeln — du hast 6 von 7 Zutaten, es fehlt nur Oregano."
 *
 * Rein deterministisch (String-Normalisierung + Teilstring-Vergleich),
 * kein AI-Call, keine Kosten, kein Halluzinationsrisiko.
 */

namespace Glulando\Services;

class RecipeMatchService
{
    /** Gilt immer als vorhanden (Vorratsschrank). */
    private const PANTRY = [
        'salz','pfeffer','öl','olivenöl','rapsöl','wasser','zucker','mehl',
        'essig','senf','oregano','thymian','basilikum','rosmarin','paprikapulver',
        'curry','kurkuma','chili','zimt','muskat','backpulver','brühe','honig',
    ];

    /**
     * @param string[] $items   Erkannte Lebensmittel aus dem Scan
     * @param array    $recipes Ergebnis von MealPlanService::recipes()
     * @return array  Top-Treffer: [{id,title,kcal,total,have,missing[],percent}]
     */
    public static function match(array $items, array $recipes, int $limit = 3): array
    {
        $have = [];
        foreach ($items as $it) {
            $n = self::norm((string)$it);
            if ($n !== '') $have[] = $n;
        }
        if (!$have) return [];

        $out = [];
        foreach ($recipes as $r) {
            $missing = [];
            $hit = 0; $total = 0;

            foreach ($r['ingredients'] as $ing) {
                $name = trim((string)($ing['name'] ?? ''));
                if ($name === '') continue;
                $n = self::norm($name);
                if ($n === '') continue;

                if (self::isPantry($n)) continue;   // weder Treffer noch Luecke
                $total++;
                if (self::found($n, $have)) $hit++;
                else $missing[] = $name;
            }

            if ($total < 1 || $hit < 1) continue;
            $out[] = [
                'id'      => $r['id'],
                'title'   => $r['title'],
                'kcal'    => $r['kcal'],
                'total'   => $total,
                'have'    => $hit,
                'missing' => array_slice($missing, 0, 6),
                'percent' => (int)round($hit / $total * 100),
            ];
        }

        usort($out, function ($a, $b) {
            return $b['percent'] === $a['percent']
                ? $b['have'] <=> $a['have']
                : $b['percent'] <=> $a['percent'];
        });
        return array_slice($out, 0, max(1, $limit));
    }

    /** Kleinschreibung, Umlaute, Fuellwoerter raus, Kernwort + Plural-Trimm. */
    private static function norm(string $s): string
    {
        $s = self::plain($s);
        $s = preg_replace('/\(.*?\)/', ' ', $s);
        $s = preg_replace('/\b(frisch|frische|klein|kleine|gross|grosse|reif|reife|bio|tk|gehackt|gehackte|passierte|geriebener|geriebene)\b/', ' ', $s);
        $s = preg_replace('/[^a-z ]/', ' ', $s);
        $s = trim(preg_replace('/\s+/', ' ', $s));
        if ($s === '') return '';

        // Laengstes Wort als Kern (z.B. "kleine zwiebel" -> "zwiebel")
        $parts = explode(' ', $s);
        usort($parts, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $core = $parts[0];

        foreach (['nen', 'en', 'er', 'n', 's'] as $suf) {
            if (mb_strlen($core) > 5 && str_ends_with($core, $suf)) {
                $core = mb_substr($core, 0, -mb_strlen($suf));
                break;
            }
        }
        return $core;
    }

    private static function plain(string $s): string
    {
        return strtr(mb_strtolower(trim($s)), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);
    }

    /**
     * v1.1: nur exakte Treffer oder ein ausreichend langes Vorratswort, das in
     * der Zutat steckt. Kein Rueckwaerts-Match mehr (fruehere Fehlklassifikation
     * von "Kohl" durch "öl").
     */
    private static function isPantry(string $norm): bool
    {
        foreach (self::PANTRY as $p) {
            $pn = self::plain($p);
            if ($norm === $pn) return true;
            if (mb_strlen($pn) >= 4 && str_contains($norm, $pn)) return true;
        }
        return false;
    }

    /** Treffer, wenn ein Scan-Begriff und die Zutat ineinander vorkommen. */
    private static function found(string $norm, array $have): bool
    {
        foreach ($have as $h) {
            if ($h === '' || mb_strlen($h) < 3) continue;
            if ($h === $norm || str_contains($h, $norm) || str_contains($norm, $h)) return true;
        }
        return false;
    }
}

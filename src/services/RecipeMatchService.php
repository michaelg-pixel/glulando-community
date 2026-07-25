<?php
/**
 * glulando.de — RecipeMatchService v1.0 (25.07.2026)
 *
 * Idee 4/7: Kuehlschrank-Scan mit den gesammelten Community-Rezepten
 * verbinden. Aus den erkannten Lebensmitteln wird KEIN neues Rezept
 * generiert (das macht member-fridge-recipes.js bereits per KI), sondern es
 * werden die real vorhandenen Tagesrezepte gematcht:
 *   "Zucchini-Nudeln — du hast 6 von 7 Zutaten, es fehlt nur Oregano."
 *
 * Rein deterministisch (String-Normalisierung + Teilstring-Vergleich),
 * kein AI-Call, keine Kosten, kein Halluzinationsrisiko.
 *
 * Vorratszutaten (Salz, Pfeffer, Oel, Wasser ...) zaehlen als vorhanden —
 * sonst wuerde jedes Rezept faelschlich als "unvollstaendig" gelten.
 */

namespace Glulando\Services;

class RecipeMatchService
{
    /** Gilt immer als vorhanden. */
    private const PANTRY = [
        'salz','pfeffer','öl','oel','olivenöl','rapsöl','wasser','zucker','mehl',
        'essig','senf','oregano','thymian','basilikum','rosmarin','paprikapulver',
        'curry','kurkuma','chili','zimt','muskat','backpulver','brühe','honig',
    ];

    /**
     * @param string[] $items  Erkannte Lebensmittel aus dem Scan
     * @param array    $recipes Ergebnis von MealPlanService::recipes()
     * @return array  Top-Treffer: [{id,title,total,have,missing[],percent}]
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

                if (self::isPantry($n)) continue;   // zaehlt weder als Treffer noch als Luecke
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

    /** Kleinschreibung, Umlaute, Plural-/Endungs-Trimm, Fuellwoerter raus. */
    private static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);
        $s = preg_replace('/\(.*?\)/', ' ', $s);
        $s = preg_replace('/\b(frisch|frische|klein|kleine|gross|grosse|reif|reife|bio|tk|gehackt|gehackte|passierte|geriebener|geriebene)\b/', ' ', $s);
        $s = preg_replace('/[^a-z ]/', ' ', $s);
        $s = trim(preg_replace('/\s+/', ' ', $s));
        if ($s === '') return '';

        // Laengstes Wort als Kern (z.B. "kleine zwiebel" -> "zwiebel")
        $parts = explode(' ', $s);
        usort($parts, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        $core = $parts[0];

        // Einfacher Plural-/Endungs-Trimm
        foreach (['nen', 'en', 'er', 'n', 's'] as $suf) {
            if (mb_strlen($core) > 5 && str_ends_with($core, $suf)) {
                $core = mb_substr($core, 0, -mb_strlen($suf));
                break;
            }
        }
        return $core;
    }

    private static function isPantry(string $norm): bool
    {
        foreach (self::PANTRY as $p) {
            $pn = strtr(mb_strtolower($p), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);
            if ($norm === $pn || str_contains($pn, $norm) || str_contains($norm, $pn)) return true;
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

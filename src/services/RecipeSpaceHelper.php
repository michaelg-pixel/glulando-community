<?php
/**
 * glulando.de — RecipeSpaceHelper v1.0 (25.07.2026)
 *
 * Helfer fuer das Tagesrezept (DailyRecipePostService ab v1.4):
 *
 *  - ensureSpace(): legt pro Community einmalig den Space "Rezepte" an und
 *    liefert dessen ID. Alle Tagesrezepte landen dort -> dauerhaft sammelbar
 *    und jederzeit abrufbar. Der Post bleibt zusaetzlich im Hauptfeed
 *    sichtbar, weil DailyRecipePostService metadata.show_in_feed=true setzt
 *    (vgl. PostController v4.17 feed()-WHERE).
 *
 *  - parse(): extrahiert Zutaten + Naehrwerte strukturiert aus dem
 *    Rezepttext. Wird in posts.metadata gespeichert und ist damit die
 *    Datenbasis fuer spaetere KI-Ernaehrungsplaene (kein Re-Parsing, kein
 *    zusaetzlicher AI-Call noetig).
 *
 *  - imagePrompt(): baut den Bild-Prompt aus dem vom Text-Modell gelieferten
 *    englischen BILDPROMPT (bevorzugt) bzw. als Fallback aus Gerichtname UND
 *    Zutatenliste. Vorher wurde nur der Titel genutzt -> das Modell malte
 *    z.B. Weizen-Spaghetti statt Zucchini-Nudeln.
 *
 * Fail-silent: bei DB-Fehlern liefert ensureSpace() null, der Post wird dann
 * wie bisher ohne space_id im Hauptfeed erstellt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RecipeSpaceHelper
{
    private const SLUG = 'rezepte';

    /** Einheiten, die nach der Zahl stehen duerfen (fuer Namens-Extraktion). */
    private const UNITS = [
        'g','kg','ml','l','el','tl','msp','prise','prisen','stück','stueck',
        'bund','dose','dosen','packung','packungen','scheibe','scheiben',
        'handvoll','zehe','zehen','becher','glas','tasse','tassen','kugel',
    ];

    /** Space "Rezepte" holen oder anlegen. Gibt space_id oder null zurueck. */
    public static function ensureSpace(Database $db, int $wid): ?int
    {
        try {
            $row = $db->queryOne(
                "SELECT id FROM community_spaces
                 WHERE webapp_id = ? AND slug = ? AND status = 'active' LIMIT 1",
                [$wid, self::SLUG]
            );
            if ($row) return (int)$row->id;

            // Admin hat den Space evtl. selbst mit anderem Slug angelegt.
            $row = $db->queryOne(
                "SELECT id FROM community_spaces
                 WHERE webapp_id = ? AND name LIKE 'Rezept%' AND status = 'active' LIMIT 1",
                [$wid]
            );
            if ($row) return (int)$row->id;

            $max = $db->queryOne(
                "SELECT COALESCE(MAX(sort_order),0) + 1 AS s FROM community_spaces WHERE webapp_id = ?",
                [$wid]
            );
            $id = $db->insert(
                "INSERT INTO community_spaces
                    (webapp_id, name, space_type, slug, description, icon, color,
                     sort_order, access_type, status, created_at)
                 VALUES (?, 'Rezepte', 'feed', ?, ?, ?, '#059669', ?, 'free', 'active', NOW())",
                [
                    $wid, self::SLUG,
                    'Alle Tagesrezepte gesammelt – jederzeit zum Nachkochen abrufbar.',
                    "\u{1F373}",
                    (int)($max->s ?? 1),
                ]
            );
            return $id ? (int)$id : null;
        } catch (\Throwable $e) {
            error_log("[RecipeSpace] ensureSpace wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Rezepttext -> ['ingredients' => [{amount,unit,name}], 'nutrition' => [...]]
     * Zutaten-Zeilen: "- 200 g Magerquark". Schritte ("1. ...") matchen nicht.
     */
    public static function parse(string $text): array
    {
        $portions = 2;
        if (preg_match('/Zutaten\s*\((?:für|fuer)\s*(\d+)/ui', $text, $m)) {
            $portions = max(1, (int)$m[1]);
        }

        $ings = [];
        foreach (preg_split('/\r?\n/', $text) as $line) {
            if (!preg_match('/^\s*[-–•]\s*(\d+(?:[.,]\d+)?)\s+(.+)$/u', trim($line), $im)) continue;
            $rest = trim($im[2]);
            $unit = '';
            $parts = preg_split('/\s+/', $rest, 2);
            if (count($parts) === 2 && in_array(mb_strtolower($parts[0]), self::UNITS, true)) {
                $unit = $parts[0];
                $rest = trim($parts[1]);
            }
            if ($rest === '') continue;
            $ings[] = [
                'amount' => (float)str_replace(',', '.', $im[1]),
                'unit'   => $unit,
                'name'   => mb_substr($rest, 0, 80),
            ];
            if (count($ings) >= 15) break;
        }

        $n = ['portions' => $portions];
        if (preg_match('/(\d{2,4})\s*kcal/ui', $text, $m))               $n['kcal']    = (int)$m[1];
        if (preg_match('/(\d{1,3})\s*g\s*Eiwei/ui', $text, $m))          $n['protein'] = (int)$m[1];
        if (preg_match('/(\d{1,3})\s*g\s*Kohlenhydrat/ui', $text, $m))   $n['carbs']   = (int)$m[1];
        if (preg_match('/(\d{1,3})\s*g\s*Fett/ui', $text, $m))           $n['fat']     = (int)$m[1];

        return ['ingredients' => $ings, 'nutrition' => $n];
    }

    /**
     * Bild-Prompt. $aiPrompt = englische Kurzbeschreibung des fertigen
     * Gerichts (vom Text-Modell geliefert) — praeziser als jede Heuristik.
     */
    public static function imagePrompt(string $title, array $ings, ?string $aiPrompt = null): string
    {
        $dish = trim((string)$aiPrompt);
        if ($dish === '' || mb_strlen($dish) < 12) $dish = 'the German dish "' . $title . '"';

        $names = [];
        foreach (array_slice($ings, 0, 8) as $i) {
            $nm = trim((string)($i['name'] ?? ''));
            if ($nm !== '') $names[] = $nm;
        }

        $p = 'Appetizing professional food photography of ' . $dish . '. ';
        if ($names) {
            $p .= 'The plate contains ONLY these ingredients: ' . implode(', ', $names) . '. ';
            $p .= 'Do not add or substitute any other food — especially no wheat pasta, '
                . 'no bread, no rice, no potatoes, no meat and no cheese unless listed above. ';
        }
        $p .= 'Healthy, light, fresh home-cooked meal on a rustic plate, natural daylight, '
            . 'top-down or 45-degree angle, shallow depth of field. '
            . 'No text overlay, no watermarks, no people, no hands. High quality, realistic.';

        return $p;
    }
}

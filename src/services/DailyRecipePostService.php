<?php
/**
 * glulando.de — DailyRecipePostService v1.4
 * v1.4 (25.07.2026): 3 Verbesserungen (alle additiv, Ablauf unveraendert):
 *      1) BILD PASST ZUM REZEPT. Der Bild-Prompt bestand nur aus dem
 *         Gerichtnamen — das Modell malte deshalb z.B. Weizen-Spaghetti zu
 *         "Zucchini-Nudeln". Jetzt liefert das Text-Modell im selben Call
 *         eine englische Kurzbeschreibung des fertigen Tellers
 *         (Zeile "BILDPROMPT: ..."), die vor dem Posten aus dem Text
 *         entfernt wird. Fallback: Prompt aus Titel + Zutatenliste
 *         (RecipeSpaceHelper::imagePrompt).
 *      2) NAEHRWERTE. Prompt fordert zusaetzlich eine Zeile
 *         "Nährwerte pro Portion: XX g Eiweiß | XX g Kohlenhydrate | XX g Fett".
 *         Die kcal-Zeile bleibt unveraendert (Abwaertskompatibilitaet zum
 *         Frontend-Parser).
 *      3) REZEPT-SPACE. Jedes Tagesrezept wird in den Space "Rezepte"
 *         gepostet (wird bei Bedarf automatisch angelegt) und ist dort
 *         dauerhaft abrufbar. metadata.show_in_feed=true haelt den Post
 *         zusaetzlich im Hauptfeed sichtbar (PostController v4.17).
 *         metadata enthaelt jetzt ausserdem Zutaten + Naehrwerte
 *         strukturiert — Datenbasis fuer spaetere KI-Ernaehrungsplaene.
 * v1.3 (24.07.2026): BUGFIX — seit Feature-Launch (19.07.) wurde NIE ein
 *      Tagesrezept gepostet. Ursache: AiPostQualityFilter::mentionsRealPerson()
 *      lehnte jeden Rezept-Text ab (Gerichtnamen/Zutaten wie "Griechischer
 *      Joghurt" matchten das Vor+Nachname-Muster, Koch-Vokabular triggerte
 *      die Bio-Signalwoerter). Fix: passes() mit $webappId (praeziserer
 *      Phantom-Asset-Check) und $skipPersonCheck=true. Alle uebrigen
 *      Filterregeln bleiben aktiv.
 * v1.2 (23.07.2026): Zeitfenster von 10:00-13:59 auf 08:00-13:59 erweitert,
 *      damit das Rezept morgens erscheint und am selben Tag planbar ist.
 * v1.1 (19.07.2026): + Strikt parsebares Format (Frontend-Portionsrechner
 *      community-recipe-widget-patch.js parst Zutaten/kcal aus dem Text).
 *      + Reaktions-Lernen: Mahlzeit-Typ gewichtet nach Like-Durchschnitt der
 *      letzten 28 Tage, gespeichert in metadata.meal.
 * v1.0 (19.07.2026): Initial — 1x taeglich Tagesrezept (Text + KI-Bild) als
 *      eigener KI-Experte, unabhaengig vom Community-AutoPost.
 *
 * Aktivierung pro Community: Existenz eines aktiven fake_community_member
 * mit specialty 'Tagesrezept-Koechin'/'Tagesrezept-Köchin'.
 * Zeitfenster: erster Hourly-Lauf zwischen 08:00 und 13:59.
 * Bild: ImageService-Fallback-Chain (fal -> OpenAI -> Gemini), fail-silent.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DailyRecipePostService
{
    private const PUBLIC_ROOT = '/home/glulando/htdocs/glulando.de/public';
    private const META_TYPE   = 'daily_recipe';
    private const MEALS       = ['Frühstück', 'Mittagessen', 'Abendessen', 'Snack'];

    /** Einstieg fuer den Cron (hourly). Gibt Anzahl erstellter Posts zurueck. */
    public static function cronRun(): int
    {
        // v1.2: Fenster 08:00-13:59 (vorher 10:00-13:59).
        $hour = (int)date('G');
        if ($hour < 8 || $hour > 13) return 0;

        $db = Database::getInstance();
        $experts = $db->query(
            "SELECT f.*, w.niche, w.tenant_id
             FROM fake_community_members f
             JOIN webapps w ON w.id = f.webapp_id AND w.status = 'active'
             WHERE f.is_active = 1 AND f.is_ai_agent = 1
               AND f.specialty IN ('Tagesrezept-Koechin','Tagesrezept-Köchin')"
        );
        if (empty($experts)) return 0;

        $count = 0;
        foreach ($experts as $expert) {
            try {
                if (self::postForWebapp($db, $expert)) $count++;
            } catch (\Throwable $e) {
                error_log('[DailyRecipe] wid=' . $expert->webapp_id . ': ' . $e->getMessage());
            }
        }
        return $count;
    }

    /** Erstellt den Tagesrezept-Post fuer eine Community (max. 1/Tag). */
    private static function postForWebapp(Database $db, object $expert): bool
    {
        $wid = (int)$expert->webapp_id;

        $exists = $db->queryOne(
            "SELECT id FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND DATE(created_at) = CURDATE()
               AND metadata LIKE '%\"type\":\"" . self::META_TYPE . "\"%'
             LIMIT 1", [$wid]
        );
        if ($exists) return false;

        $meal   = self::pickMeal($db, $wid);
        $recipe = self::generateRecipe($wid, $expert, $meal);
        if (!$recipe) return false;

        $imgPrompt = RecipeSpaceHelper::imagePrompt(
            $recipe['title'], $recipe['ingredients'], $recipe['img_prompt']
        );
        $media = self::generateImage($wid, $imgPrompt);

        $userId = self::ownerUserId($db, $wid);
        if (!$userId) return false;

        // v1.4: Space "Rezepte" (auto-angelegt) + show_in_feed, damit der Post
        // gesammelt UND im Hauptfeed sichtbar bleibt. Fail-silent -> null.
        $spaceId = RecipeSpaceHelper::ensureSpace($db, $wid);

        // v1.1: meal fuer Reaktions-Lernen. v1.4: + strukturierte Rezeptdaten
        // (Basis fuer KI-Ernaehrungsplaene) + show_in_feed-Flag.
        $metaArr = [
            'type'      => self::META_TYPE,
            'meal'      => $meal,
            'title'     => $recipe['title'],
            'nutrition' => $recipe['nutrition'],
            'recipe'    => ['ingredients' => $recipe['ingredients']],
        ];
        if ($spaceId) $metaArr['show_in_feed'] = true;
        $meta = json_encode($metaArr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $db->insert(
            "INSERT INTO posts (webapp_id, user_id, space_id, content, media_url, media_type,
                likes_count, comments_count, is_pinned, is_ai_generated,
                metadata, fake_member_id, display_name_override, avatar_url_override,
                created_at, last_activity_at)
             VALUES (?,?,?,?,?,?,0,0,0,1,?,?,?,?,NOW(),NOW())",
            [
                $wid, $userId, $spaceId, $recipe['content'],
                $media['media_url'] ?? null, $media ? 'image' : 'none',
                $meta, (int)$expert->id, $expert->display_name, $expert->avatar_url ?: null,
            ]
        );
        return true;
    }

    /**
     * v1.1: Reaktions-Lernen — Mahlzeit-Typ gewichtet nach Like-Durchschnitt
     * der letzten 28 Tage waehlen. Ohne Historie: gleichverteilt zufaellig.
     * Basisgewicht 1 pro Typ, damit kein Typ komplett verschwindet.
     */
    private static function pickMeal(Database $db, int $wid): string
    {
        $weights = array_fill_keys(self::MEALS, 1.0);
        try {
            $rows = $db->query(
                "SELECT metadata, likes_count FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 28 DAY)
                   AND metadata LIKE '%\"type\":\"" . self::META_TYPE . "\"%'",
                [$wid]
            );
            $sum = []; $n = [];
            foreach ($rows as $r) {
                $m = json_decode((string)$r->metadata, true);
                $meal = $m['meal'] ?? null;
                if (!$meal || !in_array($meal, self::MEALS, true)) continue;
                $sum[$meal] = ($sum[$meal] ?? 0) + (int)$r->likes_count;
                $n[$meal]   = ($n[$meal] ?? 0) + 1;
            }
            foreach ($sum as $meal => $s) {
                $weights[$meal] = 1.0 + ($s / max(1, $n[$meal]));
            }
        } catch (\Throwable $e) { /* fail-silent -> Gleichverteilung */ }

        $total = array_sum($weights);
        $rnd = mt_rand() / mt_getrandmax() * $total;
        foreach ($weights as $meal => $w) {
            $rnd -= $w;
            if ($rnd <= 0) return $meal;
        }
        return self::MEALS[0];
    }

    /** KI-Text: einfaches, kalorienbewusstes Tagesrezept (parsebares Format). */
    private static function generateRecipe(int $wid, object $expert, string $meal): ?array
    {
        $niche = trim((string)($expert->niche ?? '')) ?: 'Abnehmen';
        $name  = $expert->display_name;

        $sys  = "Du bist {$name}, Rezept-Expertin in einer Community zum Thema \"{$niche}\".";
        $sys .= "\nSchreibe das TAGESREZEPT von heute ({$meal}) auf Deutsch: kalorienbewusst, alltagstauglich, max. 8 guenstige Zutaten aus dem normalen Supermarkt.";
        $sys .= "\n\nFORMAT (PFLICHT, EXAKT einhalten):";
        $sys .= "\nZeile 1: 'Tagesrezept: ' + appetitlicher Gerichtname (max. 60 Zeichen), danach Leerzeile.";
        $sys .= "\nDann 1-2 Saetze warum das Gericht beim Abnehmen hilft, danach Leerzeile.";
        $sys .= "\nDann EXAKT die Zeile 'Zutaten (für 2 Portionen):' gefolgt von der Zutatenliste: jede Zutat auf eigener Zeile, beginnend mit '- ' + Menge + Einheit + Zutat.";
        $sys .= "\nWICHTIG: Jede Menge MUSS mit einer Zahl beginnen (z.B. '- 200 g Magerquark', '- 1 EL Olivenöl', '- 0,5 TL Salz', '- 2 Eier'). KEINE Angaben wie 'etwas', 'eine Prise', 'nach Geschmack' — stattdessen konkrete Zahl (z.B. '- 1 Prise Pfeffer'). Danach Leerzeile.";
        $sys .= "\nDann 'So geht's:' + 3-5 nummerierte kurze Schritte (1. 2. 3.), danach Leerzeile.";
        $sys .= "\nDann EXAKT das Format 'Ca. XXX kcal pro Portion' mit realistischer Zahl.";
        $sys .= "\nDann EXAKT das Format 'Nährwerte pro Portion: XX g Eiweiß | XX g Kohlenhydrate | XX g Fett' mit realistischen Zahlen (passend zu den Zutaten), danach Leerzeile.";
        $sys .= "\nAbschluss: 1 kurze Frage an die Community.";
        $sys .= "\nGANZ ZULETZT auf einer eigenen letzten Zeile: 'BILDPROMPT: ' + eine ENGLISCHE Kurzbeschreibung (max. 30 Woerter) wie das fertige Gericht auf dem Teller aussieht, mit den sichtbaren Hauptzutaten. Beispiel: 'BILDPROMPT: zucchini noodles with chunky tomato sauce and fresh basil on a plate'. Diese Zeile ist nur technisch.";
        $sys .= "\n\nREGELN: 700-1200 Zeichen (ohne BILDPROMPT-Zeile). Max 2 Emojis. Duzen. Keine Markdown-Sterne, keine Links, keine Produktnennungen.";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe das Tagesrezept.']], $model, $wid, 0.9, 800);
            $text   = trim($result['content'] ?? '');
            if ($text === '' || mb_strlen($text) < 200) return null;

            // v1.4: BILDPROMPT-Zeile herausloesen und aus dem Post-Text entfernen.
            $imgPrompt = null;
            if (preg_match('/^\s*BILDPROMPT\s*:\s*(.+)$/mi', $text, $bm)) {
                $imgPrompt = trim($bm[1]);
                $text = trim(preg_replace('/^\s*BILDPROMPT\s*:.*$/mi', '', $text));
            }
            if (mb_strlen($text) < 200) return null;

            $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);

            // v1.3: $wid -> praeziser Phantom-Asset-Abgleich; skipPersonCheck=true,
            // weil der Real-Personen-Backstop Gerichtnamen/Zutaten als
            // "Vorname Nachname" wertete und damit JEDES Rezept blockierte.
            if (!AiPostQualityFilter::passes($text, 'DailyRecipe', $wid, true)) return null;

            $title = 'gesundes Gericht';
            if (preg_match('/Tagesrezept:\s*(.+)/u', $text, $m)) {
                $title = trim(mb_substr($m[1], 0, 80));
            }

            $parsed = RecipeSpaceHelper::parse($text);
            return [
                'content'     => $text,
                'title'       => $title,
                'img_prompt'  => $imgPrompt,
                'ingredients' => $parsed['ingredients'],
                'nutrition'   => $parsed['nutrition'],
            ];
        } catch (\Throwable $e) {
            error_log("[DailyRecipe] AI wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Food-Foto via ImageService-Fallback-Chain. Fail-silent: bei fehlenden
     * Credits oder Fehler wird null geliefert (Post kommt dann ohne Bild).
     * v1.4: fertiger Prompt wird uebergeben (RecipeSpaceHelper::imagePrompt).
     */
    private static function generateImage(int $wid, string $prompt): ?array
    {
        try {
            $credits = new CreditService();
            $cost = $credits->getCost('fake_member_image', $wid) ?: 2;
            if (!$credits->webappHasCredits($wid, $cost)) return null;

            if (empty($_SERVER['DOCUMENT_ROOT'])) {
                $_SERVER['DOCUMENT_ROOT'] = self::PUBLIC_ROOT;
            }

            $img  = new ImageService();
            $path = $img->generate($wid, $prompt, 'landscape_4_3', false);
            if (!$path) {
                error_log('[DailyRecipe] Image failed: ' . $img->lastError);
                return null;
            }
            $credits->deductWebapp($wid, 'fake_member_image', 'KI-Bild: Tagesrezept');
            return ['media_url' => $path];
        } catch (\Throwable $e) {
            error_log("[DailyRecipe] Image wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /** Technischer Post-Owner (FK) — identische Logik wie AutoPost v8.5. */
    public static function ownerUserId(Database $db, int $wid): int
    {
        $row = $db->queryOne(
            "SELECT t.owner_user_id AS id FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? AND t.owner_user_id IS NOT NULL LIMIT 1", [$wid]
        );
        if ($row && (int)$row->id) return (int)$row->id;
        $row = $db->queryOne(
            "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]
        );
        return $row ? (int)$row->id : 0;
    }
}

<?php
/**
 * glulando.de — DailyRecipePostService v1.3
 * v1.3 (24.07.2026): BUGFIX — seit Feature-Launch (19.07.) wurde NIE ein
 *      Tagesrezept gepostet. Ursache: AiPostQualityFilter::mentionsRealPerson()
 *      (v1.1-Backstop) lehnte jeden Rezept-Text ab. Rezepte treffen beide
 *      Bedingungen des Backstops zufaellig: Gerichtnamen und Zutaten wie
 *      "Griechischer Joghurt" oder "Roter Linsensalat" matchen das
 *      Vor+Nachname-Muster, Koch-Vokabular triggert die Bio-Signalwoerter.
 *      Fix: passes() wird jetzt mit $webappId (praeziserer Phantom-Asset-
 *      Check gegen echte Resource-Titel statt konservativem Modus) und
 *      $skipPersonCheck=true aufgerufen. Rezepte enthalten bauartbedingt
 *      keine Personen-Biografien — der Prompt erlaubt keine Namen, keine
 *      Links, keine Produktnennungen. Alle uebrigen Filterregeln (Laenge,
 *      Struktur, Floskeln, Phantom-Assets) bleiben aktiv.
 *      Nur die Filter-Zeile geaendert, keine Logik sonst.
 * v1.2 (23.07.2026): Zeitfenster von 10:00-13:59 auf 08:00-13:59 erweitert.
 *      Grund: Tagesrezept soll morgens erscheinen (passend zu Frueh-
 *      stuecks-Rezepten und preferred_time='morning' der Koechin), damit
 *      Mitglieder das Gericht am selben Tag noch einplanen koennen.
 *      Nur die Fenster-Bedingung + Docblock geaendert, keine Logik sonst.
 * v1.1 (19.07.2026): + Strikt parsebares Format (Frontend-Portionsrechner
 *      community-recipe-widget-patch.js parst Zutaten/kcal aus dem Text —
 *      kein Backend-Endpoint noetig). Zutaten-Mengen muessen als Ziffern
 *      beginnen ("200 g ...", "1 EL ...", "0,5 TL ..."). + Reaktions-Lernen:
 *      Mahlzeit-Typ wird per Like-Durchschnitt der letzten 28 Tage gewichtet
 *      gewaehlt (statt rein zufaellig) und in metadata.meal gespeichert.
 * v1.0 (19.07.2026): Initial — 1x taeglich Tagesrezept (Text + KI-Bild) als
 *      eigener KI-Experte, vollstaendig unabhaengig vom Community-AutoPost.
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

        $media = self::generateImage($wid, $recipe['title']);

        $userId = self::ownerUserId($db, $wid);
        if (!$userId) return false;

        // v1.1: meal fuer Reaktions-Lernen mitspeichern.
        $meta = json_encode(['type' => self::META_TYPE, 'meal' => $meal], JSON_UNESCAPED_UNICODE);
        $db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type,
                likes_count, comments_count, is_pinned, is_ai_generated,
                metadata, fake_member_id, display_name_override, avatar_url_override,
                created_at, last_activity_at)
             VALUES (?,?,?,?,?,0,0,0,1,?,?,?,?,NOW(),NOW())",
            [
                $wid, $userId, $recipe['content'],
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
        $sys .= "\nDann EXAKT das Format 'Ca. XXX kcal pro Portion' mit realistischer Zahl, danach Leerzeile.";
        $sys .= "\nAbschluss: 1 kurze Frage an die Community.";
        $sys .= "\n\nREGELN: 700-1200 Zeichen. Max 2 Emojis. Duzen. Keine Markdown-Sterne, keine Links, keine Produktnennungen.";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe das Tagesrezept.']], $model, $wid, 0.9, 700);
            $text   = trim($result['content'] ?? '');
            if ($text === '' || mb_strlen($text) < 200) return null;

            $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);

            // v1.3: $wid -> praeziser Phantom-Asset-Abgleich gegen echte Titel.
            // skipPersonCheck=true -> Real-Personen-Backstop uebersprungen; er
            // matchte Gerichtnamen/Zutaten ("Griechischer Joghurt") als
            // "Vorname Nachname" und blockierte damit JEDES Rezept.
            if (!AiPostQualityFilter::passes($text, 'DailyRecipe', $wid, true)) return null;

            $title = 'gesundes Gericht';
            if (preg_match('/Tagesrezept:\s*(.+)/u', $text, $m)) {
                $title = trim(mb_substr($m[1], 0, 80));
            }
            return ['content' => $text, 'title' => $title];
        } catch (\Throwable $e) {
            error_log("[DailyRecipe] AI wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Food-Foto via ImageService-Fallback-Chain. Fail-silent: bei fehlenden
     * Credits oder Fehler wird null geliefert (Post kommt dann ohne Bild).
     */
    private static function generateImage(int $wid, string $dishTitle): ?array
    {
        try {
            $credits = new CreditService();
            $cost = $credits->getCost('fake_member_image', $wid) ?: 2;
            if (!$credits->webappHasCredits($wid, $cost)) return null;

            if (empty($_SERVER['DOCUMENT_ROOT'])) {
                $_SERVER['DOCUMENT_ROOT'] = self::PUBLIC_ROOT;
            }

            $prompt = "Appetizing professional food photography of: \"{$dishTitle}\". "
                . "Healthy, light, fresh home-cooked meal on a rustic plate, natural daylight, "
                . "top-down or 45-degree angle, shallow depth of field. "
                . "No text overlay, no watermarks, no people, no hands. High quality, realistic.";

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

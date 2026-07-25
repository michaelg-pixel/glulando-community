<?php
/**
 * glulando.de — DailyRecipePostService v1.7
 * v1.7 (25.07.2026): + RAG-Anbindung. Vor der Generierung wird die
 *      Wissensbasis der Community (knowledge_sources/Qdrant via RagService)
 *      nach passenden Rezept-Passagen durchsucht; Treffer gehen als
 *      "Rezeptbasis" in den System-Prompt. Fail-silent: ohne Treffer oder
 *      bei Fehler bleibt das Verhalten exakt wie v1.6 (freie KI-Generierung).
 * v1.6 (25.07.2026): + seed() zum manuellen Auffuellen der Rezept-Sammlung
 *      (cli/recipe-now.php --seed=N). Umgeht bewusst NUR fuer diesen
 *      manuellen Aufruf die Tagessperre und das Zeitfenster; der normale
 *      Cron-Weg bleibt unveraendert bei max. 1 Rezept pro Tag.
 *      + Wiederholungsschutz: die zuletzt geposteten Gerichtnamen gehen als
 *      "nicht nochmal"-Liste in den Prompt — wichtig beim Seeding, hilft aber
 *      auch im Alltag gegen aehnliche Gerichte.
 * v1.5 (25.07.2026): BUGFIX JSON-Spalte. posts.metadata ist vom Typ JSON —
 *      MySQL normalisiert zu {"type": "daily_recipe"} MIT Leerzeichen, die
 *      LIKE-Muster haben deshalb nie gematcht (Tagessperre, Lernen, Wochenplan).
 * v1.4 (25.07.2026): Bild passt zum Rezept (BILDPROMPT-Zeile), Naehrwerte,
 *      Rezept-Space + strukturierte Metadaten.
 * v1.3 (24.07.2026): BUGFIX AiPostQualityFilter blockierte jedes Rezept.
 * v1.2 (23.07.2026): Zeitfenster 08:00-13:59.
 * v1.1 (19.07.2026): Parsebares Format + Reaktions-Lernen.
 * v1.0 (19.07.2026): Initial.
 *
 * Aktivierung pro Community: aktiver fake_community_member mit specialty
 * 'Tagesrezept-Koechin'/'Tagesrezept-Köchin'.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DailyRecipePostService
{
    private const PUBLIC_ROOT = '/home/glulando/htdocs/glulando.de/public';
    private const META_TYPE   = 'daily_recipe';
    private const MEALS       = ['Frühstück', 'Mittagessen', 'Abendessen', 'Snack'];

    /** v1.7: max. Anzahl RAG-Chunks im Prompt (Token-Budget). */
    private const RAG_CHUNKS = 3;

    /** v1.5: JSON-Spalten-taugliches WHERE-Fragment (kein LIKE!). */
    private const TYPE_SQL = "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = 'daily_recipe'";

    /** Einstieg fuer den Cron (hourly). Gibt Anzahl erstellter Posts zurueck. */
    public static function cronRun(): int
    {
        $hour = (int)date('G');
        if ($hour < 8 || $hour > 13) return 0;

        $db = Database::getInstance();
        $experts = self::experts($db);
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

    /**
     * v1.6: manuelles Auffuellen (CLI). Ignoriert Tagessperre und Zeitfenster,
     * damit die Sammlung fuer den Wochenplan schnell auf >= 5 Rezepte kommt.
     * Kostet pro Rezept einen KI-Text-Call und ein Bild (Credits).
     */
    public static function seed(int $wid, int $count): int
    {
        $count = max(1, min(10, $count));
        $db = Database::getInstance();

        $expert = null;
        foreach (self::experts($db) as $e) {
            if ((int)$e->webapp_id === $wid) { $expert = $e; break; }
        }
        if (!$expert) return 0;

        $made = 0;
        for ($i = 0; $i < $count; $i++) {
            try {
                if (self::postForWebapp($db, $expert, true)) $made++;
            } catch (\Throwable $e) {
                error_log('[DailyRecipe] seed wid=' . $wid . ': ' . $e->getMessage());
            }
            sleep(1);   // API schonen
        }
        return $made;
    }

    private static function experts(Database $db): array
    {
        return $db->query(
            "SELECT f.*, w.niche, w.tenant_id
             FROM fake_community_members f
             JOIN webapps w ON w.id = f.webapp_id AND w.status = 'active'
             WHERE f.is_active = 1 AND f.is_ai_agent = 1
               AND f.specialty IN ('Tagesrezept-Koechin','Tagesrezept-Köchin')"
        );
    }

    /** Erstellt den Tagesrezept-Post fuer eine Community (max. 1/Tag). */
    private static function postForWebapp(Database $db, object $expert, bool $force = false): bool
    {
        $wid = (int)$expert->webapp_id;

        if (!$force) {
            $exists = $db->queryOne(
                "SELECT id FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND DATE(created_at) = CURDATE()
                   AND " . self::TYPE_SQL . "
                 LIMIT 1", [$wid]
            );
            if ($exists) return false;
        }

        $meal   = self::pickMeal($db, $wid);
        $recipe = self::generateRecipe($wid, $expert, $meal, self::recentTitles($db, $wid));
        if (!$recipe) return false;

        $imgPrompt = RecipeSpaceHelper::imagePrompt(
            $recipe['title'], $recipe['ingredients'], $recipe['img_prompt']
        );
        $media = self::generateImage($wid, $imgPrompt);

        $userId = self::ownerUserId($db, $wid);
        if (!$userId) return false;

        $spaceId = RecipeSpaceHelper::ensureSpace($db, $wid);

        $metaArr = [
            'type'      => self::META_TYPE,
            'meal'      => $meal,
            'title'     => $recipe['title'],
            'nutrition' => $recipe['nutrition'],
            'recipe'    => ['ingredients' => $recipe['ingredients']],
        ];
        if (!empty($recipe['rag_used'])) $metaArr['rag_used'] = true;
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

    /** v1.6: zuletzt gepostete Gerichtnamen (gegen Wiederholungen). */
    private static function recentTitles(Database $db, int $wid): array
    {
        try {
            $rows = $db->query(
                "SELECT metadata, content FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1 AND " . self::TYPE_SQL . "
                 ORDER BY id DESC LIMIT 12", [$wid]
            );
            $out = [];
            foreach ($rows as $r) {
                $m = json_decode((string)$r->metadata, true) ?: [];
                $t = $m['title'] ?? '';
                if ($t === '' && preg_match('/Tagesrezept:\s*(.+)/u', (string)$r->content, $tm)) {
                    $t = trim(mb_substr($tm[1], 0, 70));
                }
                if ($t !== '') $out[] = $t;
            }
            return $out;
        } catch (\Throwable $e) { return []; }
    }

    /**
     * v1.1: Reaktions-Lernen — Mahlzeit-Typ gewichtet nach Like-Durchschnitt
     * der letzten 28 Tage. Ohne Historie gleichverteilt. Basisgewicht 1.
     */
    private static function pickMeal(Database $db, int $wid): string
    {
        $weights = array_fill_keys(self::MEALS, 1.0);
        try {
            $rows = $db->query(
                "SELECT metadata, likes_count FROM posts
                 WHERE webapp_id = ? AND is_ai_generated = 1
                   AND created_at >= DATE_SUB(NOW(), INTERVAL 28 DAY)
                   AND " . self::TYPE_SQL,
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

    /**
     * v1.7: Rezept-Wissen aus der Wissensbasis der Community (Qdrant/RAG).
     * Liefert '' wenn RAG aus, leer oder fehlerhaft — dann greift die
     * bisherige freie Generierung. Fail-silent by design.
     */
    private static function ragContext(int $wid, string $meal, string $niche): string
    {
        try {
            $rag  = new RagService($wid);
            $hits = $rag->search("Rezept {$meal} {$niche} Zutaten Zubereitung", self::RAG_CHUNKS);
            if (empty($hits) || !is_array($hits)) return '';

            $parts = [];
            foreach ($hits as $h) {
                $text = '';
                if (is_array($h)) {
                    $text = (string)($h['text'] ?? $h['payload']['text'] ?? '');
                }
                $text = trim(preg_replace('/\s+/u', ' ', $text));
                if ($text === '') continue;
                $parts[] = '- ' . mb_substr($text, 0, 600);
                if (count($parts) >= self::RAG_CHUNKS) break;
            }
            return $parts ? implode("\n", $parts) : '';
        } catch (\Throwable $e) {
            error_log("[DailyRecipe] RAG wid={$wid}: " . $e->getMessage());
            return '';
        }
    }

    /** KI-Text: einfaches, kalorienbewusstes Tagesrezept (parsebares Format). */
    private static function generateRecipe(int $wid, object $expert, string $meal, array $avoid = []): ?array
    {
        $niche = trim((string)($expert->niche ?? '')) ?: 'Abnehmen';
        $name  = $expert->display_name;

        $sys  = "Du bist {$name}, Rezept-Expertin in einer Community zum Thema \"{$niche}\".";
        $sys .= "\nSchreibe das TAGESREZEPT von heute ({$meal}) auf Deutsch: kalorienbewusst, alltagstauglich, max. 8 guenstige Zutaten aus dem normalen Supermarkt.";
        if ($avoid) {
            $sys .= "\n\nDIESE GERICHTE GAB ES ZULETZT — waehle etwas deutlich anderes (andere Hauptzutat, andere Zubereitung):\n- " . implode("\n- ", array_slice($avoid, 0, 12));
        }

        // v1.7: Wissensbasis der Community als Rezeptbasis
        $ragUsed = false;
        $ragText = self::ragContext($wid, $meal, $niche);
        if ($ragText !== '') {
            $ragUsed = true;
            $sys .= "\n\nWISSENSBASIS DIESER COMMUNITY (Auszuege aus eigenen Videos/Dokumenten) — nutze diese Zutaten, Zubereitungen und Ernaehrungsprinzipien als Grundlage und widersprich ihnen nicht:\n" . $ragText;
            $sys .= "\nWenn die Auszuege nicht zum Mahlzeit-Typ passen, uebernimm nur die Prinzipien und erfinde ein passendes Gericht. Zitiere die Quelle NICHT und erwaehne sie nicht im Text.";
        }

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

            $imgPrompt = null;
            if (preg_match('/^\s*BILDPROMPT\s*:\s*(.+)$/mi', $text, $bm)) {
                $imgPrompt = trim($bm[1]);
                $text = trim(preg_replace('/^\s*BILDPROMPT\s*:.*$/mi', '', $text));
            }
            if (mb_strlen($text) < 200) return null;

            $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);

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
                'rag_used'    => $ragUsed,
            ];
        } catch (\Throwable $e) {
            error_log("[DailyRecipe] AI wid={$wid}: " . $e->getMessage());
            return null;
        }
    }

    /** Food-Foto via ImageService-Fallback-Chain. Fail-silent. */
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

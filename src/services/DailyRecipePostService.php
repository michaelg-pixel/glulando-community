<?php
/**
 * glulando.de — DailyRecipePostService v1.0 (19.07.2026)
 * Postet 1x taeglich ein Tagesrezept (Text + KI-Bild) als eigener KI-Experte.
 * Vollstaendig UNABHAENGIG vom Community-AutoPost (eigener Metadata-Type,
 * eigene Tagesgrenze, eigener Autor).
 *
 * Aktivierung pro Community: Existenz eines aktiven fake_community_member
 * mit specialty 'Tagesrezept-Koechin'/'Tagesrezept-Köchin'. Kein Config-Flag
 * noetig -> Feature ist rein additiv und fuer alle anderen Webapps inaktiv.
 *
 * Zeitfenster: erster Hourly-Lauf zwischen 10:00 und 13:59.
 * Bild: ImageService-Fallback-Chain (fal -> OpenAI -> Gemini), fail-silent —
 * ohne Bild wird der Post trotzdem (nur Text) veroeffentlicht.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DailyRecipePostService
{
    private const PUBLIC_ROOT = '/home/glulando/htdocs/glulando.de/public';
    private const META_TYPE   = 'daily_recipe';

    /** Einstieg fuer den Cron (hourly). Gibt Anzahl erstellter Posts zurueck. */
    public static function cronRun(): int
    {
        $hour = (int)date('G');
        if ($hour < 10 || $hour > 13) return 0;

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

        $recipe = self::generateRecipe($wid, $expert);
        if (!$recipe) return false;

        $media = self::generateImage($wid, $recipe['title']);

        $userId = self::ownerUserId($db, $wid);
        if (!$userId) return false;

        $meta = json_encode(['type' => self::META_TYPE], JSON_UNESCAPED_UNICODE);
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

    /** KI-Text: einfaches, kalorienbewusstes Tagesrezept. */
    private static function generateRecipe(int $wid, object $expert): ?array
    {
        $niche = trim((string)($expert->niche ?? '')) ?: 'Abnehmen';
        $name  = $expert->display_name;
        $meal  = ['Frühstück', 'Mittagessen', 'Abendessen', 'Snack'][random_int(0, 3)];

        $sys  = "Du bist {$name}, Rezept-Expertin in einer Community zum Thema \"{$niche}\".";
        $sys .= "\nSchreibe das TAGESREZEPT von heute ({$meal}) auf Deutsch: kalorienbewusst, alltagstauglich, max. 8 guenstige Zutaten aus dem normalen Supermarkt.";
        $sys .= "\n\nFORMAT (PFLICHT):";
        $sys .= "\nZeile 1: 'Tagesrezept: ' + appetitlicher Gerichtname (max. 60 Zeichen), danach Leerzeile.";
        $sys .= "\nDann 1-2 Saetze warum das Gericht beim Abnehmen hilft, danach Leerzeile.";
        $sys .= "\nDann 'Zutaten (fuer 2 Portionen):' + Zutatenliste, jede Zutat auf eigener Zeile mit '- ' und Mengenangabe, danach Leerzeile.";
        $sys .= "\nDann 'So geht's:' + 3-5 nummerierte kurze Schritte (1. 2. 3.), danach Leerzeile.";
        $sys .= "\nDann 'Ca. XXX kcal pro Portion' (realistische Schaetzung), danach Leerzeile.";
        $sys .= "\nAbschluss: 1 kurze Frage an die Community.";
        $sys .= "\n\nREGELN: 700-1200 Zeichen. Max 2 Emojis. Duzen. Keine Markdown-Sterne, keine Links, keine Produktnennungen.";

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($wid, 'coaching');
            $result = $ai->chat($sys, [['role' => 'user', 'content' => 'Schreibe das Tagesrezept.']], $model, $wid, 0.9, 700);
            $text   = trim($result['content'] ?? '');
            if ($text === '' || mb_strlen($text) < 200) return null;

            $text = AdvertLabelEnforcer::enforce($text, 'de', $wid);
            if (!AiPostQualityFilter::passes($text, 'DailyRecipe')) return null;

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
    private static function ownerUserId(Database $db, int $wid): int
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

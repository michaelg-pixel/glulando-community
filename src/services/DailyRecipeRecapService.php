<?php
/**
 * glulando.de — DailyRecipeRecapService v1.1 (25.07.2026)
 * v1.1: BUGFIX JSON-Spalte. posts.metadata ist vom Typ JSON, MySQL speichert
 *      normalisiert mit Leerzeichen ({"type": "daily_recipe"}). Die beiden
 *      LIKE-Muster haben deshalb NIE gematcht: der Rueckblick fand keine
 *      Rezepte und die 1x/Woche-Sperre griff nicht. Jetzt
 *      JSON_UNQUOTE(JSON_EXTRACT(metadata,'$.type')).
 * v1.0 (19.07.2026): Sonntags-Wochenrueckblick: Die Tagesrezept-Expertin
 * postet 1x pro Sonntag alle Tagesrezepte der letzten 7 Tage als kompakten
 * Wochenplan (Titel + Mahlzeit-Typ + kcal, aus den Posts geparst). Kein
 * KI-Call noetig. Zeitfenster: Sonntag, erster Hourly-Lauf 17:00-19:59.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DailyRecipeRecapService
{
    private const META_TYPE = 'weekly_recipe_recap';

    private static function typeSql(string $type): string
    {
        return "JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.type')) = '" . $type . "'";
    }

    public static function cronRun(): int
    {
        if ((int)date('N') !== 7) return 0;          // nur Sonntag
        $hour = (int)date('G');
        if ($hour < 17 || $hour > 19) return 0;

        $db = Database::getInstance();
        $experts = $db->query(
            "SELECT f.id, f.webapp_id, f.display_name, f.avatar_url
             FROM fake_community_members f
             JOIN webapps w ON w.id = f.webapp_id AND w.status = 'active'
             WHERE f.is_active = 1 AND f.is_ai_agent = 1
               AND f.specialty IN ('Tagesrezept-Koechin','Tagesrezept-Köchin')"
        );
        if (empty($experts)) return 0;

        $count = 0;
        foreach ($experts as $expert) {
            try {
                if (self::recapForWebapp($db, $expert)) $count++;
            } catch (\Throwable $e) {
                error_log('[RecipeRecap] wid=' . $expert->webapp_id . ': ' . $e->getMessage());
            }
        }
        return $count;
    }

    private static function recapForWebapp(Database $db, object $expert): bool
    {
        $wid = (int)$expert->webapp_id;

        $exists = $db->queryOne(
            "SELECT id FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND created_at >= DATE_SUB(NOW(), INTERVAL 6 DAY)
               AND " . self::typeSql(self::META_TYPE) . "
             LIMIT 1", [$wid]
        );
        if ($exists) return false;

        $recipes = $db->query(
            "SELECT content, metadata, created_at FROM posts
             WHERE webapp_id = ? AND is_ai_generated = 1
               AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
               AND " . self::typeSql('daily_recipe') . "
             ORDER BY created_at ASC", [$wid]
        );
        if (count($recipes) < 3) return false;       // zu wenig fuer einen Plan

        $days = ['Mo','Di','Mi','Do','Fr','Sa','So'];
        $lines = [];
        foreach ($recipes as $r) {
            $title = '';
            if (preg_match('/Tagesrezept:\s*(.+)/u', (string)$r->content, $m)) {
                $title = trim(mb_substr($m[1], 0, 70));
            }
            if ($title === '') continue;
            $kcal = '';
            if (preg_match('/Ca\.\s*(\d{2,4})\s*kcal/iu', (string)$r->content, $k)) {
                $kcal = ' (' . $k[1] . ' kcal)';
            }
            $meta = json_decode((string)$r->metadata, true);
            $meal = $meta['meal'] ?? '';
            $day  = $days[(int)date('N', strtotime($r->created_at)) - 1];
            $lines[] = $day . ': ' . $title . ($meal ? ' – ' . $meal : '') . $kcal;
        }
        if (count($lines) < 3) return false;

        $userId = DailyRecipePostService::ownerUserId($db, $wid);
        if (!$userId) return false;

        $content = "Euer Rezept-Wochenplan 🗓️\n\n"
            . "Alle Tagesrezepte dieser Woche auf einen Blick – perfekt für deinen Einkaufszettel:\n\n"
            . implode("\n", $lines)
            . "\n\nWelches Rezept hat dir diese Woche am besten geschmeckt?";

        $meta = json_encode(['type' => self::META_TYPE], JSON_UNESCAPED_UNICODE);
        $db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type,
                likes_count, comments_count, is_pinned, is_ai_generated,
                metadata, fake_member_id, display_name_override, avatar_url_override,
                created_at, last_activity_at)
             VALUES (?,?,?,NULL,'none',0,0,0,1,?,?,?,?,NOW(),NOW())",
            [$wid, $userId, $content, $meta, (int)$expert->id, $expert->display_name, $expert->avatar_url ?: null]
        );
        return true;
    }
}

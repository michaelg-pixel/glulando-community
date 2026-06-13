<?php
/**
 * glulando.de — Space AI Config Service v1.2
 * v1.2 (2026-06-13): + auto_reply_delay_minutes im Merge-Objekt durchgereicht.
 *      Wird von SpaceAutoReplyService v3.9 (Post-Pfad) als Space-Override fuer
 *      den Community-First-Delay genutzt. Fehlte bisher -> Override griff nie,
 *      es lief immer der Default. Space-exklusives Feld (nur in
 *      community_space_ai_config), daher direkt aus $space gelesen.
 * v1.1: Whitelist um autopost_*-Felder erweitert (autopost_enabled, autopost_frequency,
 *       autopost_topics, autopost_as). Wird von SpaceAutoPostService gelesen.
 *
 * Laedt KI-Config fuer einen Space mit Fallback auf Webapp-Config.
 * Space-Config ueberschreibt Webapp-Config wo gesetzt (nicht NULL).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SpaceAiConfigService
{
    private static array $cache = [];

    /**
     * Merged Config: Space-spezifisch ueberschreibt Webapp-Default.
     * Gibt stdClass zurueck mit allen relevanten Feldern.
     */
    public static function getConfig(int $webappId, int $postId): object
    {
        $cacheKey = "{$webappId}:{$postId}";
        if (isset(self::$cache[$cacheKey])) return self::$cache[$cacheKey];

        $db = Database::getInstance();

        // Webapp-Default laden
        $webapp = $db->queryOne(
            "SELECT * FROM community_ai_config WHERE webapp_id = ?",
            [$webappId]
        );

        // Space-ID vom Post holen
        $post = $db->queryOne("SELECT space_id FROM posts WHERE id = ?", [$postId]);
        $spaceId = $post->space_id ?? null;

        // Space-Config laden (falls Post in einem Space)
        $space = null;
        if ($spaceId) {
            $space = $db->queryOne(
                "SELECT * FROM community_space_ai_config WHERE space_id = ?",
                [$spaceId]
            );
        }

        // Merge: Space ueberschreibt Webapp wo nicht NULL
        $merged = (object)[
            'enabled'            => self::pick($space, $webapp, 'enabled', 0),
            'comment_style'      => self::pick($space, $webapp, 'comment_style', ''),
            'comment_prompt'     => self::pick($space, $webapp, 'comment_prompt', ''),
            'auto_reply_mode'    => self::pick($space, $webapp, 'auto_reply_mode', 'off'),
            'use_rag'            => self::pick($space, $webapp, 'use_rag', 1),
            'max_comments_per_day' => self::pick($space, $webapp, 'max_replies_per_day', 
                                     self::pick(null, $webapp, 'max_comments_per_day', 10)),
            'auto_reply_cooldown_minutes' => $webapp->auto_reply_cooldown_minutes ?? 60,
            'recommend_products' => $webapp->recommend_products ?? 1,
            // Space-exklusive Felder
            'ai_persona_name'    => $space->ai_persona_name ?? null,
            'rag_collection'     => $space->rag_collection ?? null,
            'welcome_message'    => $space->welcome_message ?? null,
            // v1.2: Space-Override fuer Community-First-Delay (Post-Pfad).
            'auto_reply_delay_minutes' => $space->auto_reply_delay_minutes ?? null,
            'space_id'           => $spaceId,
        ];

        self::$cache[$cacheKey] = $merged;
        return $merged;
    }

    /**
     * Nur Space-Config laden (fuer Admin-UI).
     */
    public static function getSpaceConfig(int $spaceId): ?object
    {
        $db = Database::getInstance();
        return $db->queryOne(
            "SELECT * FROM community_space_ai_config WHERE space_id = ?",
            [$spaceId]
        );
    }

    /**
     * Space-Config speichern/updaten.
     * v1.1: Whitelist enthaelt jetzt auch die autopost_*-Felder.
     */
    public static function saveSpaceConfig(int $spaceId, int $webappId, array $data): void
    {
        $db = Database::getInstance();
        $existing = $db->queryOne("SELECT id FROM community_space_ai_config WHERE space_id = ?", [$spaceId]);

        $fields = [
            'enabled','ai_persona_name','comment_style','comment_prompt',
            'auto_reply_mode','use_rag','rag_collection','max_replies_per_day',
            'welcome_message',
            // v1.1: Auto-Post-Felder
            'autopost_enabled','autopost_frequency','autopost_topics','autopost_as',
        ];

        if ($existing) {
            $sets = []; $vals = [];
            foreach ($fields as $f) {
                if (array_key_exists($f, $data)) {
                    $sets[] = "{$f} = ?";
                    $vals[] = $data[$f];
                }
            }
            if (!empty($sets)) {
                $vals[] = $spaceId;
                $db->execute("UPDATE community_space_ai_config SET " . implode(', ', $sets) . " WHERE space_id = ?", $vals);
            }
        } else {
            $db->insert(
                "INSERT INTO community_space_ai_config
                    (space_id, webapp_id, enabled, ai_persona_name, comment_style, comment_prompt,
                     auto_reply_mode, use_rag, rag_collection, max_replies_per_day, welcome_message,
                     autopost_enabled, autopost_frequency, autopost_topics, autopost_as)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $spaceId, $webappId,
                    $data['enabled'] ?? 1,
                    $data['ai_persona_name'] ?? null,
                    $data['comment_style'] ?? null,
                    $data['comment_prompt'] ?? null,
                    $data['auto_reply_mode'] ?? null,
                    $data['use_rag'] ?? 1,
                    $data['rag_collection'] ?? null,
                    $data['max_replies_per_day'] ?? null,
                    $data['welcome_message'] ?? null,
                    (int)($data['autopost_enabled'] ?? 0),
                    (int)($data['autopost_frequency'] ?? 3),
                    $data['autopost_topics'] ?? null,
                    $data['autopost_as'] ?? 'mix',
                ]
            );
        }
        // Cache invalidieren
        self::$cache = [];
    }

    /**
     * Nimmt Space-Wert wenn nicht null, sonst Webapp-Wert, sonst Default.
     */
    private static function pick(?object $space, ?object $webapp, string $field, mixed $default): mixed
    {
        if ($space && isset($space->$field) && $space->$field !== null) return $space->$field;
        if ($webapp && isset($webapp->$field) && $webapp->$field !== null) return $webapp->$field;
        return $default;
    }
}

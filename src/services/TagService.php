<?php
/**
 * glulando.de — TagService v1.0 (06.08.2026)
 *
 * Tags und Segmente fuer Kontakte. Die Grundlage dafuer, Member gezielt
 * anzusprechen statt an alle zu senden.
 *
 * WARUM DAS AB EINIGEN HUNDERT MEMBERN ENTSCHEIDEND IST: Eine Nachricht, die
 * fuer alle passt, betrifft niemanden besonders. Oeffnungsraten fallen,
 * Push-Abmeldungen steigen — und eine Push-Abmeldung ist endgueltiger als eine
 * Newsletter-Abmeldung, weil sie im Betriebssystem passiert. Segmentierung ist
 * kein Komfort-Feature, sondern der Unterschied zwischen "Kanal funktioniert"
 * und "Kanal verbrannt".
 *
 * AUFBAU:
 *   contact_tags              Definition pro Community (webapp_id + tag_key)
 *   contact_tag_assignments   Zuordnung Tag -> User
 *
 * Bewusst NICHT als Spalte an users: Tags sind mehrwertig, kommen und gehen,
 * und sollen spaeter auch fuer Kontakte ohne Community-Account funktionieren.
 *
 * TAG-KEYS sind technische Bezeichner (klein, Bindestriche): 'workshop-
 * angemeldet', 'kurs-94-gekauft'. Das Label ist die Anzeige. Getrennt, damit
 * eine Umbenennung im UI keine Automation zerschiesst.
 *
 * Alle Schreib-Operationen sind idempotent und fail-silent: ein Tag-Fehler
 * darf niemals einen Kauf, eine Anmeldung oder einen Versand abbrechen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class TagService
{
    /** Obergrenze fuer Segment-Abfragen — schuetzt vor versehentlichem Vollscan. */
    private const MAX_SEGMENT = 5000;

    private static array $idCache = [];

    // ────────────────────────────────────────────── Definition

    /** Normalisiert einen Key: klein, nur a-z0-9 und Bindestrich. */
    public static function normalizeKey(string $key): string
    {
        $k = mb_strtolower(trim($key));
        $k = strtr($k, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        $k = preg_replace('/[^a-z0-9]+/', '-', $k) ?? '';
        return mb_substr(trim($k, '-'), 0, 60);
    }

    /** Tag anlegen oder finden. Gibt die tag_id zurueck (0 bei Fehler). */
    public static function ensureTag(int $webappId, string $key, ?string $label = null, bool $isSystem = false): int
    {
        $key = self::normalizeKey($key);
        if ($webappId <= 0 || $key === '') return 0;

        $cacheKey = $webappId . '|' . $key;
        if (isset(self::$idCache[$cacheKey])) return self::$idCache[$cacheKey];

        try {
            $db = Database::getInstance();
            $row = $db->queryOne("SELECT id FROM contact_tags WHERE webapp_id = ? AND tag_key = ?", [$webappId, $key]);
            if ($row) return self::$idCache[$cacheKey] = (int)$row->id;

            $id = (int)$db->insert(
                "INSERT INTO contact_tags (webapp_id, tag_key, label, is_system, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$webappId, $key, $label !== null ? mb_substr($label, 0, 120) : null, $isSystem ? 1 : 0]
            );
            return self::$idCache[$cacheKey] = $id;
        } catch (\Throwable $e) {
            // Race: paralleler Insert -> erneut lesen.
            try {
                $row = Database::getInstance()->queryOne(
                    "SELECT id FROM contact_tags WHERE webapp_id = ? AND tag_key = ?", [$webappId, $key]
                );
                if ($row) return self::$idCache[$cacheKey] = (int)$row->id;
            } catch (\Throwable $e2) { /* durchfallen */ }
            error_log('[TagService] ensureTag: ' . $e->getMessage());
            return 0;
        }
    }

    // ────────────────────────────────────────────── Zuordnung

    /** Tag setzen. Idempotent. */
    public static function tag(int $userId, int $webappId, string $key, string $source = 'system', ?string $label = null): bool
    {
        if ($userId <= 0) return false;
        $tagId = self::ensureTag($webappId, $key, $label, $source === 'system');
        if (!$tagId) return false;

        try {
            Database::getInstance()->execute(
                "INSERT IGNORE INTO contact_tag_assignments (tag_id, user_id, webapp_id, source, created_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$tagId, $userId, $webappId, mb_substr($source, 0, 30)]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[TagService] tag: ' . $e->getMessage());
            return false;
        }
    }

    /** Mehrere Tags auf einmal. */
    public static function tagMany(int $userId, int $webappId, array $keys, string $source = 'system'): int
    {
        $n = 0;
        foreach ($keys as $k) {
            if (self::tag($userId, $webappId, (string)$k, $source)) $n++;
        }
        return $n;
    }

    public static function untag(int $userId, int $webappId, string $key): bool
    {
        $key = self::normalizeKey($key);
        if ($userId <= 0 || $key === '') return false;
        try {
            Database::getInstance()->execute(
                "DELETE a FROM contact_tag_assignments a
                 JOIN contact_tags t ON t.id = a.tag_id
                 WHERE a.user_id = ? AND t.webapp_id = ? AND t.tag_key = ?",
                [$userId, $webappId, $key]
            );
            return true;
        } catch (\Throwable $e) {
            error_log('[TagService] untag: ' . $e->getMessage());
            return false;
        }
    }

    public static function hasTag(int $userId, int $webappId, string $key): bool
    {
        $key = self::normalizeKey($key);
        if ($userId <= 0 || $key === '') return false;
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT a.id FROM contact_tag_assignments a
                 JOIN contact_tags t ON t.id = a.tag_id
                 WHERE a.user_id = ? AND t.webapp_id = ? AND t.tag_key = ? LIMIT 1",
                [$userId, $webappId, $key]
            );
            return (bool)$row;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Alle Tag-Keys eines Users. */
    public static function tagsOf(int $userId, int $webappId): array
    {
        try {
            $rows = Database::getInstance()->query(
                "SELECT t.tag_key FROM contact_tag_assignments a
                 JOIN contact_tags t ON t.id = a.tag_id
                 WHERE a.user_id = ? AND t.webapp_id = ?
                 ORDER BY t.tag_key",
                [$userId, $webappId]
            );
            return array_map(fn($r) => (string)$r->tag_key, $rows ?: []);
        } catch (\Throwable $e) {
            return [];
        }
    }

    // ────────────────────────────────────────────── Segmente

    /**
     * Segment aufloesen: User, die ALLE include-Tags tragen und KEINEN der
     * exclude-Tags.
     *
     * "Alle" statt "mindestens einer" ist bewusst die Vorgabe — damit werden
     * Segmente praeziser statt groesser. Wer ein ODER braucht, ruft mehrfach auf.
     *
     * Beispiel: wer den Workshop gesehen, aber nicht gekauft hat
     *   segment($wid, ['workshop-gesehen'], ['workshop-gekauft'])
     *
     * @return int[] user_ids
     */
    public static function segment(int $webappId, array $include = [], array $exclude = [], int $limit = 1000, int $offset = 0): array
    {
        $include = array_values(array_filter(array_map([self::class, 'normalizeKey'], $include)));
        $exclude = array_values(array_filter(array_map([self::class, 'normalizeKey'], $exclude)));
        $limit  = max(1, min(self::MAX_SEGMENT, $limit));
        $offset = max(0, $offset);
        if ($webappId <= 0) return [];

        try {
            $db = Database::getInstance();
            $args = [];
            $sql = "SELECT m.user_id
                    FROM user_community_memberships m
                    WHERE m.webapp_id = ?";
            $args[] = $webappId;

            if ($include) {
                $ph = implode(',', array_fill(0, count($include), '?'));
                $sql .= " AND (
                            SELECT COUNT(DISTINCT t.tag_key)
                            FROM contact_tag_assignments a
                            JOIN contact_tags t ON t.id = a.tag_id
                            WHERE a.user_id = m.user_id AND t.webapp_id = m.webapp_id
                              AND t.tag_key IN ({$ph})
                          ) = ?";
                foreach ($include as $k) $args[] = $k;
                $args[] = count($include);
            }

            if ($exclude) {
                $ph = implode(',', array_fill(0, count($exclude), '?'));
                $sql .= " AND NOT EXISTS (
                            SELECT 1 FROM contact_tag_assignments a2
                            JOIN contact_tags t2 ON t2.id = a2.tag_id
                            WHERE a2.user_id = m.user_id AND t2.webapp_id = m.webapp_id
                              AND t2.tag_key IN ({$ph})
                          )";
                foreach ($exclude as $k) $args[] = $k;
            }

            $sql .= " ORDER BY m.user_id ASC LIMIT {$limit} OFFSET {$offset}";
            $rows = $db->query($sql, $args);
            return array_map(fn($r) => (int)$r->user_id, $rows ?: []);
        } catch (\Throwable $e) {
            error_log('[TagService] segment: ' . $e->getMessage());
            return [];
        }
    }

    /** Groesse eines Segments — fuer die Vorschau vor dem Versand. */
    public static function segmentSize(int $webappId, array $include = [], array $exclude = []): int
    {
        // Bewusst ueber segment() mit Maximum: eine eigene COUNT-Query waere
        // schneller, muesste die Logik aber doppelt fuehren. Bei bis zu 5000
        // ist das vertretbar; darueber ist die Zahl ohnehin nur Richtwert.
        return count(self::segment($webappId, $include, $exclude, self::MAX_SEGMENT, 0));
    }

    /** Alle Tags einer Community mit Anzahl — fuer die Admin-Ansicht. */
    public static function listTags(int $webappId): array
    {
        try {
            $rows = Database::getInstance()->query(
                "SELECT t.id, t.tag_key, t.label, t.is_system,
                        (SELECT COUNT(*) FROM contact_tag_assignments a WHERE a.tag_id = t.id) AS cnt
                 FROM contact_tags t
                 WHERE t.webapp_id = ?
                 ORDER BY cnt DESC, t.tag_key ASC",
                [$webappId]
            );
            return array_map(fn($r) => [
                'id'    => (int)$r->id,
                'key'   => (string)$r->tag_key,
                'label' => $r->label !== null ? (string)$r->label : (string)$r->tag_key,
                'system'=> (bool)$r->is_system,
                'count' => (int)$r->cnt,
            ], $rows ?: []);
        } catch (\Throwable $e) {
            error_log('[TagService] listTags: ' . $e->getMessage());
            return [];
        }
    }
}

<?php
/**
 * glulando.de — ContactQueryService v1.1 (25.08.2026)
 *
 * v1.1: search() kennt `days` — Neuzugaenge der letzten N Tage. Damit
 *       koennen die Kennzahlen der Startseite ("Neu, 7 Tage") direkt in
 *       die gefilterte Liste fuehren. Bezugsfeld ist bewusst created_at:
 *       "neu" heisst dazugekommen, nicht zuletzt geaendert.
 * v1.0: Lesende Seite von ContactService.
 *
 * Getrennt gehalten, damit die schreibende Seite klein und pruefbar bleibt.
 *
 * Fail-silent: jede Methode liefert im Fehlerfall ein leeres Ergebnis, nie
 * eine Ausnahme. Eine kaputte Filterabfrage darf kein Admin-UI zerlegen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContactQueryService
{
    /** Schutz vor Vollscan. */
    private const MAX_ROWS = 5000;

    public const SENDABLE = 'confirmed';

    /**
     * Versandfaehiges Segment: ALLE include-Tags, KEIN exclude-Tag, Status
     * 'confirmed', nicht gesperrt. Der Sperrlisten-Ausschluss ist fest
     * verdrahtet — hier wird er sonst vergessen.
     *
     * @return array<int,object> id, email, name
     */
    public static function segment(int $webappId, array $include = [], array $exclude = [], int $limit = 1000, int $offset = 0): array
    {
        if ($webappId <= 0) return [];
        $include = array_values(array_filter(array_map([TagService::class, 'normalizeKey'], $include)));
        $exclude = array_values(array_filter(array_map([TagService::class, 'normalizeKey'], $exclude)));
        $limit   = max(1, min(self::MAX_ROWS, $limit));
        $offset  = max(0, $offset);

        try {
            $args = [$webappId, self::SENDABLE];
            // COLLATE noetig: contacts ist utf8mb4_unicode_ci,
            // mail_suppression utf8mb4_general_ci.
            $sql = "SELECT c.id, c.email, c.name
                    FROM contacts c
                    WHERE c.webapp_id = ? AND c.status = ?
                      AND NOT EXISTS (SELECT 1 FROM mail_suppression s
                                      WHERE s.email COLLATE utf8mb4_unicode_ci = c.email)";

            if ($include) {
                $ph = implode(',', array_fill(0, count($include), '?'));
                $sql .= " AND (SELECT COUNT(DISTINCT t.tag_key)
                               FROM contact_tag_assignments a
                               JOIN contact_tags t ON t.id = a.tag_id
                               WHERE a.contact_id = c.id AND t.webapp_id = c.webapp_id
                                 AND t.tag_key IN ({$ph})) = ?";
                foreach ($include as $k) $args[] = $k;
                $args[] = count($include);
            }
            if ($exclude) {
                $ph = implode(',', array_fill(0, count($exclude), '?'));
                $sql .= " AND NOT EXISTS (SELECT 1 FROM contact_tag_assignments a2
                               JOIN contact_tags t2 ON t2.id = a2.tag_id
                               WHERE a2.contact_id = c.id AND t2.webapp_id = c.webapp_id
                                 AND t2.tag_key IN ({$ph}))";
                foreach ($exclude as $k) $args[] = $k;
            }

            $sql .= " ORDER BY c.id ASC LIMIT {$limit} OFFSET {$offset}";
            return Database::getInstance()->query($sql, $args) ?: [];
        } catch (\Throwable $e) {
            error_log('[ContactQuery] segment: ' . $e->getMessage());
            return [];
        }
    }

    /** Zaehlung je Status. */
    public static function counts(int $webappId): array
    {
        $out = ['pending'=>0,'confirmed'=>0,'unsubscribed'=>0,'bounced'=>0,'complained'=>0,'total'=>0];
        try {
            $rows = Database::getInstance()->query(
                "SELECT status, COUNT(*) AS c FROM contacts WHERE webapp_id = ? GROUP BY status",
                [$webappId]
            );
            foreach (($rows ?: []) as $r) {
                $k = (string)$r->status;
                if (isset($out[$k])) $out[$k] = (int)$r->c;
                $out['total'] += (int)$r->c;
            }
        } catch (\Throwable $e) {
            error_log('[ContactQuery] counts: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Kontaktliste fuers UI.
     * @param array $f q, status, tag, days, limit, offset
     * @return array{rows:array,total:int}
     */
    public static function search(int $webappId, array $f = []): array
    {
        $limit  = max(1, min(200, (int)($f['limit'] ?? 50)));
        $offset = max(0, (int)($f['offset'] ?? 0));
        if ($webappId <= 0) return ['rows' => [], 'total' => 0];

        try {
            $db = Database::getInstance();
            $where = "c.webapp_id = ?";
            $args  = [$webappId];

            $q = trim((string)($f['q'] ?? ''));
            if ($q !== '') {
                // % und _ maskieren, sonst liefert die Suche nach "%" alles.
                $like = '%' . addcslashes(mb_substr($q, 0, 100), '%_\\') . '%';
                $where .= " AND (c.email LIKE ? OR c.name LIKE ?)";
                $args[] = $like;
                $args[] = $like;
            }
            $status = (string)($f['status'] ?? '');
            if (in_array($status, ['pending','confirmed','unsubscribed','bounced','complained'], true)) {
                $where .= " AND c.status = ?";
                $args[] = $status;
            }
            $tag = TagService::normalizeKey((string)($f['tag'] ?? ''));
            if ($tag !== '') {
                $where .= " AND EXISTS (SELECT 1 FROM contact_tag_assignments a
                                        JOIN contact_tags t ON t.id = a.tag_id
                                        WHERE a.contact_id = c.id AND t.webapp_id = c.webapp_id AND t.tag_key = ?)";
                $args[] = $tag;
            }
            // Gedeckelt und als Ganzzahl interpoliert — INTERVAL nimmt in
            // MySQL keinen Platzhalter entgegen.
            $days = (int)($f['days'] ?? 0);
            if ($days > 0) {
                $days = min(365, $days);
                $where .= " AND c.created_at >= DATE_SUB(NOW(), INTERVAL {$days} DAY)";
            }

            $cnt   = $db->queryOne("SELECT COUNT(*) AS c FROM contacts c WHERE {$where}", $args);
            $total = $cnt ? (int)$cnt->c : 0;
            $rows  = $db->query(
                "SELECT c.id, c.email, c.name, c.status, c.consent_proof, c.consent_at,
                        c.source, c.user_id, c.created_at
                 FROM contacts c WHERE {$where}
                 ORDER BY c.created_at DESC, c.id DESC LIMIT {$limit} OFFSET {$offset}",
                $args
            ) ?: [];

            return ['rows' => $rows, 'total' => $total];
        } catch (\Throwable $e) {
            error_log('[ContactQuery] search: ' . $e->getMessage());
            return ['rows' => [], 'total' => 0];
        }
    }
}

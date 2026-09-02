<?php
/**
 * glulando — Webinar-Abschluss → ESP Sync v1.0 (02.09.2026)
 *
 * Gegenstueck zu EspWebinarSync: dort wird die ANMELDUNG gemeldet, hier das
 * DURCHSCHAUEN. Zwei Ereignisse, zwei Tags — sonst laesst sich in KlickTipp
 * die Einladungs-Automation nicht von der Angebots-Automation trennen.
 *
 * event_name = 'webinar_done' → Tag-ID aus esp_connections.tag_map_done.
 *
 * SCHWELLE: watch_pct >= 80 (Default). Die Verteilung bei Webinar 8 ist
 * zweigipflig — wer dabei bleibt, kommt fast immer ueber 90 %, der Rest
 * springt unter 50 % ab. Zwischen 50 und 89 liegen einzelne Faelle. 80 als
 * Grenze nimmt die Durchschauer mit, ohne Abbrecher einzusammeln, die kein
 * Angebot bekommen sollen.
 *
 * Dedup ueber webinar_registrations.esp_done_at. Beim Rollout wurden alle
 * bestehenden Zeilen auf NOW() gesetzt, damit keine Alt-Teilnehmer
 * nachtraeglich getaggt werden und ein Angebot fuer ein Webinar bekommen,
 * das Wochen zurueckliegt.
 *
 * Reihenfolge ist wichtig: Dieser Sync laeuft NACH EspWebinarSync. Ein
 * Kontakt, der beide Tags im selben Durchlauf bekommt, wird von KlickTipp
 * in der Reihenfolge der Queue abgearbeitet — erst angemeldet, dann fertig.
 * Umgekehrt wuerde die Einladungs-Automation nach der Angebots-Automation
 * starten und dem Teilnehmer eine Einladung zu einem Workshop schicken, den
 * er gerade gesehen hat.
 *
 * Die Felder aus EspWebinarSync werden bewusst NICHT erneut gesetzt: der
 * Kontakt existiert zu diesem Zeitpunkt bereits mit aktuellen Werten. Ein
 * zweiter Schreibvorgang waere ein weiterer API-Aufruf ohne Nutzen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EspWsfDoneSync
{
    /** Ab diesem Anteil gilt ein Webinar als durchgeschaut (Prozent). */
    public const DEFAULT_THRESHOLD = 80;

    /**
     * @param int $limit     Zeilen pro Durchlauf.
     * @param int $threshold watch_pct-Grenze, 1..100.
     * @return int Anzahl eingereihter Abschluesse.
     */
    public static function run(int $limit = 200, int $threshold = self::DEFAULT_THRESHOLD): int
    {
        $limit     = max(1, min(500, $limit));
        $threshold = max(1, min(100, $threshold));
        $db = Database::getInstance();

        try {
            $rows = $db->query(
                "SELECT wr.id, wr.webapp_id, wr.email, wr.name, wr.watch_pct,
                        w.slug, w.title,
                        c.id AS conn_id, c.tag_map_done
                 FROM webinar_registrations wr
                 JOIN webinars w        ON w.id = wr.webinar_id
                 JOIN esp_connections c ON c.webapp_id = wr.webapp_id AND c.status <> 'paused'
                 WHERE wr.esp_done_at IS NULL
                   AND wr.attended = 1
                   AND wr.watch_pct >= " . $threshold . "
                   AND wr.email IS NOT NULL AND wr.email <> ''
                   AND wr.created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)
                 ORDER BY wr.id ASC
                 LIMIT " . $limit
            );
        } catch (\Throwable $e) {
            error_log('[EspWsfDoneSync] select: ' . $e->getMessage());
            return 0;
        }

        $n = 0;
        foreach ($rows as $r) {
            // Ohne Ziel-Tag hat der Push keinen Effekt — der Kontakt existiert
            // schon, es gaebe nur einen leeren API-Aufruf. Zeile bleibt offen,
            // damit sie nachlaeuft, sobald das Tag im Lead-Sync gesetzt ist.
            $tag = trim((string)($r->tag_map_done ?? ''));
            if ($tag === '') continue;

            try {
                $name  = trim((string)($r->name ?? ''));
                $parts = $name !== '' ? preg_split('/\s+/', $name, 2) : [];

                $payload = [
                    'event'     => 'webinar_done',
                    'email'     => (string)$r->email,
                    'webinar'   => (string)($r->slug ?? ''),
                    'watch_pct' => (int)($r->watch_pct ?? 0),
                    'contact'   => [
                        'email'      => (string)$r->email,
                        'first_name' => (string)($parts[0] ?? ''),
                        'last_name'  => (string)($parts[1] ?? ''),
                    ],
                ];

                $db->insert(
                    "INSERT INTO esp_queue (connection_id, webapp_id, event_name, email, payload)
                     VALUES (?, ?, 'webinar_done', ?, ?)",
                    [
                        (int)$r->conn_id,
                        (int)$r->webapp_id,
                        (string)$r->email,
                        json_encode($payload, JSON_UNESCAPED_UNICODE),
                    ]
                );

                $db->execute(
                    "UPDATE webinar_registrations SET esp_done_at = NOW() WHERE id = ?",
                    [(int)$r->id]
                );
                $n++;
            } catch (\Throwable $e) {
                error_log('[EspWsfDoneSync] queue #' . ($r->id ?? '?') . ': ' . $e->getMessage());
            }
        }

        return $n;
    }

    /**
     * Wie viele Abschluesse warten? Fuer die Anzeige im Lead-Sync, damit
     * sichtbar wird, dass ein fehlendes tag_map_done Zeilen aufstaut.
     */
    public static function pending(int $webappId, int $threshold = self::DEFAULT_THRESHOLD): int
    {
        $threshold = max(1, min(100, $threshold));
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT COUNT(*) AS cnt
                   FROM webinar_registrations
                  WHERE esp_done_at IS NULL
                    AND attended = 1
                    AND watch_pct >= " . $threshold . "
                    AND webapp_id = ?
                    AND email IS NOT NULL AND email <> ''
                    AND created_at > DATE_SUB(NOW(), INTERVAL 14 DAY)",
                [$webappId]
            );
            return (int)($row->cnt ?? 0);
        } catch (\Throwable $e) {
            error_log('[EspWsfDoneSync] pending: ' . $e->getMessage());
            return 0;
        }
    }
}

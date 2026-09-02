<?php
/**
 * glulando — Webinar-Abschluss → ESP Sync v1.1 (02.09.2026)
 *
 * Gegenstueck zu EspWebinarSync: dort wird die ANMELDUNG gemeldet, hier das
 * DURCHSCHAUEN. Zwei Ereignisse, zwei Tags — sonst laesst sich in KlickTipp
 * die Einladungs-Automation nicht von der Angebots-Automation trennen.
 *
 * event_name = 'webinar_done'.
 *
 * v1.1: Tag-Zuordnung ueber esp_connections.tag_map['webinar_done'] statt
 *       ueber eine eigene Spalte. EspBridgeController::processQueue() loest
 *       den Tag bereits generisch ueber tag_map[event_name] auf — eine
 *       zweite Spalte waere ein zweiter Weg fuer dieselbe Sache gewesen und
 *       vom Worker nie gelesen worden. Die in v1.0 angelegte Spalte
 *       tag_map_done wurde deshalb wieder entfernt.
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
 * Reihenfolge ist wichtig: Dieser Sync laeuft NACH EspWebinarSync. Die Queue
 * wird nach id abgearbeitet — erst angemeldet, dann fertig. Umgekehrt wuerde
 * die Einladungs-Automation nach der Angebots-Automation starten und dem
 * Teilnehmer eine Einladung zu einem Workshop schicken, den er gerade
 * gesehen hat.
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

    /** Event-Schluessel in esp_connections.tag_map. */
    public const EVENT = 'webinar_done';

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
                        c.id AS conn_id, c.tag_map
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
            if (!self::hasTag((string)($r->tag_map ?? ''))) continue;

            try {
                $name  = trim((string)($r->name ?? ''));
                $parts = $name !== '' ? preg_split('/\s+/', $name, 2) : [];

                $payload = [
                    'event'     => self::EVENT,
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
                     VALUES (?, ?, ?, ?, ?)",
                    [
                        (int)$r->conn_id,
                        (int)$r->webapp_id,
                        self::EVENT,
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

    /** Ist fuer 'webinar_done' ein Tag hinterlegt? */
    private static function hasTag(string $tagMapJson): bool
    {
        $json = trim($tagMapJson);
        if ($json === '') return false;
        $map = json_decode($json, true);
        if (!is_array($map)) return false;
        return trim((string)($map[self::EVENT] ?? '')) !== '';
    }

    /**
     * Wie viele Abschluesse warten? Fuer die Anzeige im Lead-Sync, damit
     * sichtbar wird, dass ein fehlendes Tag Zeilen aufstaut.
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

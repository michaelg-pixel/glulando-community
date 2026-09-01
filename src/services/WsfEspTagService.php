<?php
/**
 * glulando — WSF → ESP Tag-Bruecke v1.0 (01.09.2026)
 *
 * STATUS: gebaut, aber NICHT verdrahtet. Kein Aufrufer im Code, kein
 * Cron-Eintrag, keine Route. Erst wenn eine esp_connections-Zeile mit
 * gueltigen KlickTipp-Zugangsdaten existiert UND wsf_steps den Kanal
 * 'esp_tag' bekommt, aendert sich am Versand irgendetwas.
 *
 * ZWECK
 * Stellt ein Webinar-Ereignis (Anmeldung, Erinnerung, Replay, No-Show,
 * Pitch, Last Call) als Kontakt-Push in die bestehende esp_queue. Von dort
 * uebernimmt EspBridgeController::processQueue mit Retry und Backoff.
 *
 * Der Tag startet die Automation im E-Mail-Tool, die Datenfelder liefern
 * alles Variable. Damit braucht ein neues Webinar KEINE neue Kampagne:
 * dieselben Tags, andere Feldinhalte.
 *
 * ZUORDNUNG (esp_connections.tag_map, JSON)
 *   { "wsf_reminder_15": "1234567",
 *     "_fields": { "webinar_titel": "field987654",
 *                  "webinar_datum": "field987655",
 *                  "room_url":      "field987656" } }
 * Ereignisnamen beginnen nie mit '_', deshalb kollidiert der reservierte
 * Schluessel nicht mit der bestehenden Tag-Zuordnung — kein Schema-Umbau.
 * Fehlt _fields, laeuft nur der Vorname mit. Kein Fehler, nur weniger.
 *
 * Zeiten: wsf_runs.start_at liegt in UTC (wie in WsfStepExecutor), die
 * Anzeige gehoert nach Europe/Berlin. Ohne Umrechnung stuende in der
 * Erinnerungsmail im Sommer eine Uhrzeit zwei Stunden zu frueh.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WsfEspTagService
{
    /**
     * @param  array<string,string> $extra Zusaetzliche logische Feldwerte,
     *                                     ueberschreiben die berechneten.
     * @return bool true = eingereiht.
     */
    public static function queue(int $runId, string $event, array $extra = []): bool
    {
        $event = trim($event);
        if ($runId <= 0 || $event === '' || $event[0] === '_') return false;

        try {
            $db = Database::getInstance();

            $run = $db->queryOne(
                "SELECT r.id, r.webapp_id, r.start_at, r.registration_id,
                        u.email, COALESCE(NULLIF(u.first_name,''), u.name) AS first_name,
                        w.title AS webinar_title, reg.optin_token
                 FROM wsf_runs r
                 JOIN users u          ON u.id = r.user_id
                 JOIN wsf_sequences s  ON s.id = r.sequence_id
                 JOIN webinars w       ON w.id = s.webinar_id
                 LEFT JOIN webinar_registrations reg ON reg.id = r.registration_id
                 WHERE r.id = ? LIMIT 1",
                [$runId]
            );
            if (!$run || empty($run->email)) return false;

            $conn = $db->queryOne(
                "SELECT id, tag_map FROM esp_connections
                 WHERE webapp_id = ? AND status <> 'paused' LIMIT 1",
                [(int)$run->webapp_id]
            );
            if (!$conn) return false;

            $map    = $conn->tag_map ? (json_decode((string)$conn->tag_map, true) ?: []) : [];
            $fields = self::mapFields($map, self::values($run, $extra));

            $payload = [
                'event'    => $event,
                'email'    => (string)$run->email,
                'wsf_run'  => (int)$run->id,
                'contact'  => [
                    'email'      => (string)$run->email,
                    'first_name' => (string)($run->first_name ?? ''),
                    'fields'     => $fields,
                ],
            ];

            $db->insert(
                "INSERT INTO esp_queue (connection_id, webapp_id, event_name, email, payload)
                 VALUES (?,?,?,?,?)",
                [
                    (int)$conn->id,
                    (int)$run->webapp_id,
                    mb_substr($event, 0, 64),
                    (string)$run->email,
                    json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ]
            );
            return true;
        } catch (\Throwable $e) {
            // Fail-silent: eine fremde API darf den Funnel nie anhalten.
            error_log('[WsfEspTagService] run #' . $runId . ' / ' . $event . ': ' . $e->getMessage());
            return false;
        }
    }

    /** Logische Feldwerte des Laufs. */
    private static function values(object $run, array $extra): array
    {
        $v = [
            'vorname'       => trim((string)($run->first_name ?? '')) ?: 'Du',
            'webinar_titel' => (string)($run->webinar_title ?? ''),
            'webinar_datum' => '',
            'webinar_zeit'  => '',
            'room_url'      => '',
        ];

        try {
            $d = new \DateTime((string)$run->start_at, new \DateTimeZone('UTC'));
            $d->setTimezone(new \DateTimeZone('Europe/Berlin'));
            $v['webinar_datum'] = $d->format('d.m.Y');
            $v['webinar_zeit']  = $d->format('H:i');
        } catch (\Throwable $e) {
            // Datum bleibt leer — besser als eine falsche Uhrzeit in der Mail.
        }

        $tok = trim((string)($run->optin_token ?? ''));
        if ($tok !== '') {
            $v['room_url'] = 'https://' . self::host((int)$run->webapp_id)
                . '/zugang?t=' . urlencode($tok) . '&to=room';
        }

        foreach ($extra as $k => $val) {
            if (is_string($k) && (is_string($val) || is_numeric($val))) {
                $v[$k] = (string)$val;
            }
        }
        return $v;
    }

    /** Logische Namen -> KlickTipp-Feldschluessel (fieldNNNNN). */
    private static function mapFields(array $tagMap, array $values): array
    {
        $fm = $tagMap['_fields'] ?? null;
        if (!is_array($fm)) return [];

        $out = [];
        foreach ($fm as $logical => $fieldKey) {
            $fieldKey = trim((string)$fieldKey);
            if ($fieldKey === '' || !isset($values[$logical])) continue;
            if ($values[$logical] === '') continue;
            $out[$fieldKey] = $values[$logical];
        }
        return $out;
    }

    private static function host(int $webappId): string
    {
        try {
            $wa = Database::getInstance()->queryOne(
                "SELECT subdomain FROM webapps WHERE id = ?", [$webappId]
            );
            $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        } catch (\Throwable $e) {
            $sub = '';
        }
        return ($sub === '' || $sub === 'glulando' || $sub === 'www')
            ? 'glulando.de' : "{$sub}.glulando.de";
    }
}

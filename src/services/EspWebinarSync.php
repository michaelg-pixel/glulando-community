<?php
/**
 * glulando — Webinar → ESP Sync v1.1 (02.09.2026)
 *
 * Reiht neue Webinar-Anmeldungen in die bestehende esp_queue ein. Von dort
 * uebernimmt der ESP-Worker (EspBridgeController::processQueue) inklusive
 * Retry/Backoff und schreibt den Kontakt ins E-Mail-Tool des Tenants
 * (KlickTipp, Mailjet, Brevo, Quentn, GetResponse, Webhook).
 *
 * Bewusst kein Direktversand im Anmelde-Request: die Anmeldung darf nie an
 * einer fremden API haengen. Laufzeit ist der minuetliche Cron.
 *
 * event_name = 'webinar_signup' → Tag-Zuordnung ueber esp_connections.tag_map.
 * Dedup ueber webinar_registrations.esp_pushed_at (bestehende Zeilen wurden
 * beim Rollout auf NOW() gesetzt, damit keine Alt-Leads nachlaufen).
 *
 * v1.1: + DATENFELDER. v1.0 hat nur E-Mail und Namen uebergeben. Eine
 *       KlickTipp-Automation kann damit keine Workshop-Mail bauen: es fehlen
 *       Raum-Link, Termin und Titel. Man muesste pro Termin eine eigene
 *       Automation anlegen — genau das, was KlickTippAdapter v1.1 mit seiner
 *       Feldunterstuetzung vermeiden soll (EINE Automation, alles Variable
 *       kommt aus Feldern).
 *
 *       Vier logische Felder werden geliefert:
 *         room_url       persoenlicher Zugang, /zugang?t={token}&to=room
 *         webinar_title  Titel des Workshops
 *         webinar_date   gewaehltes Datum, TT.MM.JJJJ
 *         webinar_time   gewaehlte Uhrzeit, HH:MM
 *
 *       Die Uebersetzung logischer Namen auf die von KlickTipp vergebenen
 *       fieldNNNNN passiert HIER, nicht im Adapter: nur an dieser Stelle ist
 *       die Verbindung (und damit field_map) bekannt, ohne den Adapter fuer
 *       alle anderen Anbieter umzubauen. Der Adapter filtert Feldnamen
 *       streng auf field(NNNNN|FirstName|LastName) — logische Namen wuerden
 *       dort still verworfen.
 *
 *       Ist field_map leer oder ungueltig, werden KEINE Felder mitgegeben.
 *       Das entspricht exakt dem Verhalten von v1.0: die Anmeldung laeuft
 *       weiter, nur ohne Personalisierung. Ein fehlendes Mapping darf nie
 *       einen Lead verlieren.
 *
 *       Der Raum-Link folgt WsfJoinController: /zugang?t={optin_token}&to=room
 *       auf dem Host des Tenants. Kein zweiter Link-Weg — laeuft die Logik
 *       dort auseinander, faellt es sofort auf.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EspWebinarSync
{
    /** Logische Feldnamen, die dieser Sync liefern kann. */
    public const FIELD_KEYS = ['room_url', 'webinar_title', 'webinar_date', 'webinar_time'];

    /** @return int Anzahl eingereihter Anmeldungen. */
    public static function run(int $limit = 200): int
    {
        $limit = max(1, min(500, $limit));
        $db = Database::getInstance();

        try {
            $rows = $db->query(
                "SELECT wr.id, wr.webapp_id, wr.email, wr.name, wr.optin_token,
                        wr.selected_date, wr.selected_time,
                        w.slug, w.title,
                        c.id AS conn_id, c.field_map,
                        wa.subdomain
                 FROM webinar_registrations wr
                 JOIN webinars w        ON w.id = wr.webinar_id
                 JOIN esp_connections c ON c.webapp_id = wr.webapp_id AND c.status <> 'paused'
                 LEFT JOIN webapps wa   ON wa.id = wr.webapp_id
                 WHERE wr.esp_pushed_at IS NULL
                   AND wr.source = 'email'
                   AND wr.email IS NOT NULL AND wr.email <> ''
                   AND wr.created_at > DATE_SUB(NOW(), INTERVAL 2 DAY)
                 ORDER BY wr.id ASC
                 LIMIT " . $limit
            );
        } catch (\Throwable $e) {
            error_log('[EspWebinarSync] select: ' . $e->getMessage());
            return 0;
        }

        $n = 0;
        foreach ($rows as $r) {
            try {
                $name  = trim((string)($r->name ?? ''));
                $parts = $name !== '' ? preg_split('/\s+/', $name, 2) : [];

                $contact = [
                    'email'      => (string)$r->email,
                    'first_name' => (string)($parts[0] ?? ''),
                    'last_name'  => (string)($parts[1] ?? ''),
                ];

                $fields = self::mapFields(self::logicalFields($r), (string)($r->field_map ?? ''));
                if ($fields !== []) $contact['fields'] = $fields;

                $payload = [
                    'event'   => 'webinar_signup',
                    'email'   => (string)$r->email,
                    'webinar' => (string)($r->slug ?? ''),
                    'contact' => $contact,
                ];

                $db->insert(
                    "INSERT INTO esp_queue (connection_id, webapp_id, event_name, email, payload)
                     VALUES (?, ?, 'webinar_signup', ?, ?)",
                    [
                        (int)$r->conn_id,
                        (int)$r->webapp_id,
                        (string)$r->email,
                        json_encode($payload, JSON_UNESCAPED_UNICODE),
                    ]
                );

                $db->execute(
                    "UPDATE webinar_registrations SET esp_pushed_at = NOW() WHERE id = ?",
                    [(int)$r->id]
                );
                $n++;
            } catch (\Throwable $e) {
                error_log('[EspWebinarSync] queue #' . ($r->id ?? '?') . ': ' . $e->getMessage());
            }
        }

        return $n;
    }

    /**
     * Die vier logischen Werte aus der Anmeldezeile. Leere Werte bleiben leer
     * und werden spaeter nicht uebertragen — ein fehlendes Datum darf nicht
     * als "00.00.0000" in der Mail landen.
     *
     * @return array<string,string>
     */
    private static function logicalFields(object $r): array
    {
        $out = [
            'room_url'      => '',
            'webinar_title' => trim((string)($r->title ?? '')),
            'webinar_date'  => '',
            'webinar_time'  => '',
        ];

        $token = preg_replace('/[^a-f0-9]/i', '', (string)($r->optin_token ?? ''));
        if ($token !== '' && strlen($token) >= 16) {
            $out['room_url'] = 'https://' . self::host((string)($r->subdomain ?? ''))
                . '/zugang?t=' . rawurlencode($token) . '&to=room';
        }

        $d = trim((string)($r->selected_date ?? ''));
        if ($d !== '' && $d !== '0000-00-00') {
            $ts = strtotime($d);
            if ($ts !== false) $out['webinar_date'] = date('d.m.Y', $ts);
        }

        // selected_time steht als 'HH:MM' oder 'HH:MM:SS' in der Zeile.
        // Ein- und zweistellige Stunden zulassen: '9:30' kommt vor und wuerde
        // bei fester Zweistelligkeit still zu einem leeren Zeitfeld fuehren.
        $t = trim((string)($r->selected_time ?? ''));
        if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
            $h = (int)$m[1];
            $i = (int)$m[2];
            if ($h <= 23 && $i <= 59) {
                $out['webinar_time'] = sprintf('%02d:%02d', $h, $i);
            }
        }

        return $out;
    }

    /**
     * Logische Namen auf die Zielfelder der Verbindung uebersetzen.
     * field_map ist JSON: {"room_url":"field123456", ...}
     *
     * Nur Ziele im Format field(NNNNN|FirstName|LastName) werden uebernommen —
     * alles andere weist die KlickTipp-API mit 406 ab und liesse den
     * kompletten Kontakt-Push scheitern. Lieber ein Feld weniger als ein
     * verlorener Lead.
     *
     * @param array<string,string> $values
     * @return array<string,string>
     */
    private static function mapFields(array $values, string $fieldMapJson): array
    {
        $json = trim($fieldMapJson);
        if ($json === '') return [];

        $map = json_decode($json, true);
        if (!is_array($map)) {
            error_log('[EspWebinarSync] field_map ist kein gueltiges JSON — Felder werden ausgelassen.');
            return [];
        }

        $out = [];
        foreach (self::FIELD_KEYS as $key) {
            $value = trim((string)($values[$key] ?? ''));
            if ($value === '') continue;

            $target = trim((string)($map[$key] ?? ''));
            if ($target === '') continue;
            if (!preg_match('/^field(?:[0-9]{1,12}|FirstName|LastName)$/', $target)) {
                error_log("[EspWebinarSync] field_map: '{$target}' ist kein gueltiger Feldname — '{$key}' ausgelassen.");
                continue;
            }

            $out[$target] = mb_substr($value, 0, 500);
        }

        return $out;
    }

    /** Wie WsfJoinController::host() — ein Weg, eine Regel. */
    private static function host(string $subdomain): string
    {
        $sub = strtolower(trim($subdomain));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www')
            ? 'glulando.de'
            : $sub . '.glulando.de';
    }
}

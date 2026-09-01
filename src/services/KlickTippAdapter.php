<?php
/**
 * glulando — KlickTipp ESP-Adapter v1.1 (01.09.2026)
 *
 * v1.1: + freie Datenfelder. Ohne sie kann eine KlickTipp-Automation keinen
 *       personalisierten Raum-Link, kein Datum und keine Uhrzeit ausgeben —
 *       die Webinar-Mails muessten dann pro Termin von Hand gebaut werden.
 *       Genau das soll entfallen: EINE Automation je Tag, alles Variable
 *       kommt aus Datenfeldern.
 *       + getFields() (GET /field.json) fuer die spaetere Zuordnung
 *         logischer Namen -> fieldNNNNN im Admin-UI.
 *       + Bestandskontakt: Felder werden per Suche + PUT nachgetragen,
 *         BEVOR getaggt wird. Andere Reihenfolge waere ein Fehler — die
 *         Automation startet mit dem Tag und wuerde sonst die Werte des
 *         letzten Webinars ausliefern.
 * v1.0: Management-API (Session-Cookie), Basis https://api.klicktipp.com
 *
 *   POST /account/login.json      username + password (API-Unterkonto!)
 *   GET  /list.json               Opt-In-Prozesse  -> Zielliste
 *   GET  /tag.json                Tags             -> tag_map
 *   GET  /field.json              Datenfelder      -> field_map
 *   POST /subscriber.json         Kontakt anlegen/aktualisieren
 *   POST /subscriber/search.json  E-Mail -> Kontakt-ID
 *   PUT  /subscriber/{id}.json    Felder eines Bestandskontakts setzen
 *   POST /subscriber/tag.json     Tag nachtragen
 *   POST /account/logout.json
 *
 * esp_connections: api_key_enc = Benutzername, api_secret_enc = Passwort.
 * WICHTIG: KlickTipp erwartet den BENUTZERNAMEN, nicht die E-Mail-Adresse.
 * Empfohlen ist ein Unterkonto mit der Rolle "API".
 *
 * Bewusst NICHT der Listbuilding-Weg (/subscriber/signin mit apikey): der
 * kann weder Listen, Tags noch Felder auslesen — die Dropdowns im Lead-Sync
 * waeren leer und jede ID muesste von Hand abgetippt werden.
 */

namespace Glulando\Services;

class KlickTippAdapter extends EspAdapterBase
{
    private const BASE = 'https://api.klicktipp.com';

    private string $cookie = '';

    public function __construct(private string $user, private string $pass) {}

    /** Session am Ende schliessen (fail-silent, nie blockierend). */
    public function __destruct()
    {
        if ($this->cookie === '') return;
        try { $this->req('POST', '/account/logout.json'); } catch (\Throwable $e) {}
        $this->cookie = '';
    }

    /** Request mit Session-Cookie, Body form-urlencoded (Drupal-Services). */
    private function req(string $method, string $path, array $data = [], bool $auth = true): array
    {
        $h = ['Content-Type: application/x-www-form-urlencoded'];
        if ($auth && $this->cookie !== '') $h[] = 'Cookie: ' . $this->cookie;
        $body = $data !== [] ? http_build_query($data) : null;
        return $this->http($method, self::BASE . $path, $h, $body);
    }

    /** Einmal anmelden, Session fuer die Lebensdauer des Objekts halten. */
    private function login(): array
    {
        if ($this->cookie !== '') return ['ok' => true, 'message' => 'Verbunden'];
        if ($this->user === '' || $this->pass === '') {
            return ['ok' => false, 'message' => 'Benutzername oder Passwort fehlt.'];
        }

        $r = $this->req('POST', '/account/login.json',
            ['username' => $this->user, 'password' => $this->pass], false);

        if (!$this->ok($r['status'])) {
            return ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
        }

        $d = is_array($r['body']) ? $r['body'] : [];
        if (isset($d[0]) && is_array($d[0])) $d = $d[0];

        $name = (string)($d['session_name'] ?? '');
        $sid  = (string)($d['sessid'] ?? '');
        if ($name === '' || $sid === '') {
            return ['ok' => false, 'message' => 'Login ohne Session. Benutzername (nicht E-Mail) pruefen — API gibt es ab Premium.'];
        }

        $this->cookie = $name . '=' . $sid;
        return ['ok' => true, 'message' => 'Verbunden'];
    }

    public function testConnection(): array
    {
        return $this->login();
    }

    public function getLists(): array { return $this->kv('/list.json'); }

    public function getTags(): array { return $this->kv('/tag.json'); }

    /** v1.1: Datenfelder — Grundlage der Zuordnung logischer Namen -> fieldNNNNN. */
    public function getFields(): array { return $this->kv('/field.json'); }

    /** KlickTipp liefert {"id":"Name"} — auf [{id,name}] normalisieren. */
    private function kv(string $path): array
    {
        if (empty($this->login()['ok'])) return [];

        $r = $this->req('GET', $path);
        if (!$this->ok($r['status']) || !is_array($r['body'])) return [];

        $out = [];
        foreach ($r['body'] as $id => $name) {
            if (is_array($name)) $name = $name['name'] ?? '';
            $out[] = ['id' => (string)$id, 'name' => (string)$name];
        }
        return $out;
    }

    /**
     * Datenfelder aus dem Payload einsammeln.
     * Erlaubt sind nur fieldFirstName / fieldLastName und die von KlickTipp
     * vergebenen fieldNNNNN — alles andere wuerde die API mit 406 abweisen
     * und den kompletten Kontakt-Push scheitern lassen.
     */
    private function fieldsOf(array $c): array
    {
        $out = [];
        if (!empty($c['first_name'])) $out['fieldFirstName'] = (string)$c['first_name'];
        if (!empty($c['last_name']))  $out['fieldLastName']  = (string)$c['last_name'];

        $extra = $c['fields'] ?? null;
        if (is_array($extra)) {
            foreach ($extra as $k => $v) {
                $k = (string)$k;
                if (!preg_match('/^field(?:[0-9]{1,12}|FirstName|LastName)$/', $k)) continue;
                if ($v === null || is_array($v)) continue;
                $v = trim((string)$v);
                if ($v === '') continue;
                $out[$k] = mb_substr($v, 0, 500);
            }
        }
        return $out;
    }

    /** E-Mail -> Kontakt-ID. '' wenn nicht gefunden. */
    private function findId(string $email): string
    {
        $r = $this->req('POST', '/subscriber/search.json', ['email' => $email]);
        if (!$this->ok($r['status'])) return '';

        $b = $r['body'];
        if (is_array($b)) {
            if ($b === []) return '';
            $first = reset($b);
            if (is_array($first)) $first = $first['id'] ?? '';
            return trim((string)$first);
        }
        return trim((string)$b);
    }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        $log = $this->login();
        if (empty($log['ok'])) return $log;

        $email = trim((string)($c['email'] ?? ''));
        if ($email === '') return ['ok' => false, 'message' => 'Keine E-Mail im Payload.'];

        $fields = $this->fieldsOf($c);

        $data = ['email' => $email];
        if ($listId !== null && $listId !== '') $data['listid'] = $listId;
        if ($tagId  !== null && $tagId  !== '') $data['tagid']  = $tagId;
        if ($fields !== []) $data['fields'] = $fields;

        $r = $this->req('POST', '/subscriber.json', $data);
        if ($this->ok($r['status'])) return ['ok' => true, 'message' => 'OK'];

        // 406 = Kontakt existiert bereits. Erst die Felder aktualisieren,
        // dann taggen: der Tag startet die Automation, die die Felder liest.
        // Umgekehrte Reihenfolge wuerde Werte des letzten Webinars ausliefern.
        $id = $this->findId($email);
        if ($id === '') {
            return ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
        }

        if ($fields !== []) {
            $this->req('PUT', '/subscriber/' . rawurlencode($id) . '.json', ['fields' => $fields]);
        }

        if ($tagId !== null && $tagId !== '') {
            $t = $this->req('POST', '/subscriber/tag.json', ['email' => $email, 'tagids' => [$tagId]]);
            if ($this->ok($t['status'])) {
                return ['ok' => true, 'message' => 'Kontakt vorhanden — Felder aktualisiert, Tag gesetzt.'];
            }
            return ['ok' => false, 'message' => $this->errText($t['body'], $t['status'])];
        }

        return ['ok' => true, 'message' => 'Kontakt vorhanden — Felder aktualisiert.'];
    }
}

<?php
/**
 * glulando — KlickTipp ESP-Adapter v1.0 (31.08.2026)
 *
 * Management-API (Session-Cookie), Basis https://api.klicktipp.com
 *   POST /account/login.json    username + password (API-Unterkonto!)
 *   GET  /list.json             Opt-In-Prozesse  -> Zielliste
 *   GET  /tag.json              Tags             -> tag_map
 *   POST /subscriber.json       Kontakt anlegen/aktualisieren
 *   POST /subscriber/tag.json   Tag nachtragen, wenn Kontakt schon existiert
 *   POST /account/logout.json
 *
 * esp_connections: api_key_enc = Benutzername, api_secret_enc = Passwort.
 * WICHTIG: KlickTipp erwartet den BENUTZERNAMEN, nicht die E-Mail-Adresse.
 * Empfohlen ist ein Unterkonto mit der Rolle "API".
 *
 * Bewusst NICHT der Listbuilding-Weg (/subscriber/signin mit apikey): der
 * kann weder Listen noch Tags auslesen — die Dropdowns im Lead-Sync waeren
 * leer und jede Tag-ID muesste von Hand abgetippt werden.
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

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        $log = $this->login();
        if (empty($log['ok'])) return $log;

        $email = trim((string)($c['email'] ?? ''));
        if ($email === '') return ['ok' => false, 'message' => 'Keine E-Mail im Payload.'];

        $data = ['email' => $email];
        if ($listId !== null && $listId !== '') $data['listid'] = $listId;
        if ($tagId  !== null && $tagId  !== '') $data['tagid']  = $tagId;

        $fields = [];
        if (!empty($c['first_name'])) $fields['fieldFirstName'] = (string)$c['first_name'];
        if (!empty($c['last_name']))  $fields['fieldLastName']  = (string)$c['last_name'];
        if ($fields !== []) $data['fields'] = $fields;

        $r = $this->req('POST', '/subscriber.json', $data);
        if ($this->ok($r['status'])) return ['ok' => true, 'message' => 'OK'];

        // 406 = Kontakt existiert bereits. Dann wenigstens den Tag setzen,
        // sonst laeuft die Automation beim zweiten Webinar nicht mehr an.
        if ($tagId !== null && $tagId !== '') {
            $t = $this->req('POST', '/subscriber/tag.json', ['email' => $email, 'tagids' => [$tagId]]);
            if ($this->ok($t['status'])) {
                return ['ok' => true, 'message' => 'Kontakt vorhanden — Tag gesetzt.'];
            }
        }

        return ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }
}

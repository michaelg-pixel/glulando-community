<?php
/**
 * glulando — ESP Adapter v1.1 (Autoresponder-Connector)
 * 13.07.2026 / 16.07.2026
 *
 * Ein Adapter pro Anbieter. Identisches Interface, damit die
 * Settings-UI und der Queue-Worker anbieter-agnostisch bleiben.
 *
 * Neuer Anbieter = neue Klasse + Eintrag in EspAdapterFactory::make().
 *
 * v1.1 16.07.2026: + MailjetAdapter (Key+Secret Basic-Auth). Deckt den
 *      DM-Champ -> Mailjet Lead-Sync ab. list_id = Mailjet-Kontaktliste
 *      (z.B. 10642656). Tag-Mapping bei Mailjet nicht noetig (Liste genuegt),
 *      getTags() daher leer.
 */

namespace Glulando\Services;

interface EspAdapterInterface
{
    /** Verbindung pruefen. [ok:bool, message:string] */
    public function testConnection(): array;

    /** Listen fuer Dropdown. [['id'=>..,'name'=>..], ...] */
    public function getLists(): array;

    /** Tags fuer Dropdown. [['id'=>..,'name'=>..], ...] */
    public function getTags(): array;

    /** Kontakt anlegen/aktualisieren. [ok:bool, message:string] */
    public function upsertContact(array $contact, ?string $listId, ?string $tagId): array;
}

abstract class EspAdapterBase implements EspAdapterInterface
{
    protected int $timeout = 12;

    /** @return array{status:int, body:array|string} */
    protected function http(string $method, string $url, array $headers = [], $body = null): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => $headers,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = is_array($body) ? json_encode($body) : $body;
        }
        curl_setopt_array($ch, $opts);
        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => $err ?: 'Netzwerkfehler'];
        }
        $decoded = json_decode((string)$raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : (string)$raw];
    }

    /**
     * HTTP mit Basic-Auth (Mailjet: Key:Secret). Getrennt von http(),
     * damit die Header-basierten Adapter unveraendert bleiben.
     * @return array{status:int, body:array|string}
     */
    protected function httpBasic(string $method, string $url, string $user, string $pass, $body = null): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => $user . ':' . $pass,
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = is_array($body) ? json_encode($body) : $body;
        }
        curl_setopt_array($ch, $opts);
        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err    = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['status' => 0, 'body' => $err ?: 'Netzwerkfehler'];
        }
        $decoded = json_decode((string)$raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : (string)$raw];
    }

    protected function ok(int $status): bool
    {
        return $status >= 200 && $status < 300;
    }

    /** Fehlertext aus beliebiger API-Antwort ziehen. */
    protected function errText($body, int $status): string
    {
        if (is_array($body)) {
            foreach (['message', 'error', 'detail', 'msg', 'ErrorMessage'] as $k) {
                if (!empty($body[$k]) && is_string($body[$k])) return $body[$k];
            }
            return 'HTTP ' . $status;
        }
        $s = trim((string)$body);
        return $s !== '' ? mb_substr($s, 0, 200) : ('HTTP ' . $status);
    }

    public function getTags(): array { return []; }
}

/**
 * Brevo (ehem. Sendinblue) — sauberstes REST, Header: api-key
 * Doku: https://developers.brevo.com/
 */
class BrevoAdapter extends EspAdapterBase
{
    private const BASE = 'https://api.brevo.com/v3';

    public function __construct(private string $apiKey) {}

    private function headers(): array
    {
        return ['api-key: ' . $this->apiKey, 'Content-Type: application/json', 'Accept: application/json'];
    }

    public function testConnection(): array
    {
        $r = $this->http('GET', self::BASE . '/account', $this->headers());
        if ($this->ok($r['status'])) {
            $name = is_array($r['body']) ? ($r['body']['companyName'] ?? '') : '';
            return ['ok' => true, 'message' => 'Verbunden' . ($name ? ' — ' . $name : '')];
        }
        return ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }

    public function getLists(): array
    {
        $r = $this->http('GET', self::BASE . '/contacts/lists?limit=50', $this->headers());
        if (!$this->ok($r['status']) || !is_array($r['body'])) return [];
        $out = [];
        foreach (($r['body']['lists'] ?? []) as $l) {
            $out[] = ['id' => (string)($l['id'] ?? ''), 'name' => (string)($l['name'] ?? '')];
        }
        return $out;
    }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        $body = [
            'email'         => $c['email'],
            'updateEnabled' => true,
            'attributes'    => array_filter([
                'VORNAME'  => $c['first_name'] ?? null,
                'NACHNAME' => $c['last_name'] ?? null,
                'SMS'      => $c['phone'] ?? null,
            ], fn($v) => $v !== null && $v !== ''),
        ];
        if ($listId !== null && $listId !== '') {
            $body['listIds'] = [(int)$listId];
        }
        $r = $this->http('POST', self::BASE . '/contacts', $this->headers(), $body);

        // 400 + duplicate_parameter = Kontakt existiert -> Update per PUT
        if ($r['status'] === 400 && is_array($r['body'])
            && ($r['body']['code'] ?? '') === 'duplicate_parameter') {
            unset($body['email'], $body['updateEnabled']);
            $r = $this->http(
                'PUT',
                self::BASE . '/contacts/' . rawurlencode($c['email']),
                $this->headers(),
                $body
            );
        }

        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'OK']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }
}

/**
 * Quentn — REST + Bearer-Token. Base-URL ist accountspezifisch.
 * $baseUrl z.B. https://meinaccount.quentn.com/public/api/v1
 */
class QuentnAdapter extends EspAdapterBase
{
    private string $base;

    public function __construct(private string $token, string $baseUrl)
    {
        $this->base = rtrim($baseUrl, '/');
    }

    private function headers(): array
    {
        return ['Authorization: Bearer ' . $this->token, 'Content-Type: application/json'];
    }

    public function testConnection(): array
    {
        if ($this->base === '' || !preg_match('#^https://#i', $this->base)) {
            return ['ok' => false, 'message' => 'Quentn API-URL fehlt oder ist kein https.'];
        }
        $r = $this->http('GET', $this->base . '/term', $this->headers());
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'Verbunden']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }

    public function getLists(): array { return []; } // Quentn arbeitet tag-basiert

    public function getTags(): array
    {
        $r = $this->http('GET', $this->base . '/term', $this->headers());
        if (!$this->ok($r['status']) || !is_array($r['body'])) return [];
        $rows = $r['body']['data'] ?? $r['body'];
        $out  = [];
        foreach ((array)$rows as $t) {
            if (!is_array($t)) continue;
            $out[] = ['id' => (string)($t['id'] ?? ''), 'name' => (string)($t['name'] ?? '')];
        }
        return $out;
    }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        $body = array_filter([
            'mail'       => $c['email'],
            'first_name' => $c['first_name'] ?? null,
            'last_name'  => $c['last_name'] ?? null,
        ], fn($v) => $v !== null && $v !== '');

        if ($tagId !== null && $tagId !== '') {
            $body['terms'] = ['tag_ids' => [(int)$tagId]];
        }
        $r = $this->http('POST', $this->base . '/contact', $this->headers(), $body);
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'OK']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }
}

/**
 * GetResponse — X-Auth-Token: api-key XXX
 */
class GetResponseAdapter extends EspAdapterBase
{
    private const BASE = 'https://api.getresponse.com/v3';

    public function __construct(private string $apiKey) {}

    private function headers(): array
    {
        return ['X-Auth-Token: api-key ' . $this->apiKey, 'Content-Type: application/json'];
    }

    public function testConnection(): array
    {
        $r = $this->http('GET', self::BASE . '/accounts', $this->headers());
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'Verbunden']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }

    public function getLists(): array
    {
        $r = $this->http('GET', self::BASE . '/campaigns?perPage=100', $this->headers());
        if (!$this->ok($r['status']) || !is_array($r['body'])) return [];
        $out = [];
        foreach ($r['body'] as $l) {
            if (!is_array($l)) continue;
            $out[] = ['id' => (string)($l['campaignId'] ?? ''), 'name' => (string)($l['name'] ?? '')];
        }
        return $out;
    }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        if ($listId === null || $listId === '') {
            return ['ok' => false, 'message' => 'GetResponse: Liste (Campaign) nicht gesetzt.'];
        }
        $body = array_filter([
            'email'    => $c['email'],
            'name'     => trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: null,
            'campaign' => ['campaignId' => $listId],
        ], fn($v) => $v !== null && $v !== '');

        $r = $this->http('POST', self::BASE . '/contacts', $this->headers(), $body);
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'OK']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }
}

/**
 * Mailjet — REST v3, Basic-Auth (API-Key : Secret-Key).
 * $apiKey = Mailjet API Key, $secret = Mailjet Secret Key.
 * list_id = numerische Kontaktlisten-ID (z.B. 10642656).
 *
 * Kontakt wird idempotent per managecontact/addnoforce zur Liste
 * hinzugefuegt: legt an oder aktualisiert, reaktiviert aber KEINE
 * ausgetragenen Kontakte (DSGVO-freundlich). Kein Tag-Mapping noetig.
 */
class MailjetAdapter extends EspAdapterBase
{
    private const BASE = 'https://api.mailjet.com/v3/REST';

    public function __construct(private string $apiKey, private string $secret) {}

    public function testConnection(): array
    {
        if ($this->apiKey === '' || $this->secret === '') {
            return ['ok' => false, 'message' => 'Mailjet API-Key und Secret erforderlich.'];
        }
        $r = $this->httpBasic('GET', self::BASE . '/contactslist?Limit=1', $this->apiKey, $this->secret);
        if ($r['status'] === 401) {
            return ['ok' => false, 'message' => 'API-Key oder Secret falsch (401).'];
        }
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'Verbunden']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }

    public function getLists(): array
    {
        $r = $this->httpBasic('GET', self::BASE . '/contactslist?Limit=100&Sort=Name+ASC', $this->apiKey, $this->secret);
        if (!$this->ok($r['status']) || !is_array($r['body'])) return [];
        $out = [];
        foreach (($r['body']['Data'] ?? []) as $l) {
            if (!is_array($l) || !empty($l['IsDeleted'])) continue;
            $out[] = ['id' => (string)($l['ID'] ?? ''), 'name' => (string)($l['Name'] ?? '')];
        }
        return $out;
    }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        $email = (string)($c['email'] ?? '');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Keine gueltige E-Mail.'];
        }
        if ($listId === null || $listId === '') {
            return ['ok' => false, 'message' => 'Mailjet: Kontaktliste (list_id) nicht gesetzt.'];
        }

        $name = trim((string)($c['first_name'] ?? '') . ' ' . (string)($c['last_name'] ?? ''));
        $payload = ['Email' => $email, 'Action' => 'addnoforce'];
        if ($name !== '') $payload['Name'] = $name;

        $r = $this->httpBasic(
            'POST',
            self::BASE . '/contactslist/' . rawurlencode($listId) . '/managecontact',
            $this->apiKey,
            $this->secret,
            $payload
        );

        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'OK']
            : ['ok' => false, 'message' => $this->errText($r['body'], $r['status'])];
    }
}

/**
 * Generischer Webhook-Fallback — deckt jedes Tool ab, das Webhooks kann.
 * Postet das Roh-JSON an die vom Kunden hinterlegte URL.
 */
class GenericWebhookAdapter extends EspAdapterBase
{
    public function __construct(private string $url) {}

    private function valid(): bool
    {
        return (bool)preg_match('#^https://#i', $this->url)
            && filter_var($this->url, FILTER_VALIDATE_URL) !== false;
    }

    public function testConnection(): array
    {
        if (!$this->valid()) {
            return ['ok' => false, 'message' => 'Bitte eine gueltige https-URL angeben.'];
        }
        $r = $this->http('POST', $this->url, ['Content-Type: application/json'], ['test' => true]);
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'Ziel-URL antwortet.']
            : ['ok' => false, 'message' => 'Ziel-URL antwortet nicht (' . $r['status'] . ').'];
    }

    public function getLists(): array { return []; }

    public function upsertContact(array $c, ?string $listId, ?string $tagId): array
    {
        if (!$this->valid()) return ['ok' => false, 'message' => 'Ungueltige Webhook-URL.'];
        $r = $this->http('POST', $this->url, ['Content-Type: application/json'], $c);
        return $this->ok($r['status'])
            ? ['ok' => true, 'message' => 'OK']
            : ['ok' => false, 'message' => 'HTTP ' . $r['status']];
    }
}

/**
 * Factory — baut den passenden Adapter aus einer esp_connections-Zeile.
 * Keys werden hier entschluesselt, nirgendwo sonst.
 */
class EspAdapterFactory
{
    public const PROVIDERS = [
        'brevo'       => 'Brevo',
        'quentn'      => 'Quentn',
        'getresponse' => 'GetResponse',
        'mailjet'     => 'Mailjet',
        'webhook'     => 'Anderes Tool (Webhook)',
    ];

    public static function make(object $conn): ?EspAdapterInterface
    {
        $key    = self::dec($conn->api_key_enc ?? null);
        $secret = self::dec($conn->api_secret_enc ?? null);

        switch ((string)($conn->provider ?? '')) {
            case 'brevo':
                return $key !== '' ? new BrevoAdapter($key) : null;
            case 'quentn':
                return ($key !== '' && $secret !== '') ? new QuentnAdapter($key, $secret) : null;
            case 'getresponse':
                return $key !== '' ? new GetResponseAdapter($key) : null;
            case 'mailjet':
                return ($key !== '' && $secret !== '') ? new MailjetAdapter($key, $secret) : null;
            case 'webhook':
                $url = (string)($conn->fallback_url ?? '');
                return $url !== '' ? new GenericWebhookAdapter($url) : null;
        }
        return null;
    }

    private static function dec(?string $enc): string
    {
        if ($enc === null || $enc === '') return '';
        try {
            return (string)EncryptionService::getInstance()->decryptSafe($enc);
        } catch (\Throwable $e) {
            error_log('EspAdapterFactory decrypt: ' . $e->getMessage());
            return '';
        }
    }
}

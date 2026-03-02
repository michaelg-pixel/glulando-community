<?php
/**
 * glulando.de — Autoresponder Service
 * Pusht neue Member in den Autoresponder des Admin-Kunden.
 *
 * Unterstützte Anbieter (via email_provider in webapp_api_configs):
 *   - mailjet       (eigene Kontaktliste)
 *   - klicktipp     (Klick-Tipp API v2)
 *   - activecampaign
 *   - getresponse
 *   - mailchimp
 *   - sendinblue    (Brevo)
 *   - custom        (beliebige REST-API via email_api_url)
 *
 * Wird aufgerufen bei:
 *   - Registrierung (AuthController::register)
 *   - Manuell hinzugefügtes Mitglied (CustomerAdminController::addMember)
 *   - Digistore24 Kauf-Webhook
 *
 * DSGVO: Eintrag erfolgt nur wenn Double-Opt-in via Plattform bereits stattgefunden hat.
 * Der Admin ist verantwortlich für Einhaltung der Datenschutzregeln in seinem Anbieter.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Services\EncryptionService;

class AutoresponderService
{
    private Database $db;
    private EncryptionService $enc;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->enc = EncryptionService::getInstance();
    }

    /**
     * Member in Autoresponder des Admins eintragen.
     * Gibt true zurück wenn erfolgreich oder kein Anbieter konfiguriert.
     *
     * @param int    $webappId   WebApp des Admins
     * @param string $email      E-Mail-Adresse des neuen Members
     * @param string $name       Vorname oder vollständiger Name
     * @param array  $tags       Zusätzliche Tags (optional)
     */
    public function subscribe(int $webappId, string $email, string $name = '', array $tags = []): bool
    {
        $config = $this->loadConfig($webappId);
        if (!$config) return true; // Kein Anbieter = kein Fehler

        $provider = $config['provider'] ?? '';
        $apiKey   = $config['api_key'] ?? '';
        $apiUrl   = $config['api_url'] ?? '';
        $listId   = $config['list_id'] ?? '';

        if (empty($provider) || empty($apiKey)) {
            return true; // Nicht konfiguriert = stiller Erfolg
        }

        $firstName = $this->extractFirstName($name);
        $lastName  = $this->extractLastName($name);

        $result = match($provider) {
            'klicktipp'      => $this->subscribeKlickTipp($apiKey, $listId, $email, $firstName, $lastName, $tags),
            'activecampaign' => $this->subscribeActiveCampaign($apiKey, $apiUrl, $listId, $email, $firstName, $lastName, $tags),
            'getresponse'    => $this->subscribeGetResponse($apiKey, $listId, $email, $firstName, $lastName),
            'mailchimp'      => $this->subscribeMailchimp($apiKey, $listId, $email, $firstName, $lastName, $tags),
            'sendinblue'     => $this->subscribeSendinblue($apiKey, $listId, $email, $firstName, $lastName),
            'mailjet'        => $this->subscribeMailjetList($apiKey, $config['api_secret'] ?? '', $listId, $email, $firstName, $lastName),
            'custom'         => $this->subscribeCustom($apiKey, $apiUrl, $email, $firstName, $lastName, $tags),
            default          => false,
        };

        if (!$result) {
            error_log("AutoresponderService: Subscription failed for {$email} on provider '{$provider}' (webapp {$webappId})");
        }

        return $result;
    }

    /**
     * Member aus Autoresponder austragen (z.B. bei Kündigung/Löschung).
     */
    public function unsubscribe(int $webappId, string $email): bool
    {
        $config = $this->loadConfig($webappId);
        if (!$config) return true;

        $provider = $config['provider'] ?? '';
        $apiKey   = $config['api_key'] ?? '';
        $apiUrl   = $config['api_url'] ?? '';
        $listId   = $config['list_id'] ?? '';

        if (empty($provider) || empty($apiKey)) return true;

        return match($provider) {
            'mailchimp'      => $this->unsubscribeMailchimp($apiKey, $listId, $email),
            'activecampaign' => $this->unsubscribeActiveCampaign($apiKey, $apiUrl, $email),
            'sendinblue'     => $this->unsubscribeSendinblue($apiKey, $email),
            default          => true, // Andere Anbieter: manuell
        };
    }

    /**
     * Anbieter testen — gibt ['success' => bool, 'message' => string] zurück.
     */
    public function testConnection(int $webappId): array
    {
        $config = $this->loadConfig($webappId);
        if (!$config || empty($config['provider'])) {
            return ['success' => false, 'message' => 'Kein Anbieter konfiguriert.'];
        }

        $provider = $config['provider'];
        $apiKey   = $config['api_key'] ?? '';
        $apiUrl   = $config['api_url'] ?? '';

        if (empty($apiKey)) {
            return ['success' => false, 'message' => 'Kein API-Key eingetragen.'];
        }

        return match($provider) {
            'klicktipp'      => $this->testKlickTipp($apiKey),
            'activecampaign' => $this->testActiveCampaign($apiKey, $apiUrl),
            'getresponse'    => $this->testGetResponse($apiKey),
            'mailchimp'      => $this->testMailchimp($apiKey),
            'sendinblue'     => $this->testSendinblue($apiKey),
            'mailjet'        => $this->testMailjetList($apiKey, $config['api_secret'] ?? ''),
            'custom'         => $this->testCustom($apiUrl),
            default          => ['success' => false, 'message' => "Unbekannter Provider: {$provider}"],
        };
    }

    // ═══════════════════════════════════════════════════════════
    //  KLICK-TIPP
    // ═══════════════════════════════════════════════════════════

    private function subscribeKlickTipp(string $apiKey, string $listId, string $email, string $first, string $last, array $tags): bool
    {
        // Klick-Tipp API v2: POST /subscriber
        $data = [
            'email'            => $email,
            'listid'           => $listId,
            'fields'           => [
                'field_firstname' => $first,
                'field_lastname'  => $last,
            ],
        ];
        if (!empty($tags)) {
            $data['tagids'] = $tags;
        }

        $response = $this->httpPost(
            'https://api.klicktipp.com/subscriber',
            $data,
            ['X-Auth-Token: ' . $apiKey, 'Content-Type: application/json']
        );

        return $response['code'] >= 200 && $response['code'] < 300;
    }

    private function testKlickTipp(string $apiKey): array
    {
        $r = $this->httpGet('https://api.klicktipp.com/account', ['X-Auth-Token: ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'Klick-Tipp verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  ACTIVECAMPAIGN
    // ═══════════════════════════════════════════════════════════

    private function subscribeActiveCampaign(string $apiKey, string $apiUrl, string $listId, string $email, string $first, string $last, array $tags): bool
    {
        // Basis-URL aus DB: z.B. https://youraccountname.api-us1.com
        $baseUrl = rtrim($apiUrl, '/');

        // 1. Kontakt anlegen / updaten
        $contactPayload = [
            'contact' => [
                'email'     => $email,
                'firstName' => $first,
                'lastName'  => $last,
            ],
        ];

        $r = $this->httpPost(
            "{$baseUrl}/api/3/contact/sync",
            $contactPayload,
            ['Api-Token: ' . $apiKey, 'Content-Type: application/json']
        );

        if ($r['code'] < 200 || $r['code'] >= 300) return false;

        $contactId = json_decode($r['body'], true)['contact']['id'] ?? null;
        if (!$contactId) return false;

        // 2. Kontakt zur Liste hinzufügen
        if (!empty($listId)) {
            $this->httpPost(
                "{$baseUrl}/api/3/contactLists",
                ['contactList' => ['list' => $listId, 'contact' => $contactId, 'status' => 1]],
                ['Api-Token: ' . $apiKey, 'Content-Type: application/json']
            );
        }

        return true;
    }

    private function unsubscribeActiveCampaign(string $apiKey, string $apiUrl, string $email): bool
    {
        $baseUrl = rtrim($apiUrl, '/');
        // Suche Kontakt
        $r = $this->httpGet("{$baseUrl}/api/3/contacts?email=" . urlencode($email), ['Api-Token: ' . $apiKey]);
        $data = json_decode($r['body'], true);
        $contactId = $data['contacts'][0]['id'] ?? null;
        if (!$contactId) return true;

        // Status auf unsubscribed setzen
        $this->httpPut("{$baseUrl}/api/3/contacts/{$contactId}", ['contact' => ['status' => 2]], ['Api-Token: ' . $apiKey, 'Content-Type: application/json']);
        return true;
    }

    private function testActiveCampaign(string $apiKey, string $apiUrl): array
    {
        $baseUrl = rtrim($apiUrl, '/');
        $r = $this->httpGet("{$baseUrl}/api/3/lists?limit=1", ['Api-Token: ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'ActiveCampaign verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  GETRESPONSE
    // ═══════════════════════════════════════════════════════════

    private function subscribeGetResponse(string $apiKey, string $listId, string $email, string $first, string $last): bool
    {
        $data = [
            'email' => $email,
            'name'  => trim("{$first} {$last}"),
        ];

        if (!empty($listId)) {
            $data['campaign'] = ['campaignId' => $listId];
        }

        $r = $this->httpPost(
            'https://api.getresponse.com/v3/contacts',
            $data,
            ['X-Auth-Token: api-key ' . $apiKey, 'Content-Type: application/json']
        );

        return in_array($r['code'], [200, 201, 202, 409]); // 409 = bereits vorhanden = OK
    }

    private function testGetResponse(string $apiKey): array
    {
        $r = $this->httpGet('https://api.getresponse.com/v3/campaigns?perPage=1', ['X-Auth-Token: api-key ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'GetResponse verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  MAILCHIMP
    // ═══════════════════════════════════════════════════════════

    private function subscribeMailchimp(string $apiKey, string $listId, string $email, string $first, string $last, array $tags): bool
    {
        // API-Key enthält DC: z.B. abc123-us6
        $dc = explode('-', $apiKey);
        $datacenter = end($dc);

        $data = [
            'email_address' => $email,
            'status'        => 'subscribed',
            'merge_fields'  => [
                'FNAME' => $first,
                'LNAME' => $last,
            ],
        ];

        if (!empty($tags)) {
            $data['tags'] = $tags;
        }

        $r = $this->httpPost(
            "https://{$datacenter}.api.mailchimp.com/3.0/lists/{$listId}/members",
            $data,
            ['Authorization: Basic ' . base64_encode("anystring:{$apiKey}"), 'Content-Type: application/json']
        );

        return in_array($r['code'], [200, 201]); // 200 = update, 201 = create
    }

    private function unsubscribeMailchimp(string $apiKey, string $listId, string $email): bool
    {
        $dc = explode('-', $apiKey); $datacenter = end($dc);
        $hash = md5(strtolower($email));
        $r = $this->httpPatch(
            "https://{$datacenter}.api.mailchimp.com/3.0/lists/{$listId}/members/{$hash}",
            ['status' => 'unsubscribed'],
            ['Authorization: Basic ' . base64_encode("anystring:{$apiKey}"), 'Content-Type: application/json']
        );
        return $r['code'] === 200;
    }

    private function testMailchimp(string $apiKey): array
    {
        $dc = explode('-', $apiKey); $datacenter = end($dc);
        $r = $this->httpGet("https://{$datacenter}.api.mailchimp.com/3.0/", ['Authorization: Basic ' . base64_encode("anystring:{$apiKey}")]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'Mailchimp verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  SENDINBLUE / BREVO
    // ═══════════════════════════════════════════════════════════

    private function subscribeSendinblue(string $apiKey, string $listId, string $email, string $first, string $last): bool
    {
        $data = [
            'email'      => $email,
            'attributes' => ['FIRSTNAME' => $first, 'LASTNAME' => $last],
            'updateEnabled' => true,
        ];

        if (!empty($listId)) {
            $data['listIds'] = [(int) $listId];
        }

        $r = $this->httpPost(
            'https://api.brevo.com/v3/contacts',
            $data,
            ['api-key: ' . $apiKey, 'Content-Type: application/json']
        );

        return in_array($r['code'], [200, 201, 204]);
    }

    private function unsubscribeSendinblue(string $apiKey, string $email): bool
    {
        $r = $this->httpPut(
            'https://api.brevo.com/v3/contacts/' . urlencode($email),
            ['emailBlacklisted' => true],
            ['api-key: ' . $apiKey, 'Content-Type: application/json']
        );
        return in_array($r['code'], [200, 204]);
    }

    private function testSendinblue(string $apiKey): array
    {
        $r = $this->httpGet('https://api.brevo.com/v3/account', ['api-key: ' . $apiKey]);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'Brevo/Sendinblue verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  MAILJET (Kontaktliste)
    // ═══════════════════════════════════════════════════════════

    private function subscribeMailjetList(string $apiKey, string $apiSecret, string $listId, string $email, string $first, string $last): bool
    {
        if (empty($apiSecret)) return false;

        $data = [
            'Action'    => 'addnoforce',
            'Contacts'  => [[
                'Email'      => $email,
                'Name'       => trim("{$first} {$last}"),
                'Properties' => ['firstname' => $first, 'lastname' => $last],
            ]],
        ];

        $r = $this->httpPost(
            "https://api.mailjet.com/v3/REST/contactslist/{$listId}/managemanycontacts",
            $data,
            ['Content-Type: application/json'],
            $apiKey . ':' . $apiSecret
        );

        return in_array($r['code'], [200, 201]);
    }

    private function testMailjetList(string $apiKey, string $apiSecret): array
    {
        if (empty($apiSecret)) return ['success' => false, 'message' => 'API Secret fehlt.'];
        $r = $this->httpGet('https://api.mailjet.com/v3/REST/contactslist?Limit=1', [], $apiKey . ':' . $apiSecret);
        return ['success' => $r['code'] === 200, 'message' => $r['code'] === 200 ? 'Mailjet-Liste verbunden ✅' : "HTTP {$r['code']}"];
    }

    // ═══════════════════════════════════════════════════════════
    //  CUSTOM (beliebige REST-API)
    // ═══════════════════════════════════════════════════════════

    private function subscribeCustom(string $apiKey, string $apiUrl, string $email, string $first, string $last, array $tags): bool
    {
        if (empty($apiUrl)) return false;

        $r = $this->httpPost(
            $apiUrl,
            ['email' => $email, 'first_name' => $first, 'last_name' => $last, 'tags' => $tags],
            ['Authorization: Bearer ' . $apiKey, 'Content-Type: application/json']
        );

        return $r['code'] >= 200 && $r['code'] < 300;
    }

    private function testCustom(string $apiUrl): array
    {
        if (empty($apiUrl)) return ['success' => false, 'message' => 'API-URL fehlt.'];
        return ['success' => true, 'message' => 'Custom-API gespeichert. Teste beim ersten Subscriber.'];
    }

    // ═══════════════════════════════════════════════════════════
    //  CONFIG LADEN
    // ═══════════════════════════════════════════════════════════

    private function loadConfig(int $webappId): ?array
    {
        $row = $this->db->queryOne(
            "SELECT email_provider, email_api_key, email_api_url, email_list_id, mailjet_api_secret
             FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if (!$row || empty($row->email_provider)) return null;

        return [
            'provider'   => $row->email_provider,
            'api_key'    => $this->enc->decryptSafe($row->email_api_key ?? ''),
            'api_secret' => $this->enc->decryptSafe($row->mailjet_api_secret ?? ''),
            'api_url'    => $row->email_api_url ?? '',
            'list_id'    => $row->email_list_id ?? '',
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  HTTP HELPERS
    // ═══════════════════════════════════════════════════════════

    private function httpPost(string $url, array $data, array $headers = [], string $userPwd = ''): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($userPwd) curl_setopt($ch, CURLOPT_USERPWD, $userPwd);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => (int) $code, 'body' => (string) $body];
    }

    private function httpGet(string $url, array $headers = [], string $userPwd = ''): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($userPwd) curl_setopt($ch, CURLOPT_USERPWD, $userPwd);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => (int) $code, 'body' => (string) $body];
    }

    private function httpPut(string $url, array $data, array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'PUT',
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => (int) $code, 'body' => (string) $body];
    }

    private function httpPatch(string $url, array $data, array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => 'PATCH',
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => (int) $code, 'body' => (string) $body];
    }

    // ═══════════════════════════════════════════════════════════
    //  NAME HELPERS
    // ═══════════════════════════════════════════════════════════

    private function extractFirstName(string $name): string
    {
        $parts = explode(' ', trim($name), 2);
        return $parts[0] ?? $name;
    }

    private function extractLastName(string $name): string
    {
        $parts = explode(' ', trim($name), 2);
        return $parts[1] ?? '';
    }
}

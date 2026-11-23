<?php
/**
 * glulando.de - Mailjet Contact Service v1.3
 *
 * v1.3: + LESE-Methoden fuer SuperAdmin-Kampagnen-Bereich:
 *       - getLists(): alle Mailjet-Kontaktlisten (Id, Name, SubscriberCount)
 *       - getContactsInList(): Kontakte einer Liste mit Pagination (max 1000/Call)
 *       Genutzt um Mailjet-Leads im SuperAdmin anzuzeigen + (mit Glulando-Filtern)
 *       gezielt anzuschreiben. Lesend, veraendert nichts in Mailjet.
 * v1.2: Properties (firstname/lastname) aus Payload entfernt (HTTP 400).
 * v1.1: Keys via MailjetConfigHelper aus webapp_api_configs (mit .env Fallback).
 *
 * Fuegt Kontakte in eine Mailjet-Kontaktliste ein (z.B. "Glulando" Liste 10583213)
 * und liest Listen/Kontakte aus. Mailjet REST API v3.
 *
 * Design-Prinzip: Fail silent bei Schreib-Ops. Lese-Ops geben leeres
 * Array + Fehlerflag zurueck statt zu werfen.
 */

namespace Glulando\Services;

class MailjetContactService
{
    private string $apiKey;
    private string $apiSecret;
    private string $baseUrl = 'https://api.mailjet.com/v3/REST';
    private int $defaultListId;

    private const FALLBACK_LIST_ID = 10583213; // Liste "Glulando"

    public function __construct()
    {
        $cfg = MailjetConfigHelper::resolve();
        $this->apiKey    = $cfg['key'];
        $this->apiSecret = $cfg['secret'];
        $envList = (int)(getenv('MAILJET_CONTACT_LIST_ID') ?: 0);
        $this->defaultListId = $envList > 0 ? $envList : self::FALLBACK_LIST_ID;
    }

    public function isConfigured(): bool
    {
        // Im SMTP-Betrieb (MAIL_TRANSPORT=smtp) gehen keine Personendaten mehr an Mailjet.
        if (MailSmtpBridge::enabled()) return false;
        return $this->apiKey !== '' && $this->apiSecret !== '';
    }

    /**
     * Fuegt einen Kontakt zur Mailjet-Liste hinzu (oder aktualisiert ihn).
     */
    public function addToList(
        string $email,
        string $firstName = '',
        string $lastName = '',
        ?int $listId = null,
        string $action = 'addnoforce'
    ): bool {
        if (MailSmtpBridge::enabled()) return false;   // bewusst still: kein Sync mehr
        if (!$this->isConfigured()) {
            error_log('[MailjetContact] API keys nicht konfiguriert - Skip');
            return false;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log('[MailjetContact] Ungueltige Email: ' . $email);
            return false;
        }

        $listId = $listId ?: $this->defaultListId;
        $name   = trim($firstName . ' ' . $lastName);

        $payload = [
            'Email'  => $email,
            'Action' => $action,
        ];
        if ($name !== '') {
            $payload['Name'] = $name;
        }

        return $this->post("/contactslist/{$listId}/managecontact", $payload);
    }

    public function removeFromList(string $email, ?int $listId = null): bool
    {
        return $this->addToList($email, '', '', $listId, 'remove');
    }

    /**
     * v1.3: Alle Kontaktlisten des Mailjet-Accounts abrufen.
     * @return array<int,array{id:int,name:string,subscriber_count:int}>
     */
    public function getLists(int $limit = 100): array
    {
        if (!$this->isConfigured()) return [];
        $limit = max(1, min(1000, $limit));
        $res = $this->get('/contactslist', ['Limit' => $limit, 'Sort' => 'Name ASC']);
        if (!$res['ok'] || !isset($res['data']['Data'])) return [];

        $out = [];
        foreach ($res['data']['Data'] as $row) {
            // Geloeschte/leere Listen ueberspringen
            if (!empty($row['IsDeleted'])) continue;
            $out[] = [
                'id'               => (int)($row['ID'] ?? 0),
                'name'             => (string)($row['Name'] ?? ''),
                'subscriber_count' => (int)($row['SubscriberCount'] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * v1.3: Kontakte einer Liste abrufen (paginiert).
     * Nutzt /contact?ContactsList={id} -> Email + Name + Status in EINEM Call
     * (max 1000/Call). Kein N+1. Offset zum Blaettern bei groesseren Listen.
     *
     * @return array{ok:bool,total:int,contacts:array<int,array{email:string,name:string,contact_id:int}>}
     */
    public function getContactsInList(int $listId, int $limit = 1000, int $offset = 0): array
    {
        $fail = ['ok' => false, 'total' => 0, 'contacts' => []];
        if (!$this->isConfigured() || $listId <= 0) return $fail;
        $limit  = max(1, min(1000, $limit));
        $offset = max(0, $offset);

        $res = $this->get('/contact', [
            'ContactsList' => $listId,
            'Limit'        => $limit,
            'Offset'       => $offset,
        ]);
        if (!$res['ok'] || !isset($res['data']['Data'])) return $fail;

        $total = (int)($res['data']['Total'] ?? count($res['data']['Data']));
        $rows  = $res['data']['Data'];

        $contacts = [];
        foreach ($rows as $c) {
            $email = (string)($c['Email'] ?? '');
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) continue;
            // Ausgetragene/blockierte ueberspringen (DSGVO + Zustellbarkeit).
            if (!empty($c['IsExcludedFromCampaigns'])) continue;
            $contacts[] = [
                'email'      => $email,
                'name'       => (string)($c['Name'] ?? ''),
                'contact_id' => (int)($c['ID'] ?? 0),
            ];
        }
        return ['ok' => true, 'total' => $total, 'contacts' => $contacts];
    }

    private function post(string $path, array $data): bool
    {
        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => "{$this->apiKey}:{$this->apiSecret}",
        ]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            error_log("[MailjetContact] cURL: {$err}");
            return false;
        }
        if ($httpCode >= 400) {
            $decoded = json_decode($body, true);
            $msg = $decoded['ErrorMessage']
                ?? $decoded['Messages'][0]['Errors'][0]['ErrorMessage']
                ?? "HTTP {$httpCode}";
            error_log("[MailjetContact] API ({$httpCode}): {$msg}");
            return false;
        }
        return true;
    }

    /**
     * v1.3: GET-Helper. Gibt ['ok'=>bool,'data'=>array] zurueck (wirft nie).
     * @return array{ok:bool,data:array}
     */
    private function get(string $path, array $query): array
    {
        $url = $this->baseUrl . $path;
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => "{$this->apiKey}:{$this->apiSecret}",
        ]);
        $body     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err      = curl_error($ch);
        curl_close($ch);

        if ($err !== '') {
            error_log("[MailjetContact] GET cURL: {$err}");
            return ['ok' => false, 'data' => []];
        }
        if ($httpCode >= 400) {
            error_log("[MailjetContact] GET API ({$httpCode}) {$path}");
            return ['ok' => false, 'data' => []];
        }
        $decoded = json_decode((string)$body, true);
        if (!is_array($decoded)) return ['ok' => false, 'data' => []];
        return ['ok' => true, 'data' => $decoded];
    }
}

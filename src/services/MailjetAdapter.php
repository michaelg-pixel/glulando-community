<?php
/**
 * glulando — Mailjet ESP-Adapter (REST v3, Basic-Auth Key:Secret)
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4).
 *
 * $apiKey = Mailjet API Key, $secret = Mailjet Secret Key.
 * list_id = numerische Kontaktlisten-ID (z.B. 10642656).
 * Idempotent per managecontact/addnoforce: legt an oder aktualisiert,
 * reaktiviert aber KEINE ausgetragenen Kontakte (DSGVO-freundlich).
 */

namespace Glulando\Services;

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

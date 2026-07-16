<?php
/**
 * glulando — Brevo (ehem. Sendinblue) ESP-Adapter
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4).
 * Header: api-key. Doku: https://developers.brevo.com/
 */

namespace Glulando\Services;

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

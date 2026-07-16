<?php
/**
 * glulando — GetResponse ESP-Adapter
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4).
 * Header: X-Auth-Token: api-key XXX
 */

namespace Glulando\Services;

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

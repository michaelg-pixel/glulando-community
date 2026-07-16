<?php
/**
 * glulando — Quentn ESP-Adapter (REST + Bearer-Token)
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4).
 * Base-URL accountspezifisch, z.B. https://xxx.quentn.com/public/api/v1
 */

namespace Glulando\Services;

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

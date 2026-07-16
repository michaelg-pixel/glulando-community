<?php
/**
 * glulando — Generischer Webhook-ESP-Adapter
 * 16.07.2026 — aus EspAdapter.php ausgelagert (PSR-4).
 * Postet das Kontakt-JSON an eine beliebige https-URL (Zapier/Make/n8n).
 */

namespace Glulando\Services;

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

<?php
/**
 * glulando.de — MailserverEventController v1.0 (23.11.2026)
 *
 * Ereignisse des EIGENEN Mailservers (Hetzner) — Ersatz fuer den Mailjet-Webhook.
 * Mailjet meldete harte Bounces, Beschwerden und Abmeldungen selbst; ein eigener
 * Server bekommt sie als Fehlermail (DSN) in sein Postfach. Ein kleines Skript
 * auf dem Mailserver liest sie und meldet sie hierher:
 *
 *   POST /api/v1/webhooks/mailserver?secret=<MAILSERVER_WEBHOOK_SECRET>
 *   {"events":[{"type":"hard_bounce","email":"a@b.de","detail":"550 5.1.1 user unknown"}]}
 *   (oder ein einzelnes Objekt; type: hard_bounce | soft_bounce | blocked | complaint | unsub)
 *
 * Die Verarbeitung ist dieselbe wie beim Mailjet-Webhook (Sperrliste, Kontaktstatus,
 * Aufwaermungs-Bremse): hier wird nur das Format uebersetzt. Soft Bounces
 * (Postfach voll) sperren nie.
 *
 * Ohne MAILSERVER_WEBHOOK_SECRET in der .env nimmt die Route nichts an.
 */

namespace Glulando\Controllers;

class MailserverEventController
{
    /** Mailserver-Ereignis in das Mailjet-Format, das MailjetEventController kennt. null = unbekannt. */
    public static function toMailjetEvent(array $ev): ?array
    {
        $type = strtolower(trim((string)($ev['type'] ?? '')));
        $email = trim((string)($ev['email'] ?? ''));
        $detail = trim((string)($ev['detail'] ?? ''));
        if ($email === '') return null;
        return match ($type) {
            'hard_bounce' => ['event' => 'bounce', 'email' => $email, 'hard_bounce' => true, 'error' => $detail],
            'soft_bounce' => ['event' => 'bounce', 'email' => $email, 'hard_bounce' => false, 'error' => $detail],
            'blocked'     => ['event' => 'blocked', 'email' => $email, 'error' => $detail],
            'complaint'   => ['event' => 'spam', 'email' => $email, 'source' => $detail !== '' ? $detail : 'complaint'],
            'unsub'       => ['event' => 'unsub', 'email' => $email],
            default       => null,
        };
    }

    public function webhook(array $params = []): void
    {
        $expected = (string)($_ENV['MAILSERVER_WEBHOOK_SECRET'] ?? getenv('MAILSERVER_WEBHOOK_SECRET') ?: '');
        $given = (string)($_GET['secret'] ?? '');
        if ($expected === '' || !hash_equals($expected, $given)) {
            error_log('[MailserverEvent] Abgewiesen (Secret fehlt oder falsch)');
            $this->ok(['ignored' => true]);
            return;
        }

        $data = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($data)) { $this->ok(['events' => 0]); return; }
        $events = isset($data['events']) && is_array($data['events']) ? $data['events'] : (isset($data['type']) ? [$data] : $data);

        $handler = new MailjetEventController();
        $seen = 0; $handled = 0;
        foreach ($events as $ev) {
            if (!is_array($ev)) continue;
            $seen++;
            $mj = self::toMailjetEvent($ev);
            if ($mj !== null && $handler->handleEvent($mj)) $handled++;
        }
        $this->ok(['events' => $seen, 'suppressed' => $handled]);
    }

    private function ok(array $data): void
    {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'data' => $data]);
        exit;
    }
}

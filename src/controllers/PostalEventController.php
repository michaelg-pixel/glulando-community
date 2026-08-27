<?php
/**
 * glulando.de — PostalEventController v1.0 (27.08.2026)
 *
 * Empfaengt die Webhooks des EIGENEN Postal-Servers und pflegt daraus die
 * Sperrliste (mail_suppression) sowie den Kontaktstatus.
 *
 *   POST /api/v1/webhooks/postal?secret=…
 *
 * WARUM DAS DER FEHLENDE BAUSTEIN WAR: der automatische Stopp
 * (ArWarmupService) misst Bounce- und Beschwerdequoten aus
 * contacts.status und mail_suppression. Ohne Rueckkanal blieben beide
 * Quellen leer — die Bremse haette also nie ausgeloest, egal wie schlecht
 * die Zustellung wirklich lief. Bei einem eigenen Mailserver haengt der
 * Ruf der IP an uns allein; ein blinder Versand ist dort teurer als bei
 * jedem Anbieter.
 *
 * ABGRENZUNG zu SnsEventController: der gehoert zu Amazon SES und ist
 * Altbestand. Der aktive Weg ist Postal (ArTransport::POSTAL).
 *
 * EINRICHTUNG in Postal (Organisation -> Webhooks -> Add Webhook):
 *   URL:    https://glulando.de/api/v1/webhooks/postal?secret=<POSTAL_WEBHOOK_SECRET>
 *   Events: MessageDeliveryFailed, MessageBounced, MessageHeld
 *
 * ABSICHERUNG: Postal signiert zwar (X-Postal-Signature), der oeffentliche
 * Schluessel unterscheidet sich aber je Installation und muesste gepflegt
 * werden. Stattdessen ein Secret in der URL, verglichen mit hash_equals.
 * Ohne gesetztes Secret verweigert der Endpunkt — ein offener Endpunkt
 * liesse jeden fremde Adressen sperren.
 *
 * ANTWORT IMMER 200: Postal wiederholt bei Fehlerstatus und schaltet den
 * Webhook nach anhaltenden Problemen ab. Ein unverstandenes Ereignis darf
 * das nicht ausloesen — Fehler landen im Log, nicht im Statuscode.
 *
 * WAS NICHT SPERRT: SoftFail. Das heisst "Postfach voll" oder "Server
 * gerade nicht erreichbar" — die Adresse lebt. Wer darauf sperrt, verliert
 * echte Empfaenger.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\MailSuppressionService;

class PostalEventController
{
    public function webhook(array $params = []): void
    {
        $expected = (string)($_ENV['POSTAL_WEBHOOK_SECRET'] ?? '');
        if ($expected === '') $expected = (string)(getenv('POSTAL_WEBHOOK_SECRET') ?: '');

        $given = (string)($_GET['secret'] ?? ($_SERVER['HTTP_X_POSTAL_SECRET'] ?? ''));

        if ($expected === '' || !hash_equals($expected, $given)) {
            error_log('[PostalEvent] Abgewiesen (Secret fehlt oder falsch)');
            $this->ok(['ignored' => true]);
            return;
        }

        $data = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($data)) { $this->ok(['events' => 0]); return; }

        // Postal sendet {event, payload, timestamp, uuid}. Aeltere Fassungen
        // liefern den Rumpf direkt — beides wird angenommen.
        $event   = (string)($data['event'] ?? '');
        $payload = is_array($data['payload'] ?? null) ? $data['payload'] : $data;

        $done = false;
        try {
            $done = $this->handle($event, $payload);
        } catch (\Throwable $e) {
            error_log('[PostalEvent] Verarbeitung: ' . $e->getMessage());
        }

        $this->ok(['event' => $event, 'suppressed' => $done]);
    }

    // ────────────────────────────────────────────── Ereignisse

    /** @return bool true, wenn eine Sperre gesetzt wurde */
    private function handle(string $event, array $p): bool
    {
        switch ($event) {
            case 'MessageDeliveryFailed':
                // status: HardFail | SoftFail. Nur HardFail sperrt.
                $status = strtolower((string)($p['status'] ?? ''));
                if ($status !== 'hardfail') return false;

                return $this->suppress(
                    $this->mailOf($p['message'] ?? null),
                    'hard_bounce',
                    (string)($p['details'] ?? $p['output'] ?? 'HardFail')
                );

            case 'MessageBounced':
                // Ein echter Bounce-Report ist beim Absender eingegangen.
                return $this->suppress(
                    $this->mailOf($p['original_message'] ?? null),
                    'hard_bounce',
                    'bounce report'
                );

            case 'MessageHeld':
                // Der Zielserver hat die Nachricht zurueckgewiesen (Blockade,
                // Sperrliste, Ruf). Adresse selbst kann leben, der Weg dorthin
                // ist aber zu — deshalb 'blocked'.
                return $this->suppress(
                    $this->mailOf($p['message'] ?? null),
                    'blocked',
                    (string)($p['details'] ?? 'held')
                );

            // Postal meldet Beschwerden nicht von sich aus. Kommt eine ueber
            // eine eingerichtete Feedback-Schleife, traegt sie diesen Namen.
            case 'MessageComplaint':
            case 'SpamComplaint':
                return $this->suppress(
                    $this->mailOf($p['message'] ?? $p['original_message'] ?? null),
                    'spam',
                    'complaint'
                );

            default:
                // MessageSent, MessageLoaded, MessageLinkClicked und
                // DomainDNSError haben hier keine Sperrwirkung. Oeffnungen
                // und Klicks zaehlt der eigene Weg (ArTrackingService) —
                // verlaesslicher und ohne Doppelzaehlung.
                return false;
        }
    }

    /** Empfaengeradresse aus einem Postal-Nachrichtenobjekt. */
    private function mailOf(mixed $m): string
    {
        if (!is_array($m)) return '';
        $mail = strtolower(trim((string)($m['to'] ?? '')));
        // Gelegentlich "Name <adresse>" — Klammerinhalt gewinnt.
        if (preg_match('/<([^>]+)>/', $mail, $hit)) $mail = trim($hit[1]);
        return filter_var($mail, FILTER_VALIDATE_EMAIL) ? $mail : '';
    }

    /**
     * Sperren und den Kontaktstatus nachziehen.
     *
     * BEIDES ist noetig: ArDeliverabilityService rechnet aus
     * mail_suppression, ArWarmupService aus contacts.status. Wird nur eine
     * Seite gepflegt, laufen Anzeige und Bremse auseinander.
     */
    private function suppress(string $email, string $reason, string $detail): bool
    {
        if ($email === '') return false;

        $ok = MailSuppressionService::suppress(
            $email,
            $reason,
            mb_substr(trim($detail), 0, 255) ?: null,
            $this->webappOf($email),
            'postal'
        );

        if ($ok) {
            error_log('[PostalEvent] ' . $reason . ' -> gesperrt: ' . $email);
            $this->markContacts($email, $reason);
        }
        return $ok;
    }

    /**
     * Mandant zur Adresse — nur zur Ablage in der Sperrzeile. Die Sperre
     * selbst wirkt bewusst mandantenuebergreifend: der Ruf haengt am
     * gemeinsamen Versandweg, nicht am einzelnen Kunden.
     */
    private function webappOf(string $email): ?int
    {
        try {
            $row = Database::getInstance()->queryOne(
                'SELECT webapp_id FROM contacts WHERE email = ? ORDER BY id ASC LIMIT 1',
                [$email]
            );
            return $row ? (int)$row->webapp_id : null;
        } catch (\Throwable $e) {
            error_log('[PostalEvent] webappOf: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Kontaktstatus setzen. Eine bestehende Abmeldung bleibt unangetastet —
     * sie ist die staerkere Willenserklaerung und darf nicht von einem
     * technischen Ereignis ueberschrieben werden.
     */
    private function markContacts(string $email, string $reason): void
    {
        $status = $reason === 'spam' ? 'complained' : 'bounced';
        try {
            Database::getInstance()->execute(
                "UPDATE contacts
                    SET status = ?, updated_at = UTC_TIMESTAMP()
                  WHERE email = ? AND status <> 'unsubscribed'",
                [$status, $email]
            );
        } catch (\Throwable $e) {
            error_log('[PostalEvent] markContacts: ' . $e->getMessage());
        }
    }

    /** Postal erwartet 200 — sonst Wiederholung und irgendwann Abschaltung. */
    private function ok(array $data): void
    {
        http_response_code(200);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => true] + $data);
        exit;
    }
}

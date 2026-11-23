<?php
/**
 * MailSmtpBridge v1.0 (23.11.2026)
 *
 * ALLE SYSTEMMAILS UEBER DEN EIGENEN SERVER. Bisher geht jede Mail des Haupt-
 * MailService (Zugangs-Links, Passwoerter, Willkommen, Kampagnen-Mails) ueber
 * die Mailjet-API. Mailjet sperrt die Server-IP, und der Nutzer will den
 * gesamten Versand auf den eigenen Hetzner-Mailserver legen. Dieser Schalter
 * schickt dieselben Mails stattdessen ueber SMTP (SmtpMailClient, AR_SMTP_*).
 *
 * SCHALTER: MAIL_TRANSPORT=smtp in der .env. Ohne diese Zeile aendert sich
 * NICHTS (Mailjet bleibt). Umgestellt wird erst, wenn der Server steht und
 * `php cli/ar-smtp-setup.php --test=<adresse>` eine Testmail angenommen hat.
 *
 * Der MailService baut weiter seine Mailjet-Nachricht; hier wird sie nur in
 * das SMTP-Format uebersetzt. Sperrliste, Abmelde-Link, Rechtsfuss und
 * List-Unsubscribe bleiben dadurch unveraendert.
 *
 * NICHT UNTERSTUETZT: Mailjet-gehostete Vorlagen (TemplateID) — sie liegen bei
 * Mailjet und lassen sich nicht ueber SMTP senden. Der Aufruf scheitert dann
 * mit klarer Meldung, statt still etwas anderes zu senden.
 */

namespace Glulando\Services;

class MailSmtpBridge
{
    public static function enabled(): bool
    {
        return strtolower(trim((string)(getenv('MAIL_TRANSPORT') ?: ''))) === 'smtp';
    }

    public static function configured(): bool
    {
        return (new SmtpMailClient())->configured();
    }

    /**
     * Mailjet-Nachricht (Eintrag aus 'Messages') in die Felder des SMTP-Clients.
     *
     * @return array{ok:bool,error:string,mail?:array}
     */
    public static function translate(array $payload): array
    {
        $m = $payload['Messages'][0] ?? null;
        if (!is_array($m)) return ['ok' => false, 'error' => 'Keine Nachricht im Auftrag.'];
        if (isset($m['TemplateID'])) {
            return ['ok' => false, 'error' => 'Mailjet-Vorlagen (TemplateID) lassen sich nicht ueber SMTP senden.'];
        }

        $to = trim((string)($m['To'][0]['Email'] ?? ''));
        $from = trim((string)($m['From']['Email'] ?? ''));
        $unsub = trim((string)($m['Headers']['List-Unsubscribe'] ?? ''), " <>\t\r\n");
        $mail = [
            'to'        => $to,
            'from'      => $from,
            'from_name' => (string)($m['From']['Name'] ?? ''),
            'subject'   => (string)($m['Subject'] ?? ''),
            'html'      => (string)($m['HTMLPart'] ?? ''),
            'text'      => (string)($m['TextPart'] ?? ''),
        ];
        if ($unsub !== '') $mail['unsub_url'] = $unsub;
        return ['ok' => true, 'error' => '', 'mail' => $mail];
    }

    /**
     * Eine Mailjet-Nachricht mit MEHREREN Empfaengern (Admin-Hinweise) als einzelne SMTP-Mails senden.
     * Ein Empfaenger je Mail: so sieht keiner die Adressen der anderen.
     *
     * @return array{ok:bool,error:string}  ok = mindestens eine Mail wurde angenommen
     */
    public static function deliverMany(array $payload): array
    {
        $m = $payload['Messages'][0] ?? null;
        if (!is_array($m) || empty($m['To']) || !is_array($m['To'])) return ['ok' => false, 'error' => 'Keine Empfaenger.'];
        $okCount = 0;
        $errors = [];
        foreach ($m['To'] as $to) {
            $one = $payload;
            $one['Messages'][0]['To'] = [$to];
            $r = self::deliver($one);
            if ($r['ok']) $okCount++; else $errors[] = $r['error'];
        }
        return ['ok' => $okCount > 0, 'error' => $okCount > 0 ? '' : implode(' | ', array_slice(array_unique($errors), 0, 2))];
    }

    /** Dienstleister-Zeile fuer die Datenschutzerklaerung: eigener Server (Hetzner) statt Mailjet. */
    public static function processorName(): string
    {
        return self::enabled() ? 'Hetzner Online GmbH (eigener E-Mail-Server)' : 'Mailjet SAS (Sinch)';
    }

    /** @return array{ok:bool,error:string,id:string} */
    public static function deliver(array $payload): array
    {
        $t = self::translate($payload);
        if (!$t['ok']) return ['ok' => false, 'error' => $t['error'], 'id' => ''];
        $r = (new SmtpMailClient())->send($t['mail']);
        return ['ok' => !empty($r['ok']), 'error' => (string)($r['error'] ?? ''), 'id' => (string)($r['message_id'] ?? '')];
    }
}

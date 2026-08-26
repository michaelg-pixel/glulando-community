<?php
/**
 * glulando.de — PostalMailClient v1.0 (26.08.2026)
 *
 * Zugang zur HTTP-API eines eigenen Postal-Servers (postalserver.io).
 * Bewusst schmal und in der Form von AwsSesClient gehalten, damit beide
 * Wege austauschbar sind: gleiche Rueckgabe, gleiche Schluessel.
 *
 * WARUM UEBERHAUPT: SES verweigert derzeit den Produktionszugriff. Postal
 * laeuft auf einem eigenen VPS, kostet unabhaengig vom Volumen und liegt
 * vollstaendig in der EU. Der Preis dafuer ist, dass Ruf und Zustellung
 * an uns haengen — deshalb faehrt der Versand nur mit Aufwaermkurve.
 *
 * NICHT ENTHALTEN: Domainpruefung. Postal verwaltet Domains in der eigenen
 * Oberflaeche; DKIM-Satz und Bestaetigung passieren dort. In
 * autoresponder_accounts wird domain_status danach von Hand auf 'verified'
 * gesetzt. Fuer den Eigenbetrieb reicht das; kommen Kunden dazu, braucht es
 * einen Abgleich ueber die Postal-Domains-API.
 *
 * FAIL-SILENT wie bei SES: keine Ausnahmen nach aussen, jeder Aufruf
 * liefert ['ok'=>bool,'status'=>int,'body'=>array,'error'=>string].
 *
 * KONFIGURATION (.env):
 *   POSTAL_URL      z. B. https://mail.news.michael-gluska.de
 *   POSTAL_API_KEY  Server-Schluessel aus der Postal-Oberflaeche
 *
 * Fehlt eines von beiden, meldet configured() false — es passiert nichts,
 * nichts schlaegt fehl.
 */

namespace Glulando\Services;

class PostalMailClient
{
    private string $base;
    private string $key;

    public function __construct(?string $base = null, ?string $key = null)
    {
        $this->base = rtrim(trim((string)($base ?? (getenv('POSTAL_URL') ?: ''))), '/');
        $this->key  = trim((string)($key ?? (getenv('POSTAL_API_KEY') ?: '')));
    }

    public function configured(): bool
    {
        return $this->base !== '' && $this->key !== '';
    }

    /**
     * Eine Mail senden.
     *
     * @param array $m from, from_name, to, subject, html, text, reply_to,
     *                 unsub_url (optional, erzeugt List-Unsubscribe)
     * @return array{ok:bool,status:int,body:array,error:string,message_id:string}
     */
    public function send(array $m): array
    {
        $to      = trim((string)($m['to'] ?? ''));
        $from    = trim((string)($m['from'] ?? ''));
        $subject = (string)($m['subject'] ?? '');
        $html    = (string)($m['html'] ?? '');
        $text    = (string)($m['text'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return self::fail('Absender oder Empfaenger ungueltig.');
        }
        if ($subject === '' || ($html === '' && $text === '')) {
            return self::fail('Betreff oder Inhalt fehlt.');
        }

        $name = trim((string)($m['from_name'] ?? ''));
        $body = [
            'to'      => [$to],
            'from'    => $name !== '' ? self::formatFrom($name, $from) : $from,
            'subject' => $subject,
        ];
        if ($html !== '') $body['html_body']  = $html;
        if ($text !== '') $body['plain_body'] = $text;

        $reply = trim((string)($m['reply_to'] ?? ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) {
            $body['reply_to'] = $reply;
        }

        // List-Unsubscribe (RFC 8058). Gmail und Yahoo erwarten den Kopf bei
        // Werbemails; er senkt Beschwerden, weil Abmelden leichter ist als
        // der Spam-Knopf. Ueber die einfache SES-API ging das nicht.
        $unsub = trim((string)($m['unsub_url'] ?? ''));
        if ($unsub !== '' && filter_var($unsub, FILTER_VALIDATE_URL)) {
            $body['headers'] = [
                'List-Unsubscribe'      => '<' . $unsub . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ];
        }

        $r = $this->request('/api/v1/send/message', $body);
        $r['message_id'] = (string)($r['body']['data']['message_id'] ?? '');
        return $r;
    }

    // ────────────────────────────────────────────── HTTP

    /**
     * Postal antwortet immer mit HTTP 200 und traegt den Erfolg im Rumpf
     * ('status' => success|error). Ein reiner Statuscode-Test wuerde jeden
     * Fehler als Erfolg werten — deshalb wird beides geprueft.
     *
     * @return array{ok:bool,status:int,body:array,error:string}
     */
    private function request(string $path, array $body): array
    {
        if (!$this->configured()) {
            return self::fail('Postal ist nicht konfiguriert (POSTAL_URL/POSTAL_API_KEY fehlt).');
        }

        $payload = (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ch = curl_init($this->base . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'X-Server-API-Key: ' . $this->key,
            ],
        ]);

        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cErr   = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log('[Postal] curl: ' . $cErr);
            return self::fail('Verbindung zum Mailserver fehlgeschlagen.', 0);
        }

        $decoded = json_decode((string)$raw, true);
        $decoded = is_array($decoded) ? $decoded : [];

        $httpOk = $status >= 200 && $status < 300;
        $apiOk  = (string)($decoded['status'] ?? '') === 'success';

        if (!$httpOk || !$apiOk) {
            $msg = (string)($decoded['data']['message'] ?? $decoded['message'] ?? ('HTTP ' . $status));
            error_log('[Postal] ' . $path . ' -> ' . $status . ' ' . $msg);
            return ['ok' => false, 'status' => $status, 'body' => $decoded, 'error' => $msg];
        }

        return ['ok' => true, 'status' => $status, 'body' => $decoded, 'error' => ''];
    }

    // ────────────────────────────────────────────── Hilfen

    private static function formatFrom(string $name, string $email): string
    {
        $name = str_replace(["\r", "\n"], '', $name);
        $safe = addcslashes($name, '"\\');
        return '"' . $safe . '" <' . $email . '>';
    }

    private static function fail(string $msg, int $status = 0): array
    {
        return ['ok' => false, 'status' => $status, 'body' => [], 'error' => $msg, 'message_id' => ''];
    }
}

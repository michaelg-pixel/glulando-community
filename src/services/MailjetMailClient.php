<?php
/**
 * glulando.de — MailjetMailClient v1.0 (22.11.2026)
 *
 * Mailjet als Versandweg des AUTORESPONDERS (Send API v3.1). Gleiche Form wie
 * AwsSesClient und PostalMailClient: configured() und send() mit gleicher
 * Rueckgabe, damit ArTransport sie austauschen kann.
 *
 * WARUM MAILJET: SES hat den Produktionszugriff verweigert, der eigene
 * Hetzner-Mailserver braucht Wochen Aufwaermzeit. Mailjet laeuft schon und
 * ueberbrueckt. Spaeter kommt der Hetzner-Weg dazu — dann ist der Wechsel
 * eine Einstellung (autoresponder_accounts.provider), kein Umbau.
 *
 * ZUGANGSDATEN — BEWUSST NICHT MailjetConfigHelper::resolve():
 * Der faellt ueber webapp_id=1 und .env auf den Haupt-Account zurueck, ueber
 * den Zugangs- und Passwortmails laufen. Am 18.08. hat genau diese Kopplung
 * (ein Kontingent fuer alles) die Anmeldemails blockiert. Hier gilt deshalb:
 *   1. MAILJET_API_KEY_AR / MAILJET_API_SECRET_AR   (eigener Zugang)
 *   2. MAILJET_API_KEY_MARKETING / _SECRET_MARKETING (Werbe-Sub-Account)
 * Fehlt beides, meldet configured() false — es wird NICHT still ueber den
 * transaktionalen Account gesendet.
 *
 * ACHTUNG KONTINGENT: Im Free-Tarif gilt das Tageslimit je Mailjet-Konto,
 * Sub-Accounts eingeschlossen. Der Autoresponder teilt sich das Limit dann
 * mit allem anderen, was ueber dasselbe Konto geht.
 *
 * TRACKING: Klick-Umschreibung ist AUS. Der Autoresponder zaehlt Klicks ueber
 * den eigenen Redirect, und der Abmeldelink darf nie umgeschrieben werden.
 * Oeffnungen folgen der Einstellung des Mailjet-Kontos.
 *
 * FAIL-SILENT wie SES/Postal: keine Ausnahmen nach aussen, jeder Aufruf
 * liefert ['ok'=>bool,'status'=>int,'body'=>array,'error'=>string].
 */

namespace Glulando\Services;

class MailjetMailClient
{
    private const SEND_URL = 'https://api.mailjet.com/v3.1/send';
    private const REST_URL = 'https://api.mailjet.com/v3/REST';

    private string $key;
    private string $secret;

    public function __construct(?string $key = null, ?string $secret = null)
    {
        if ($key === null || $secret === null) {
            $c      = self::credentials();
            $key    = $c['key'];
            $secret = $c['secret'];
        }
        $this->key    = trim($key);
        $this->secret = trim($secret);
    }

    /**
     * Zugangsdaten und ihre Herkunft. Auch fuer die Diagnose (CLI).
     *
     * @return array{key:string,secret:string,source:string}
     */
    public static function credentials(): array
    {
        $k = trim((string)(getenv('MAILJET_API_KEY_AR') ?: ''));
        $s = trim((string)(getenv('MAILJET_API_SECRET_AR') ?: ''));
        if ($k !== '' && $s !== '') return ['key' => $k, 'secret' => $s, 'source' => 'env:ar'];

        $k = trim((string)(getenv('MAILJET_API_KEY_MARKETING') ?: ''));
        $s = trim((string)(getenv('MAILJET_API_SECRET_MARKETING') ?: ''));
        if ($k !== '' && $s !== '') return ['key' => $k, 'secret' => $s, 'source' => 'env:marketing'];

        return ['key' => '', 'secret' => '', 'source' => 'none'];
    }

    public function configured(): bool
    {
        return $this->key !== '' && $this->secret !== '';
    }

    /**
     * Eine Mail senden.
     *
     * @param array $m from, from_name, to, subject, html, text, reply_to,
     *                 unsub_url (optional, erzeugt List-Unsubscribe),
     *                 custom_id (optional, kommt im Webhook zurueck)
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

        $sender = ['Email' => $from];
        $name   = trim(str_replace(["\r", "\n"], '', (string)($m['from_name'] ?? '')));
        if ($name !== '') $sender['Name'] = $name;

        $msg = [
            'From'        => $sender,
            'To'          => [['Email' => $to]],
            'Subject'     => str_replace(["\r", "\n"], ' ', $subject),
            'TrackClicks' => 'disabled',
            'TrackOpens'  => 'account_default',
        ];
        if ($html !== '') $msg['HTMLPart'] = $html;
        if ($text !== '') $msg['TextPart'] = $text;

        $reply = trim((string)($m['reply_to'] ?? ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) {
            $msg['ReplyTo'] = ['Email' => $reply];
        }

        // List-Unsubscribe (RFC 8058): Gmail und Yahoo erwarten ihn bei
        // Werbemails. Abmelden wird so leichter als der Spam-Knopf.
        $unsub = trim((string)($m['unsub_url'] ?? ''));
        if ($unsub !== '' && filter_var($unsub, FILTER_VALIDATE_URL)) {
            $msg['Headers'] = [
                'List-Unsubscribe'      => '<' . $unsub . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ];
        }

        $cid = trim((string)($m['custom_id'] ?? ''));
        if ($cid !== '') $msg['CustomID'] = mb_substr($cid, 0, 120);

        $r = $this->post(['Messages' => [$msg]]);
        return $r;
    }

    /**
     * Lesender Zugriff auf die REST-API v3 (nur fuer Diagnose, z. B. /sender).
     *
     * @return array{ok:bool,status:int,body:array,error:string}
     */
    public function rest(string $path): array
    {
        if (!$this->configured()) {
            return self::fail('Mailjet ist nicht konfiguriert (MAILJET_API_KEY_AR fehlt).');
        }
        return $this->call('GET', self::REST_URL . $path, null);
    }

    // ────────────────────────────────────────────── HTTP

    /**
     * v3.1 antwortet bei gemischtem Ergebnis mit HTTP 200 und traegt den
     * Erfolg je Nachricht im Rumpf (Messages[].Status). Ein reiner
     * Statuscode-Test wuerde abgelehnte Mails als gesendet werten.
     *
     * @return array{ok:bool,status:int,body:array,error:string,message_id:string}
     */
    private function post(array $payload): array
    {
        if (!$this->configured()) {
            return self::fail('Mailjet ist nicht konfiguriert (MAILJET_API_KEY_AR fehlt).');
        }

        $r = $this->call('POST', self::SEND_URL, $payload);
        $r['message_id'] = '';

        $res = $r['body']['Messages'][0] ?? [];
        if (!is_array($res)) $res = [];

        if ($r['status'] >= 200 && $r['status'] < 300 && (string)($res['Status'] ?? '') === 'success') {
            $r['message_id'] = (string)($res['To'][0]['MessageID'] ?? '');
            $r['ok']         = true;
            $r['error']      = '';
            return $r;
        }

        $r['ok'] = false;
        $err = (string)($res['Errors'][0]['ErrorMessage'] ?? $r['body']['ErrorMessage'] ?? '');
        if ($err === '') $err = 'HTTP ' . $r['status'];
        if ($r['status'] === 429) $err = 'Mailjet-Limit erreicht (HTTP 429). ' . $err;
        $r['error'] = $err;
        error_log('[MailjetAR] send -> ' . $r['status'] . ' ' . $err);
        return $r;
    }

    /** @return array{ok:bool,status:int,body:array,error:string} */
    private function call(string $method, string $url, ?array $payload): array
    {
        $ch = curl_init($url);
        $opts = [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERPWD        => $this->key . ':' . $this->secret,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ];
        if ($payload !== null) {
            $opts[CURLOPT_POSTFIELDS] = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $opts);

        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cErr   = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log('[MailjetAR] curl: ' . $cErr);
            return self::fail('Verbindung zu Mailjet fehlgeschlagen.', 0);
        }

        $decoded = json_decode((string)$raw, true);
        $decoded = is_array($decoded) ? $decoded : [];
        $ok      = $status >= 200 && $status < 300;

        return [
            'ok'     => $ok,
            'status' => $status,
            'body'   => $decoded,
            'error'  => $ok ? '' : (string)($decoded['ErrorMessage'] ?? ('HTTP ' . $status)),
        ];
    }

    private static function fail(string $msg, int $status = 0): array
    {
        return ['ok' => false, 'status' => $status, 'body' => [], 'error' => $msg, 'message_id' => ''];
    }
}

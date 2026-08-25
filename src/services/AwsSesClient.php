<?php
/**
 * glulando.de — AwsSesClient v1.1 (25.08.2026)
 * v1.1: Zwei Korrekturen vor dem ersten Einsatz.
 *       1) SES meldet eine bereits vorhandene Identitaet je nach Fall als
 *          400 AlreadyExistsException, nicht nur als 409. Beides gilt jetzt
 *          als "vorhanden" und liest den Bestand, statt einen Fehler zu
 *          zeigen — ein zweiter Klick darf den Ablauf nicht blockieren.
 *       2) X-Amz-Content-Sha256 wurde mitgesendet, aber nicht mitsigniert.
 *          Ein nicht gedeckter Kopf ist eine Signatur-Falle; SES v2 braucht
 *          ihn nicht. Entfernt.
 * v1.0: Erstfassung.
 *
 * Schmaler Zugang zur Amazon-SES-API v2. Bewusst OHNE AWS-SDK:
 * das SDK zieht ueber 100 Pakete nach und wird nur fuer vier Aufrufe
 * gebraucht. Signatur (SigV4) ist hier vollstaendig enthalten.
 *
 * WAS DIESE KLASSE KANN
 *   send()        — eine Mail versenden (Kampagnen; transaktional bleibt Mailjet)
 *   createIdentity()  — Kundendomain bei SES anlegen, liefert die DKIM-Tokens
 *   getIdentity()     — Status + DKIM-Tokens abfragen (fuer den Domain-Cron)
 *   setMailFrom()     — Bounce-Subdomain setzen, damit der Kunde keinen
 *                       SPF-Satz braucht (siehe SendingDomainService::MAIL_FROM)
 *   account()         — Kontingent/Sandbox-Status, fuer Diagnose
 *
 * FAIL-SILENT: keine Ausnahmen nach aussen. Jeder Aufruf liefert
 * ['ok'=>bool,'status'=>int,'body'=>array,'error'=>string]. Der Aufrufer
 * entscheidet, ob er abbricht — ein SES-Ausfall darf nie eine Seite zerlegen.
 *
 * KONFIGURATION (.env):
 *   AWS_SES_KEY / AWS_SES_SECRET / AWS_SES_REGION (Default eu-central-1)
 *   Fallback: AWS_ACCESS_KEY_ID / AWS_SECRET_ACCESS_KEY
 *   AWS_SES_CONFIG_SET (optional, fuer SNS-Ereignisse)
 *
 * Solange die Zugangsdaten fehlen, meldet configured() false — nichts
 * schlaegt fehl, es passiert nur nichts.
 */

namespace Glulando\Services;

class AwsSesClient
{
    private const SERVICE = 'ses';
    private const ALGO    = 'AWS4-HMAC-SHA256';

    private string $key;
    private string $secret;
    private string $region;
    private string $host;

    public function __construct(?string $key = null, ?string $secret = null, ?string $region = null)
    {
        $this->key    = trim((string)($key    ?? (getenv('AWS_SES_KEY')    ?: getenv('AWS_ACCESS_KEY_ID')     ?: '')));
        $this->secret = trim((string)($secret ?? (getenv('AWS_SES_SECRET') ?: getenv('AWS_SECRET_ACCESS_KEY') ?: '')));
        $this->region = trim((string)($region ?? (getenv('AWS_SES_REGION') ?: 'eu-central-1')));
        $this->host   = 'email.' . $this->region . '.amazonaws.com';
    }

    public function configured(): bool
    {
        return $this->key !== '' && $this->secret !== '';
    }

    public function region(): string
    {
        return $this->region;
    }

    // ────────────────────────────────────────────── Versand

    /**
     * Eine Mail senden.
     *
     * @param array $m from, from_name, to, subject, html, text, reply_to,
     *                 config_set, tenant (SES-Tenant-Name, optional)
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
            'FromEmailAddress' => $name !== '' ? self::formatFrom($name, $from) : $from,
            'Destination'      => ['ToAddresses' => [$to]],
            'Content'          => ['Simple' => [
                'Subject' => ['Data' => $subject, 'Charset' => 'UTF-8'],
                'Body'    => [],
            ]],
        ];
        if ($html !== '') $body['Content']['Simple']['Body']['Html'] = ['Data' => $html, 'Charset' => 'UTF-8'];
        if ($text !== '') $body['Content']['Simple']['Body']['Text'] = ['Data' => $text, 'Charset' => 'UTF-8'];

        $reply = trim((string)($m['reply_to'] ?? ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) {
            $body['ReplyToAddresses'] = [$reply];
        }

        $cfg = trim((string)($m['config_set'] ?? (getenv('AWS_SES_CONFIG_SET') ?: '')));
        if ($cfg !== '') $body['ConfigurationSetName'] = $cfg;

        // Reputations-Trennung je Kunde (SES-Tenants). Ohne Wert unveraendert.
        $tenant = trim((string)($m['tenant'] ?? ''));
        if ($tenant !== '') $body['TenantName'] = $tenant;

        $r = $this->request('POST', '/v2/email/outbound-emails', $body);
        $r['message_id'] = (string)($r['body']['MessageId'] ?? '');
        return $r;
    }

    // ────────────────────────────────────────────── Identitaeten

    /**
     * Domain bei SES anlegen. Antwort enthaelt die drei DKIM-Tokens,
     * die der Kunde als CNAME setzen muss.
     *
     * Existiert die Identitaet bereits, wird sie gelesen statt als Fehler
     * gemeldet — sonst blockiert ein zweiter Klick den Ablauf.
     *
     * @return array{ok:bool,status:int,body:array,error:string,tokens:array}
     */
    public function createIdentity(string $domain): array
    {
        $domain = SendingDomainService::normalize($domain);
        if ($domain === '') return self::fail('Domain fehlt.');

        $r = $this->request('POST', '/v2/email/identities', [
            'EmailIdentity' => $domain,
            'DkimSigningAttributes' => ['NextSigningKeyLength' => 'RSA_2048_BIT'],
        ]);

        if (!$r['ok'] && self::isAlreadyExists($r)) {
            return $this->getIdentity($domain);
        }

        $r['tokens'] = self::tokensOf($r['body']);
        return $r;
    }

    /**
     * Status einer Identitaet.
     * verified = SES hat die DKIM-CNAMEs im DNS gefunden.
     *
     * @return array{ok:bool,status:int,body:array,error:string,tokens:array,verified:bool,dkim_status:string}
     */
    public function getIdentity(string $domain): array
    {
        $domain = SendingDomainService::normalize($domain);
        if ($domain === '') return self::fail('Domain fehlt.');

        $r = $this->request('GET', '/v2/email/identities/' . rawurlencode($domain));
        $r['tokens']      = self::tokensOf($r['body']);
        $r['dkim_status'] = (string)($r['body']['DkimAttributes']['Status'] ?? 'UNKNOWN');
        $r['verified']    = !empty($r['body']['VerifiedForSendingStatus']);
        return $r;
    }

    /**
     * Bounce-Subdomain (MAIL FROM) setzen. Zeigt auf UNSERE Domain,
     * deshalb muss der Kunde keinen SPF-Satz pflegen.
     * REJECT_MESSAGE waere haerter, wuerde bei DNS-Problemen aber jeden
     * Versand stoppen — USE_DEFAULT_VALUE faellt still auf amazonses.com zurueck.
     */
    public function setMailFrom(string $domain, ?string $mailFrom = null): array
    {
        $domain = SendingDomainService::normalize($domain);
        if ($domain === '') return self::fail('Domain fehlt.');

        return $this->request('PUT', '/v2/email/identities/' . rawurlencode($domain) . '/mail-from', [
            'MailFromDomain'      => $mailFrom ?: SendingDomainService::MAIL_FROM,
            'BehaviorOnMxFailure' => 'USE_DEFAULT_VALUE',
        ]);
    }

    /** Kontingent und Sandbox-Status — nur fuer Diagnose/Admin. */
    public function account(): array
    {
        return $this->request('GET', '/v2/email/account');
    }

    // ────────────────────────────────────────────── HTTP + SigV4

    /**
     * @param array|null $body null = kein Rumpf (GET)
     * @return array{ok:bool,status:int,body:array,error:string}
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        if (!$this->configured()) {
            return self::fail('SES ist nicht konfiguriert (AWS_SES_KEY fehlt).');
        }

        $payload = $body === null ? '' : (string)json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = $this->sign($method, $path, $payload);

        $ch = curl_init('https://' . $this->host . $path);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        if ($payload !== '') curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);

        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cErr   = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            error_log('[SES] curl: ' . $cErr);
            return self::fail('Verbindung zu SES fehlgeschlagen.', 0);
        }

        $decoded = json_decode((string)$raw, true);
        $decoded = is_array($decoded) ? $decoded : [];
        $ok      = $status >= 200 && $status < 300;

        if (!$ok) {
            $msg = (string)($decoded['message'] ?? $decoded['Message'] ?? ('HTTP ' . $status));
            error_log('[SES] ' . $method . ' ' . $path . ' -> ' . $status . ' ' . $msg);
            return ['ok' => false, 'status' => $status, 'body' => $decoded, 'error' => $msg];
        }

        return ['ok' => true, 'status' => $status, 'body' => $decoded, 'error' => ''];
    }

    /** Vollstaendige SigV4-Signatur. Reihenfolge und Kleinschreibung sind bindend. */
    private function sign(string $method, string $path, string $payload): array
    {
        $now       = gmdate('Ymd\THis\Z');
        $date      = substr($now, 0, 8);
        $hash      = hash('sha256', $payload);
        $signedHdr = 'content-type;host;x-amz-date';

        $canonical = $method . "\n"
            . $path . "\n"
            . "\n"
            . 'content-type:application/json' . "\n"
            . 'host:' . $this->host . "\n"
            . 'x-amz-date:' . $now . "\n"
            . "\n"
            . $signedHdr . "\n"
            . $hash;

        $scope  = $date . '/' . $this->region . '/' . self::SERVICE . '/aws4_request';
        $toSign = self::ALGO . "\n" . $now . "\n" . $scope . "\n" . hash('sha256', $canonical);

        $k = hash_hmac('sha256', $date,          'AWS4' . $this->secret, true);
        $k = hash_hmac('sha256', $this->region,  $k, true);
        $k = hash_hmac('sha256', self::SERVICE,  $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);
        $signature = hash_hmac('sha256', $toSign, $k);

        // Nur signierte Koepfe senden. Ein zusaetzlicher, nicht gedeckter
        // Kopf wuerde die Signatur je nach Dienst ungueltig machen.
        return [
            'Content-Type: application/json',
            'Host: ' . $this->host,
            'X-Amz-Date: ' . $now,
            'Authorization: ' . self::ALGO
                . ' Credential=' . $this->key . '/' . $scope
                . ', SignedHeaders=' . $signedHdr
                . ', Signature=' . $signature,
        ];
    }

    // ────────────────────────────────────────────── Hilfen

    /** SES meldet den Fall mal als 409, mal als 400 mit Typ im Rumpf. */
    private static function isAlreadyExists(array $r): bool
    {
        if ((int)($r['status'] ?? 0) === 409) return true;
        $hay = strtolower(($r['error'] ?? '') . ' ' . json_encode($r['body'] ?? []));
        return str_contains($hay, 'alreadyexists');
    }

    private static function tokensOf(array $body): array
    {
        $t = $body['DkimAttributes']['Tokens'] ?? [];
        return is_array($t) ? array_values(array_filter(array_map('strval', $t))) : [];
    }

    /**
     * Anzeigename nur quoten, wenn noetig; Anfuehrungszeichen und
     * Backslashes maskieren, sonst zerbricht der Kopf.
     */
    private static function formatFrom(string $name, string $email): string
    {
        $name = str_replace(["\r", "\n"], '', $name);
        $safe = addcslashes($name, '"\\');
        return '"' . $safe . '" <' . $email . '>';
    }

    private static function fail(string $msg, int $status = 0): array
    {
        return ['ok' => false, 'status' => $status, 'body' => [], 'error' => $msg, 'tokens' => []];
    }
}

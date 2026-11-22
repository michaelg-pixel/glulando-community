<?php
/**
 * glulando.de — MailjetSmtpClient v1.0 (22.11.2026)
 *
 * Mailjet als Versandweg des AUTORESPONDERS ueber SMTP (in-v3.mailjet.com:587,
 * STARTTLS). Gleiche Form wie MailjetMailClient: configured() und send() mit
 * gleicher Rueckgabe, damit ArTransport sie austauschen kann.
 *
 * WARUM SMTP STATT API: Mailjets API-Server (api.mailjet.com) bricht vom
 * Hetzner/Hostinger-Server aus den TLS-Aufbau ab ("Connection reset"), der
 * SMTP-Port 587 ist erreichbar. Support war nicht zu erreichen -> SMTP.
 *
 * ZUGANGSDATEN: dieselben wie bei der API (API-Key = Benutzername, Secret-Key =
 * Passwort), Reihenfolge wie MailjetMailClient::credentials(): erst *_AR, dann
 * *_MARKETING. Es wird NICHT auf den Haupt-Account der Zugangsmails
 * ausgewichen.
 *
 * ABSENDER: Mailjet nimmt per SMTP nur Mails von bestaetigten Absendern an.
 * Eine nicht bestaetigte Adresse wird mit einem 5xx abgelehnt. Der Fehlertext
 * kommt in `error` zurueck.
 *
 * TRACKING: Klick-Umschreibung AUS (X-Mailjet-TrackClick: 1), damit der
 * Abmeldelink nie umgeschrieben wird. Oeffnungen folgen dem Konto (Wert 0).
 * Mailjet-SMTP-Werte: 0 = Kontoeinstellung, 1 = aus, 2 = an.
 *
 * FAIL-SILENT: keine Ausnahmen nach aussen. Rueckgabe wie MailjetMailClient:
 * ['ok'=>bool,'status'=>int,'body'=>array,'error'=>string,'message_id'=>string].
 *
 * Eigener, kleiner SMTP-Dialog statt einer Bibliothek: der Deploy fuehrt kein
 * `composer install` aus, neue Abhaengigkeiten kaemen nicht auf den Server.
 */

namespace Glulando\Services;

class MailjetSmtpClient
{
    private const HOST = 'in-v3.mailjet.com';
    private const PORT = 587;

    private string $key;
    private string $secret;
    private string $host;
    private int $port;
    /** 'starttls' (Standard). 'none' nur fuer Tests gegen einen lokalen Fake-Server. */
    private string $security;

    /** @var resource|null */
    private $fp = null;
    private string $lastReply = '';

    public function __construct(?string $key = null, ?string $secret = null, ?string $host = null, ?int $port = null, string $security = 'starttls')
    {
        if ($key === null || $secret === null) {
            $c      = MailjetMailClient::credentials();
            $key    = $c['key'];
            $secret = $c['secret'];
        }
        $this->key      = trim($key);
        $this->secret   = trim($secret);
        $this->host     = $host ?? self::HOST;
        $this->port     = $port ?? self::PORT;
        $this->security = $security;
    }

    public function configured(): bool
    {
        return $this->key !== '' && $this->secret !== '';
    }

    /**
     * Nur anmelden, nichts senden. Fuer die Diagnose.
     *
     * @return array{ok:bool,error:string}
     */
    public function login(): array
    {
        if (!$this->configured()) return ['ok' => false, 'error' => 'Mailjet ist nicht konfiguriert.'];
        $r = $this->open();
        $this->close();
        return $r;
    }

    /**
     * Eine Mail senden.
     *
     * @param array $m from, from_name, to, subject, html, text, reply_to,
     *                 unsub_url (optional, erzeugt List-Unsubscribe),
     *                 custom_id (optional)
     */
    public function send(array $m): array
    {
        $to      = trim((string)($m['to'] ?? ''));
        $from    = trim((string)($m['from'] ?? ''));
        $subject = (string)($m['subject'] ?? '');
        $html    = (string)($m['html'] ?? '');
        $text    = (string)($m['text'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return self::fail('Absender oder Empfaenger ungueltig.', 0);
        }
        if ($subject === '' || ($html === '' && $text === '')) return self::fail('Betreff oder Inhalt fehlt.', 0);
        if (!$this->configured()) return self::fail('Mailjet ist nicht konfiguriert (MAILJET_API_KEY_AR fehlt).', 0);

        $o = $this->open();
        if (!$o['ok']) { $this->close(); return self::fail($o['error'], 0); }

        try {
            $r = $this->cmd('MAIL FROM:<' . $from . '>', [250]);
            if (!$r['ok']) return $this->abort($r);
            $r = $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            if (!$r['ok']) return $this->abort($r);
            $r = $this->cmd('DATA', [354]);
            if (!$r['ok']) return $this->abort($r);

            $data = $this->message($m);
            // Punkt am Zeilenanfang verdoppeln, mit CRLF.CRLF abschliessen.
            $data = preg_replace('/^\./m', '..', $data);
            $r = $this->cmd($data . "\r\n.", [250]);
            if (!$r['ok']) return $this->abort($r);

            $id = trim(preg_replace('/^\d{3}[ -]/', '', $this->lastReply));
            $this->cmd('QUIT', [221]);
            $this->close();
            return ['ok' => true, 'status' => 250, 'body' => [], 'error' => '', 'message_id' => mb_substr($id, 0, 120)];
        } catch (\Throwable $e) {
            $this->close();
            error_log('[MailjetSMTP] ' . $e->getMessage());
            return self::fail('SMTP-Fehler: ' . mb_substr($e->getMessage(), 0, 150), 0);
        }
    }

    // ────────────────────────────────────────────── SMTP

    /** Verbinden, STARTTLS, anmelden. @return array{ok:bool,error:string} */
    private function open(): array
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $fp = @stream_socket_client("tcp://{$this->host}:{$this->port}", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) return ['ok' => false, 'error' => "Verbindung zu {$this->host}:{$this->port} fehlgeschlagen ({$errstr})."];
        stream_set_timeout($fp, 20);
        $this->fp = $fp;

        $r = $this->read();
        if ($r['code'] !== 220) return ['ok' => false, 'error' => 'Unerwartete Begruessung: ' . $r['text']];

        $r = $this->cmd('EHLO glulando.de', [250]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'EHLO abgelehnt: ' . $r['text']];

        if ($this->security === 'starttls') {
            $r = $this->cmd('STARTTLS', [220]);
            if (!$r['ok']) return ['ok' => false, 'error' => 'STARTTLS abgelehnt: ' . $r['text']];
            if (!@stream_socket_enable_crypto($this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return ['ok' => false, 'error' => 'TLS-Aufbau fehlgeschlagen.'];
            }
            $r = $this->cmd('EHLO glulando.de', [250]);
            if (!$r['ok']) return ['ok' => false, 'error' => 'EHLO nach TLS abgelehnt: ' . $r['text']];
        }

        $r = $this->cmd('AUTH LOGIN', [334]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'AUTH LOGIN nicht angeboten: ' . $r['text']];
        $r = $this->cmd(base64_encode($this->key), [334]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'Anmeldung abgelehnt: ' . $r['text']];
        $r = $this->cmd(base64_encode($this->secret), [235]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'Anmeldung abgelehnt (Key/Secret falsch?): ' . $r['text']];

        return ['ok' => true, 'error' => ''];
    }

    private function close(): void
    {
        if ($this->fp) { @fclose($this->fp); $this->fp = null; }
    }

    /** @return array{ok:bool,code:int,text:string} */
    private function cmd(string $line, array $expect): array
    {
        fwrite($this->fp, $line . "\r\n");
        $r = $this->read();
        $r['ok'] = in_array($r['code'], $expect, true);
        return $r;
    }

    /** Liest eine (ggf. mehrzeilige) Antwort. @return array{code:int,text:string} */
    private function read(): array
    {
        $text = '';
        $code = 0;
        while (($line = fgets($this->fp, 1024)) !== false) {
            $text = rtrim($line);
            $code = (int)substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] === ' ') break; // letzte Zeile der Antwort
        }
        $this->lastReply = $text;
        return ['code' => $code, 'text' => $text];
    }

    private function abort(array $r): array
    {
        $this->close();
        return self::fail(mb_substr($r['text'], 0, 200), (int)$r['code']);
    }

    // ────────────────────────────────────────────── Nachricht

    private function message(array $m): string
    {
        $clean = fn(string $s) => trim(str_replace(["\r", "\n"], ' ', $s));
        $enc   = fn(string $s) => preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;

        $from = trim((string)$m['from']);
        $name = $clean((string)($m['from_name'] ?? ''));
        $fromHdr = $name !== '' ? $enc($name) . ' <' . $from . '>' : $from;
        if ($name !== '' && !preg_match('/[^\x20-\x7e]/', $name)) $fromHdr = '"' . addcslashes($name, '"\\') . '" <' . $from . '>';

        $domain = substr(strrchr($from, '@') ?: '@glulando.de', 1);
        $b = 'glu_' . bin2hex(random_bytes(12));

        $h = [
            'Date: ' . date('r'),
            'From: ' . $fromHdr,
            'To: ' . trim((string)$m['to']),
            'Subject: ' . $enc($clean((string)$m['subject'])),
            'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'X-Mailjet-TrackClick: 1',
            'X-Mailjet-TrackOpen: 0',
        ];
        $reply = $clean((string)($m['reply_to'] ?? ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: ' . $reply;
        $unsub = $clean((string)($m['unsub_url'] ?? ''));
        if ($unsub !== '' && filter_var($unsub, FILTER_VALIDATE_URL)) {
            $h[] = 'List-Unsubscribe: <' . $unsub . '>';
            $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }
        $cid = $clean((string)($m['custom_id'] ?? ''));
        if ($cid !== '') $h[] = 'X-MJ-CustomID: ' . mb_substr($cid, 0, 120);

        $text = (string)($m['text'] ?? '');
        $html = (string)($m['html'] ?? '');
        $part = fn(string $type, string $body) =>
            "Content-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($body), 76, "\r\n");

        if ($text !== '' && $html !== '') {
            $h[] = 'Content-Type: multipart/alternative; boundary="' . $b . '"';
            $body = "--{$b}\r\n" . $part('text/plain', $text) . "--{$b}\r\n" . $part('text/html', $html) . "--{$b}--\r\n";
        } else {
            $one = $html !== '' ? ['text/html', $html] : ['text/plain', $text];
            $h[] = "Content-Type: {$one[0]}; charset=UTF-8";
            $h[] = 'Content-Transfer-Encoding: base64';
            $body = chunk_split(base64_encode($one[1]), 76, "\r\n");
        }
        return implode("\r\n", $h) . "\r\n\r\n" . rtrim($body, "\r\n");
    }

    private static function fail(string $err, int $status): array
    {
        error_log('[MailjetSMTP] ' . $err);
        return ['ok' => false, 'status' => $status, 'body' => [], 'error' => $err, 'message_id' => ''];
    }
}

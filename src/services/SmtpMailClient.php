<?php
/**
 * glulando.de — SmtpMailClient v1.1 (22.11.2026)
 *
 * Allgemeiner SMTP-Versandweg des AUTORESPONDERS (Mailgun, Brevo, Postmark,
 * eigener Mailserver ...). Gleiche Form wie MailjetMailClient/PostalMailClient:
 * configured() und send() mit gleicher Rueckgabe, damit ArTransport sie
 * austauschen kann. Umschalten je Konto: autoresponder_accounts.provider = 'smtp'.
 *
 * WARUM SMTP: Mailjet sperrt die Server-IP (API und SMTP). SMTP funktioniert bei
 * jedem Anbieter gleich; ein Wechsel ist eine Einstellung in der .env.
 *
 * .env (Pflicht: HOST, USER, PASS):
 *   AR_SMTP_HOST=smtp.eu.mailgun.org
 *   AR_SMTP_PORT=587            (587 = STARTTLS, 465 = TLS von Anfang an)
 *   AR_SMTP_USER=postmaster@mg.deine-domain.de
 *   AR_SMTP_PASS=...
 *   AR_SMTP_SECURITY=starttls   (optional: 'starttls' oder 'ssl'; Standard folgt dem Port)
 *
 * ABSENDER: Anbieter nehmen nur Mails von bestaetigten Domains/Absendern an. Eine
 * Ablehnung (5xx) kommt im Feld `error` zurueck.
 *
 * TRACKING: Klick-Umschreibung AUS, damit der Abmeldelink nie umgeschrieben wird.
 * Bei Mailgun per Kopfzeile (X-Mailgun-Track-*), bei anderen Anbietern gilt deren
 * Kontoeinstellung.
 *
 * FAIL-SILENT: keine Ausnahmen nach aussen. Rueckgabe wie MailjetMailClient:
 * ['ok'=>bool,'status'=>int,'body'=>array,'error'=>string,'message_id'=>string].
 *
 * Eigener, kleiner SMTP-Dialog statt einer Bibliothek: der Deploy fuehrt kein
 * `composer install` aus, neue Abhaengigkeiten kaemen nicht auf den Server.
 */

namespace Glulando\Services;

class SmtpMailClient
{
    private string $user;
    private string $pass;
    private string $host;
    private int $port;
    /** 'starttls', 'ssl' (TLS von Anfang an) oder 'none' (nur fuer Tests gegen einen lokalen Fake-Server). */
    private string $security;

    /** @var resource|null */
    private $fp = null;
    private string $lastReply = '';

    /** Ohne Argumente kommen alle Werte aus der .env (AR_SMTP_*). */
    public function __construct(?string $user = null, ?string $pass = null, ?string $host = null, ?int $port = null, ?string $security = null)
    {
        $this->user = trim($user ?? (string)(getenv('AR_SMTP_USER') ?: ''));
        $this->pass = trim($pass ?? (string)(getenv('AR_SMTP_PASS') ?: ''));
        $this->host = trim($host ?? (string)(getenv('AR_SMTP_HOST') ?: ''));
        $this->port = $port ?? (int)(getenv('AR_SMTP_PORT') ?: 587);
        $sec = $security ?? strtolower(trim((string)(getenv('AR_SMTP_SECURITY') ?: '')));
        $this->security = in_array($sec, ['starttls', 'ssl', 'none'], true) ? $sec : ($this->port === 465 ? 'ssl' : 'starttls');
    }

    public function host(): string { return $this->host; }
    public function port(): int { return $this->port; }
    public function user(): string { return $this->user; }

    public function configured(): bool
    {
        return $this->user !== '' && $this->pass !== '' && $this->host !== '';
    }

    /**
     * Nur anmelden, nichts senden. Fuer die Diagnose.
     *
     * @return array{ok:bool,error:string}
     */
    public function login(): array
    {
        if (!$this->configured()) return ['ok' => false, 'error' => 'SMTP ist nicht konfiguriert (AR_SMTP_HOST/USER/PASS fehlen).'];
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
        if (!$this->configured()) return self::fail('SMTP ist nicht konfiguriert (AR_SMTP_HOST/USER/PASS fehlen).', 0);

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
            error_log('[SMTP] ' . $e->getMessage());
            return self::fail('SMTP-Fehler: ' . mb_substr($e->getMessage(), 0, 150), 0);
        }
    }

    // ────────────────────────────────────────────── SMTP

    /** Verbinden, STARTTLS, anmelden. @return array{ok:bool,error:string} */
    private function open(): array
    {
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $scheme = $this->security === 'ssl' ? 'ssl' : 'tcp';
        $fp = @stream_socket_client("{$scheme}://{$this->host}:{$this->port}", $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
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
        $r = $this->cmd(base64_encode($this->user), [334]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'Anmeldung abgelehnt: ' . $r['text']];
        $r = $this->cmd(base64_encode($this->pass), [235]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'Anmeldung abgelehnt (Benutzer/Passwort falsch?): ' . $r['text']];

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
        ];
        if (stripos($this->host, 'mailgun') !== false) {
            $h[] = 'X-Mailgun-Track-Clicks: no';
            $h[] = 'X-Mailgun-Track-Opens: no';
        }
        $reply = $clean((string)($m['reply_to'] ?? ''));
        if ($reply !== '' && filter_var($reply, FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: ' . $reply;
        $unsub = $clean((string)($m['unsub_url'] ?? ''));
        if ($unsub !== '' && filter_var($unsub, FILTER_VALIDATE_URL)) {
            $h[] = 'List-Unsubscribe: <' . $unsub . '>';
            $h[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
        }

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
        error_log('[SMTP] ' . $err);
        return ['ok' => false, 'status' => $status, 'body' => [], 'error' => $err, 'message_id' => ''];
    }
}

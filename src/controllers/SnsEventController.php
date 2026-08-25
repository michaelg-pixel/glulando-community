<?php
/**
 * SnsEventController v1.0 (25.08.2026)
 *
 * Empfaengt Amazon-SNS-Meldungen zu SES-Versandereignissen und fuellt
 * daraus die Sperrliste (mail_suppression).
 *
 * WARUM DAS VOR DEM ERSTEN KAMPAGNENVERSAND STEHEN MUSS: AWS setzt den
 * Versand aus, wenn die Bounce-Quote 5 % oder die Beschwerde-Quote 0,1 %
 * ueberschreitet. Ohne diese Rueckmeldung merkt man das erst, wenn nichts
 * mehr geht — und sendet bis dahin munter an tote Adressen weiter.
 *
 * ABLAUF
 *   1. SNS schickt beim Einrichten eine SubscriptionConfirmation.
 *      Die wird geprueft und die SubscribeURL EINMAL abgerufen — erst
 *      danach liefert SNS Ereignisse.
 *   2. Danach kommen Notification-Meldungen mit dem SES-Ereignis im Feld
 *      Message (selbst wieder JSON).
 *
 * SICHERHEIT: Der Endpunkt ist oeffentlich, jeder koennte ihn aufrufen.
 * Deshalb wird JEDE Meldung kryptografisch geprueft (SigningCertURL muss
 * eine amazonaws.com-Adresse sein, Signatur muss zum Inhalt passen).
 * Ohne gueltige Signatur: 403, nichts wird geschrieben.
 *
 * ANTWORTVERHALTEN: geprueft-und-verarbeitet ergibt 200. Bei einem Fehler
 * IN der Verarbeitung ebenfalls 200 — sonst wiederholt SNS stundenlang.
 * Nur eine ungueltige Signatur wird mit 403 quittiert.
 */
namespace Glulando\Controllers;

use Glulando\Services\MailSuppressionService;

class SnsEventController
{
    /** Nur diese Hosts duerfen ein Zertifikat oder eine SubscribeURL liefern. */
    private const HOST_PATTERN = '/^sns\.[a-z0-9\-]+\.amazonaws\.com$/i';

    public function webhook(array $params = []): void
    {
        $raw = file_get_contents('php://input') ?: '';
        $msg = json_decode($raw, true);

        if (!is_array($msg) || empty($msg['Type'])) {
            $this->reply(200, 'ignored');
            return;
        }

        if (!$this->verify($msg)) {
            error_log('[SNS] Signatur ungueltig — verworfen.');
            $this->reply(403, 'invalid signature');
            return;
        }

        $type = (string)$msg['Type'];

        if ($type === 'SubscriptionConfirmation') {
            $this->confirm((string)($msg['SubscribeURL'] ?? ''));
            $this->reply(200, 'subscribed');
            return;
        }

        if ($type === 'Notification') {
            try {
                $this->handleEvent(json_decode((string)($msg['Message'] ?? ''), true));
            } catch (\Throwable $e) {
                // Bewusst 200: eine Wiederholung wuerde denselben Fehler
                // erzeugen und nur die Warteschlange bei AWS fuellen.
                error_log('[SNS] Verarbeitung: ' . $e->getMessage());
            }
        }

        $this->reply(200, 'ok');
    }

    // ────────────────────────────────────────────── Ereignisse

    /**
     * SES liefert je nach Einrichtung `eventType` (Configuration Set) oder
     * `notificationType` (direkte Identitaets-Benachrichtigung). Beides wird
     * unterstuetzt, damit die Einrichtung nicht an einer Formfrage haengt.
     */
    private function handleEvent(mixed $e): void
    {
        if (!is_array($e)) return;

        $type = strtolower((string)($e['eventType'] ?? $e['notificationType'] ?? ''));

        if ($type === 'bounce')    { $this->onBounce($e['bounce'] ?? []); return; }
        if ($type === 'complaint') { $this->onComplaint($e['complaint'] ?? []); return; }
        // delivery, send, open, click: keine Sperrwirkung — nicht protokolliert,
        // um das Log nicht mit Normalbetrieb zu fluten.
    }

    /**
     * Nur dauerhafte Bounces sperren. Ein Transient-Bounce ist ein volles
     * Postfach oder eine Graylist — die Adresse lebt, ein spaeterer Versuch
     * kommt an. Wer die sperrt, verliert echte Empfaenger.
     */
    private function onBounce(mixed $b): void
    {
        if (!is_array($b)) return;

        $kind = strtolower((string)($b['bounceType'] ?? ''));
        $sub  = strtolower((string)($b['bounceSubType'] ?? ''));

        if ($kind !== 'permanent') {
            // Ausnahme: eine ausdrueckliche Sperre des Anbieters ist dauerhaft,
            // auch wenn SES sie als "Undetermined" meldet.
            if ($sub !== 'suppressed') return;
        }

        $reason = $sub === 'suppressed' ? 'blocked' : 'hard_bounce';
        $detail = trim($kind . '/' . $sub, '/');

        foreach ($this->recipients($b['bouncedRecipients'] ?? []) as $mail) {
            MailSuppressionService::suppress($mail, $reason, $detail, null, 'ses');
        }
    }

    /** Jede Beschwerde sperrt Werbung — transaktionale Mails bleiben moeglich. */
    private function onComplaint(mixed $c): void
    {
        if (!is_array($c)) return;

        $detail = (string)($c['complaintFeedbackType'] ?? 'complaint');

        foreach ($this->recipients($c['complainedRecipients'] ?? []) as $mail) {
            MailSuppressionService::suppress($mail, 'spam', $detail, null, 'ses');
        }
    }

    /** @return string[] gueltige Adressen aus einer SES-Empfaengerliste */
    private function recipients(mixed $list): array
    {
        if (!is_array($list)) return [];
        $out = [];
        foreach ($list as $r) {
            $mail = is_array($r) ? (string)($r['emailAddress'] ?? '') : (string)$r;
            $mail = strtolower(trim($mail));
            // SES liefert gelegentlich "Name <adresse>" — Klammerinhalt gewinnt.
            if (preg_match('/<([^>]+)>/', $mail, $m)) $mail = trim($m[1]);
            if ($mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL)) $out[] = $mail;
        }
        return array_values(array_unique($out));
    }

    // ────────────────────────────────────────────── Signatur

    /**
     * Signaturpruefung nach AWS-Vorgabe: aus festgelegten Feldern in
     * FESTER Reihenfolge wird ein Text gebaut und gegen das Zertifikat
     * geprueft. Reihenfolge und Feldauswahl sind bindend — ein zusaetzliches
     * oder fehlendes Feld macht die Pruefung ungueltig.
     */
    private function verify(array $m): bool
    {
        $sig = (string)($m['Signature'] ?? '');
        $url = (string)($m['SigningCertURL'] ?? $m['SigningCertUrl'] ?? '');
        if ($sig === '' || $url === '') return false;

        $host = (string)(parse_url($url, PHP_URL_HOST) ?: '');
        $sch  = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?: ''));
        if ($sch !== 'https' || !preg_match(self::HOST_PATTERN, $host)) {
            error_log('[SNS] Zertifikat-Adresse abgelehnt: ' . $url);
            return false;
        }

        $type   = (string)($m['Type'] ?? '');
        $fields = ($type === 'Notification')
            ? ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type']
            : ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

        $text = '';
        foreach ($fields as $f) {
            // Subject ist optional: fehlt es, bleibt es AUSSEN VOR — nicht als
            // Leerzeile. Genau hier scheitern die meisten Eigenbauten.
            if (!isset($m[$f])) continue;
            $text .= $f . "\n" . (string)$m[$f] . "\n";
        }

        $cert = $this->cert($url);
        if ($cert === '') return false;

        $key = @openssl_pkey_get_public($cert);
        if ($key === false) return false;

        $algo = ((string)($m['SignatureVersion'] ?? '1') === '2')
            ? OPENSSL_ALGO_SHA256
            : OPENSSL_ALGO_SHA1;

        return openssl_verify($text, base64_decode($sig), $key, $algo) === 1;
    }

    /**
     * Zertifikat holen und lokal zwischenspeichern. Ohne Cache waere bei
     * jedem Ereignis ein zusaetzlicher HTTPS-Abruf faellig — bei einer
     * Kampagne mit Tausenden Empfaengern ist das spuerbar.
     */
    private function cert(string $url): string
    {
        $file = sys_get_temp_dir() . '/sns-' . sha1($url) . '.pem';

        if (is_readable($file) && (time() - (int)filemtime($file)) < 86400) {
            return (string)file_get_contents($file);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $pem = curl_exec($ch);
        $ok  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200;
        curl_close($ch);

        if (!$ok || !is_string($pem) || !str_contains($pem, 'BEGIN CERTIFICATE')) {
            error_log('[SNS] Zertifikat nicht ladbar: ' . $url);
            return '';
        }

        @file_put_contents($file, $pem);
        return $pem;
    }

    /**
     * Anmeldung bestaetigen. Die Adresse wurde bereits durch verify()
     * signaturgeprueft; zusaetzlich wird der Host erneut geprueft, damit
     * eine manipulierte URL im Rumpf nicht irgendwohin fuehrt.
     */
    private function confirm(string $url): void
    {
        $host = (string)(parse_url($url, PHP_URL_HOST) ?: '');
        if (!preg_match(self::HOST_PATTERN, $host)) {
            error_log('[SNS] SubscribeURL abgelehnt: ' . $url);
            return;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        error_log('[SNS] Anmeldung bestaetigt (HTTP ' . $code . ')');
    }

    private function reply(int $code, string $text): void
    {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
        echo $text;
    }
}

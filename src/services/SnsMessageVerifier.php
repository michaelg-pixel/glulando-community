<?php
/**
 * glulando.de — Amazon SNS Message Verifier v1.0
 *
 * Prueft die Signatur eingehender SNS-Nachrichten (SignatureVersion 1 = SHA1,
 * 2 = SHA256). Ohne diese Pruefung koennte jeder per POST beliebige Adressen
 * als "bounced" markieren oder Fake-Events einschleusen.
 */

namespace Glulando\Services;

class SnsMessageVerifier
{
    /** Reihenfolge der Felder im String-to-Sign ist bindend. */
    private const FIELDS_NOTIFICATION = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];
    private const FIELDS_SUBSCRIPTION = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

    private const CERT_TTL = 86400;  // Zertifikat 24 h cachen
    private const MAX_AGE  = 3600;   // Replay-Schutz: 1 h

    private string $cacheDir;

    public function __construct(?string $cacheDir = null)
    {
        $this->cacheDir = $cacheDir ?? (__DIR__ . '/../../storage/cache');
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
    }

    /**
     * @throws \RuntimeException wenn die Nachricht nicht vertrauenswuerdig ist
     */
    public function verify(array $msg): void
    {
        $type = $msg['Type'] ?? '';
        if (!in_array($type, ['Notification', 'SubscriptionConfirmation', 'UnsubscribeConfirmation'], true)) {
            throw new \RuntimeException('Unbekannter SNS-Typ: ' . $type);
        }

        $ts = strtotime((string)($msg['Timestamp'] ?? ''));
        if ($ts === false || abs(time() - $ts) > self::MAX_AGE) {
            throw new \RuntimeException('Timestamp fehlt oder ist zu alt');
        }

        $certUrl = (string)($msg['SigningCertURL'] ?? $msg['SigningCertUrl'] ?? '');
        $this->assertValidAwsUrl($certUrl, true);

        $fields = $type === 'Notification' ? self::FIELDS_NOTIFICATION : self::FIELDS_SUBSCRIPTION;
        $stringToSign = '';
        foreach ($fields as $f) {
            if ($f === 'Subject' && !isset($msg['Subject'])) {
                continue; // Subject ist optional und wird nur bei Vorhandensein signiert
            }
            if (!isset($msg[$f])) {
                throw new \RuntimeException('Pflichtfeld fehlt: ' . $f);
            }
            $stringToSign .= $f . "\n" . $msg[$f] . "\n";
        }

        $sig = base64_decode((string)($msg['Signature'] ?? ''), true);
        if ($sig === false || $sig === '') {
            throw new \RuntimeException('Signatur fehlt oder ist kein gueltiges Base64');
        }

        $version = (string)($msg['SignatureVersion'] ?? '1');
        if ($version === '2') {
            $algo = OPENSSL_ALGO_SHA256;
        } elseif ($version === '1') {
            $algo = OPENSSL_ALGO_SHA1;
        } else {
            throw new \RuntimeException('Unbekannte SignatureVersion: ' . $version);
        }

        $pubKey = openssl_pkey_get_public($this->fetchCertificate($certUrl));
        if ($pubKey === false) {
            throw new \RuntimeException('Zertifikat nicht lesbar');
        }

        if (openssl_verify($stringToSign, $sig, $pubKey, $algo) !== 1) {
            throw new \RuntimeException('Signatur ungueltig');
        }
    }

    /**
     * Bestaetigt ein Topic-Abo. Nur aufrufen, wenn der TopicArn bereits
     * gegen die Whitelist geprueft wurde.
     */
    public function confirmSubscription(string $subscribeUrl): bool
    {
        $this->assertValidAwsUrl($subscribeUrl, false);

        $ch = curl_init($subscribeUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $code === 200 && is_string($body) && stripos($body, 'ConfirmSubscriptionResponse') !== false;
    }

    /** Host muss ein echter SNS-Endpunkt von AWS sein. */
    private function assertValidAwsUrl(string $url, bool $requirePem): void
    {
        $p = parse_url($url);
        if ($p === false || ($p['scheme'] ?? '') !== 'https' || empty($p['host'])) {
            throw new \RuntimeException('URL ist kein HTTPS');
        }
        if (!preg_match('/^sns\.[a-z0-9\-]+\.amazonaws\.com(\.cn)?$/i', $p['host'])) {
            throw new \RuntimeException('Fremder Host in AWS-URL: ' . $p['host']);
        }
        if ($requirePem && !str_ends_with(strtolower($p['path'] ?? ''), '.pem')) {
            throw new \RuntimeException('Zertifikats-URL endet nicht auf .pem');
        }
    }

    private function fetchCertificate(string $url): string
    {
        $file = rtrim($this->cacheDir, '/') . '/sns_cert_' . sha1($url) . '.pem';

        if (is_readable($file) && (time() - (int)filemtime($file)) < self::CERT_TTL) {
            $cached = file_get_contents($file);
            if ($cached !== false && $cached !== '') {
                return $cached;
            }
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        $pem = curl_exec($ch);
        curl_close($ch);

        if (!is_string($pem) || !str_contains($pem, 'BEGIN CERTIFICATE')) {
            throw new \RuntimeException('Zertifikat konnte nicht geladen werden');
        }

        // atomar schreiben, damit parallele Requests keine Teildatei lesen
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $pem, LOCK_EX) !== false) {
            @rename($tmp, $file);
        }

        return $pem;
    }
}

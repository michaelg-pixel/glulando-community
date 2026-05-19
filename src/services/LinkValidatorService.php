<?php
/**
 * glulando.de - LinkValidatorService v1.0
 * Prueft URLs per cURL-HEAD-Request auf Erreichbarkeit.
 * Verwendet von:
 *   - KiExpertSeedingService (filtert halluzinierte URLs beim Seeding)
 *   - AdminLinkController (Live-Check im Admin-Modal)
 *
 * Designprinzipien:
 * - Kurzer Timeout (Default 3s) damit Seeding nicht blockiert
 * - Bei Connection-Error / Timeout: 'unknown' (nicht 'broken'!) -> im Zweifel
 *   den User selbst entscheiden lassen. Wir entfernen NUR sicher kaputte Links.
 * - Robust gegen jede Art von Fehler (try/catch around everything),
 *   damit ein cURL-Crash nie das Seeding zum Absturz bringt.
 */

namespace Glulando\Services;

class LinkValidatorService
{
    private const TIMEOUT_DEFAULT = 3;
    private const TIMEOUT_MAX = 8;
    private const USER_AGENT = 'GlulandoLinkChecker/1.0 (+https://glulando.de)';

    public const STATUS_OK = 'ok';            // 2xx/3xx erhalten
    public const STATUS_BROKEN = 'broken';    // 4xx/5xx oder DNS-Fail
    public const STATUS_UNKNOWN = 'unknown';  // Timeout / Connection-Error -> nicht entfernen

    /**
     * Prueft eine einzelne URL.
     *
     * @return array{status:string, http_code:int, error:?string}
     */
    public static function check(string $url, int $timeout = self::TIMEOUT_DEFAULT): array
    {
        $url = trim($url);
        $timeout = max(1, min(self::TIMEOUT_MAX, $timeout));

        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return ['status' => self::STATUS_BROKEN, 'http_code' => 0, 'error' => 'invalid_format'];
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['status' => self::STATUS_BROKEN, 'http_code' => 0, 'error' => 'invalid_scheme'];
        }

        // SSRF-Basisschutz: keine internen IPs zulassen
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host || self::isPrivateHost($host)) {
            return ['status' => self::STATUS_BROKEN, 'http_code' => 0, 'error' => 'private_host'];
        }

        try {
            $ch = curl_init($url);
            if (!$ch) {
                return ['status' => self::STATUS_UNKNOWN, 'http_code' => 0, 'error' => 'curl_init_failed'];
            }
            curl_setopt_array($ch, [
                CURLOPT_NOBODY => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => ['Accept: */*'],
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = curl_errno($ch);
            $errstr = $errno ? curl_error($ch) : null;
            curl_close($ch);

            // Fallback: manche Server blocken HEAD -> einmal mit GET retryen
            if ($code === 405 || $code === 403) {
                $code = self::checkWithGet($url, $timeout);
            }

            if ($code >= 200 && $code < 400) {
                return ['status' => self::STATUS_OK, 'http_code' => $code, 'error' => null];
            }
            if ($code >= 400) {
                return ['status' => self::STATUS_BROKEN, 'http_code' => $code, 'error' => 'http_' . $code];
            }
            // code=0 -> timeout / connection refused / DNS-Fail
            // CURLE_COULDNT_RESOLVE_HOST=6, CURLE_COULDNT_CONNECT=7 -> sicher broken
            if (in_array($errno, [6, 7], true)) {
                return ['status' => self::STATUS_BROKEN, 'http_code' => 0, 'error' => $errstr];
            }
            return ['status' => self::STATUS_UNKNOWN, 'http_code' => 0, 'error' => $errstr];
        } catch (\Throwable $e) {
            return ['status' => self::STATUS_UNKNOWN, 'http_code' => 0, 'error' => $e->getMessage()];
        }
    }

    /**
     * Prueft mehrere URLs und gibt nur die OK/UNKNOWN-Links zurueck.
     * UNKNOWN bleibt drin (Server nicht prüfbar, im Zweifel behalten).
     * Nur sicher BROKEN wird entfernt.
     *
     * @param  array<int,array{title:string,url:string,description:string}> $links
     * @return array<int,array{title:string,url:string,description:string}>
     */
    public static function filterReachable(array $links, int $timeout = 2): array
    {
        $out = [];
        foreach ($links as $l) {
            if (!is_array($l) || empty($l['url'])) continue;
            $r = self::check((string)$l['url'], $timeout);
            if ($r['status'] === self::STATUS_BROKEN) {
                error_log("[LinkValidator] removed broken url=" . $l['url'] . " reason=" . ($r['error'] ?? '?'));
                continue;
            }
            $out[] = $l;
        }
        return $out;
    }

    /**
     * Fallback-Check mit GET (wenn HEAD blockiert wird).
     */
    private static function checkWithGet(string $url, int $timeout): int
    {
        try {
            $ch = curl_init($url);
            if (!$ch) return 0;
            curl_setopt_array($ch, [
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_USERAGENT => self::USER_AGENT,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_RANGE => '0-1024', // nur erste 1KB laden
            ]);
            curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            return $code;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Verhindert SSRF auf interne Netze (RFC1918 + loopback + link-local).
     */
    private static function isPrivateHost(string $host): bool
    {
        $host = strtolower($host);
        if ($host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.localhost')) {
            return true;
        }
        // Wenn host eine IP ist: pruefen
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return !filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }
        return false;
    }
}

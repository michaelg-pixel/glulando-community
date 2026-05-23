<?php
/**
 * glulando.de — SeoIndexingService v1.1
 *
 * Meldet neue/aktualisierte Ratgeber-URLs an Google (schnellere Indexierung).
 *   1. Google Indexing-API (URL_UPDATED) — wenn Service-Account-JSON in
 *      .env GOOGLE_INDEXING_SA_JSON (Pfad oder Inline-JSON) konfiguriert ist.
 *   2. Fallback: kein Ping, nur Sitemap (Google crawlt regulär).
 *
 * Ohne Konfiguration: kompletter no-op (kein Fehler). Sitemap allein reicht
 * für Indexierung, der Ping beschleunigt nur.
 *
 * v1.1 23.05.2026: + mintToken($scope) — oeffentlicher OAuth-Token-Helper fuer
 *      DENSELBEN Service-Account, damit der SeoHealthCheckService die Search-
 *      Console-API (Scope webmasters.readonly) nutzen kann, ohne den JWT-Code
 *      zu duplizieren. accessToken() nimmt jetzt einen Scope-Parameter.
 *
 * Hinweis: Die Indexing-API ist offiziell für JobPosting/BroadcastEvent
 * gedacht, funktioniert in der Praxis aber breit als Crawl-Beschleuniger.
 * Bewusst best-effort gehalten, Fehler werden nur geloggt.
 */

namespace Glulando\Services;

class SeoIndexingService
{
    private const ENDPOINT = 'https://indexing.googleapis.com/v3/urlNotifications:publish';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const SCOPE = 'https://www.googleapis.com/auth/indexing';

    /** Best-effort: meldet eine Live-URL an Google. Gibt true bei Erfolg. */
    public static function pingUrl(string $url): bool
    {
        $sa = self::loadServiceAccount();
        if (!$sa) return false; // nicht konfiguriert → still no-op

        $token = self::accessToken($sa);
        if (!$token) return false;

        $payload = json_encode(['url' => $url, 'type' => 'URL_UPDATED']);
        $ch = curl_init(self::ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $token,
            ],
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http >= 400) {
            error_log("[SeoIndexing] ping {$url} HTTP {$http}: " . substr((string)$body, 0, 200));
            return false;
        }
        return true;
    }

    /**
     * Mintet ein OAuth-Access-Token fuer den konfigurierten Service-Account
     * mit einem beliebigen Scope (z.B. webmasters.readonly).
     * @return string|null  null wenn SA nicht konfiguriert / Fehler.
     */
    public static function mintToken(string $scope): ?string
    {
        $sa = self::loadServiceAccount();
        if (!$sa) return null;
        return self::accessToken($sa, $scope);
    }

    // ─── Service-Account / OAuth ──────────────────────────────────────────────

    private static function loadServiceAccount(): ?array
    {
        $raw = getenv('GOOGLE_INDEXING_SA_JSON');
        if (!$raw) return null;
        // Pfad oder Inline-JSON erlauben
        if (str_starts_with(trim($raw), '{')) {
            $json = json_decode($raw, true);
        } elseif (is_file($raw)) {
            $json = json_decode((string)file_get_contents($raw), true);
        } else {
            return null;
        }
        if (!is_array($json) || empty($json['client_email']) || empty($json['private_key'])) return null;
        return $json;
    }

    private static function accessToken(array $sa, string $scope = self::SCOPE): ?string
    {
        $now = time();
        $header = self::b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claim = self::b64url(json_encode([
            'iss'   => $sa['client_email'],
            'scope' => $scope,
            'aud'   => self::TOKEN_URL,
            'iat'   => $now,
            'exp'   => $now + 3600,
        ]));
        $signingInput = $header . '.' . $claim;
        $signature = '';
        if (!openssl_sign($signingInput, $signature, $sa['private_key'], 'sha256WithRSAEncryption')) {
            error_log('[SeoIndexing] JWT-Signatur fehlgeschlagen');
            return null;
        }
        $jwt = $signingInput . '.' . self::b64url($signature);

        $ch = curl_init(self::TOKEN_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion'  => $jwt,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($http >= 400) { error_log("[SeoIndexing] Token HTTP {$http}"); return null; }
        $d = json_decode((string)$body, true);
        return $d['access_token'] ?? null;
    }

    private static function b64url(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}

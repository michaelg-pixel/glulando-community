<?php
/**
 * glulando.de — SeoIndexingService v1.4
 *
 * Meldet neue/aktualisierte Ratgeber-URLs an Google (schnellere Indexierung).
 *   1. Google Indexing-API (URL_UPDATED) — wenn Service-Account-JSON in
 *      .env GOOGLE_INDEXING_SA_JSON (Pfad oder Inline-JSON) konfiguriert ist.
 *   2. Fallback: kein Ping, nur Sitemap (Google crawlt regulär).
 *
 * Ohne Konfiguration: kompletter no-op (kein Fehler). Sitemap allein reicht
 * für Indexierung, der Ping beschleunigt nur.
 *
 * v1.4 26.06.2026: repingNotIndexed($limit=null) liest das Tageslimit jetzt aus
 *      platform_settings seo_reping_per_day (Default 50). Der HealthCheck faehrt
 *      diesen Wert bei niedriger Index-Quote automatisch auf 200 hoch und bei
 *      Erholung wieder auf 50 zurueck -> der Re-Ping reagiert mit, ohne dass der
 *      Cron-Runner etwas wissen muss.
 * v1.3 26.06.2026: repingNotIndexed() markiert den Ping jetzt in pinged_at und
 *      sortiert danach -> rotiert sauber durch alle offenen Seiten, statt immer
 *      dieselben 50 zu pingen. indexed_at bleibt allein dem HealthCheck (echter
 *      Google-Index-Status) vorbehalten.
 * v1.2 26.06.2026: + repingNotIndexed() — Batch-Re-Ping bereits LIVE-er, aber
 *      noch nicht indexierter Seiten. Loest das Problem, dass der Ping bisher
 *      nur einmalig bei Neugenerierung feuerte. No-op ohne Service-Account.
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

use Glulando\Core\Database;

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

        return self::publish($token, $url);
    }

    /**
     * Re-Ping bereits live-er, aber noch NICHT indexierter Ratgeber-Seiten.
     * Markiert den Ping in pinged_at und sortiert danach -> rotiert sauber
     * durch alle offenen Seiten (am laengsten nicht gepingte zuerst, NULL
     * ganz vorne). Setzt indexed_at NICHT (das macht allein der HealthCheck).
     *
     * @param int|null $limit Max. URLs pro Lauf. NULL = aus platform_settings
     *        seo_reping_per_day lesen (Default 50; bei niedriger Index-Quote
     *        fährt der HealthCheck diesen Wert automatisch auf 200 hoch).
     * @return array{enabled:bool, pinged:int, failed:int}
     */
    public static function repingNotIndexed(?int $limit = null): array
    {
        $out = ['enabled' => false, 'pinged' => 0, 'failed' => 0];

        $sa = self::loadServiceAccount();
        if (!$sa) return $out;                 // kein SA → no-op
        $token = self::accessToken($sa);
        if (!$token) return $out;
        $out['enabled'] = true;

        $db = Database::getInstance();
        if ($limit === null) {
            $r = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'seo_reping_per_day'");
            $limit = $r && $r->value !== null ? (int)$r->value : 50;
        }
        $limit = max(1, min(200, $limit));
        // Nur reife Seiten (>3 Tage live) die noch nicht indexiert sind.
        // Am laengsten nicht gepingte zuerst (NULL = noch nie -> ganz vorne).
        $rows = $db->query(
            "SELECT id, silo, slug FROM seo_pages
              WHERE status = 'live' AND indexed_at IS NULL
                AND slug IS NOT NULL AND slug != ''
                AND created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
              ORDER BY (pinged_at IS NULL) DESC, pinged_at ASC, id ASC
              LIMIT {$limit}"
        ) ?: [];

        foreach ($rows as $p) {
            $url = 'https://glulando.de/ratgeber/' . rawurlencode($p->silo) . '/' . rawurlencode($p->slug);
            if (self::publish($token, $url)) {
                $out['pinged']++;
                $db->execute("UPDATE seo_pages SET pinged_at = NOW() WHERE id = ?", [$p->id]);
            } else {
                $out['failed']++;
            }
            usleep(150000); // ~6-7/s, schont das Per-Minute-Limit
        }
        return $out;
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

    // ─── interner Publish-Call (geteilt von pingUrl + repingNotIndexed) ───────

    private static function publish(string $token, string $url): bool
    {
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

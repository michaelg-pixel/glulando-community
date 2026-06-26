<?php
/**
 * glulando.de — BunnyStatsService v1.0 (Services)
 *
 * Holt die ECHTE, von Bunny gemessene Library-Watch-Time und rechnet sie in
 * ausgelieferte GB um. Im Gegensatz zur Log-Schaetzung (VideoQuotaService) ist
 * dies Bunnys eigene Messung inkl. Rewatches und Bot-Filter.
 *
 * WICHTIG: Bei geteilter Library liefert Bunny die Summe ALLER Tenants (library-
 * weit). Daher: "echt fuer dich" (Gesamt) — Pro-Tenant bleibt Schaetzung.
 *
 * Endpoint:  GET https://video.bunnycdn.com/library/{libraryId}/statistics
 *            Header: AccessKey: {libraryKey}
 *            Query:  dateFrom, dateTo (UTC, ISO)
 *   Response: { viewsChart, watchTimeChart, ... }
 *             watchTimeChart = { "YYYY-MM-DD...": sekunden, ... }
 *
 * GB-Formel (identisch zu BunnyCostController): sek * 2.5 Mbps / 8 / 1024.
 *
 * Fail-safe: wirft nie. Bei Fehler -> ['available'=>false].
 */

namespace Glulando\Services;

class BunnyStatsService
{
    private const BITRATE_MBPS = 2.5;
    private const CACHE_TTL = 1800; // 30 Min — Bunny-Stats aendern sich langsam.

    /** In-Memory-Cache pro Request. */
    private static array $cache = [];

    /**
     * Echte Library-Bandbreite (GB) fuer einen Monat (YYYY-MM).
     * $webappId: WebApp die den Bunny-Library-Key haelt (i.d.R. 1).
     */
    public static function realBandwidthGb(int $webappId, ?string $month = null): array
    {
        if (!is_string($month) || !preg_match('/^\d{4}-\d{2}$/', (string)$month)) {
            $month = gmdate('Y-m');
        }

        $cacheKey = "{$webappId}_{$month}";
        if (isset(self::$cache[$cacheKey])) return self::$cache[$cacheKey];

        $result = ['available' => false, 'gb' => 0.0, 'watch_seconds' => 0, 'source' => 'bunny_library_statistics'];

        try {
            $apiKey = IntegrationKeyHelper::getKeySafe('bunny', $webappId);
            $config = IntegrationKeyHelper::getConfig('bunny', $webappId);
            $libraryId = trim((string)($config['library_id'] ?? ''));

            if ($apiKey === '' || $libraryId === '') {
                self::$cache[$cacheKey] = $result;
                return $result;
            }

            // Monatsgrenzen (UTC).
            $from = $month . '-01T00:00:00Z';
            $to = gmdate('Y-m-t', strtotime($month . '-01')) . 'T23:59:59Z';

            $url = "https://video.bunnycdn.com/library/{$libraryId}/statistics"
                 . '?dateFrom=' . urlencode($from) . '&dateTo=' . urlencode($to);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 12,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_HTTPHEADER => ['AccessKey: ' . $apiKey, 'Accept: application/json'],
            ]);
            $resp = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($code < 200 || $code >= 300 || !$resp) {
                error_log("[BunnyStats] HTTP {$code} lib={$libraryId}");
                self::$cache[$cacheKey] = $result;
                return $result;
            }

            $data = json_decode((string)$resp, true);
            $chart = $data['watchTimeChart'] ?? null;
            if (!is_array($chart)) {
                self::$cache[$cacheKey] = $result;
                return $result;
            }

            // watchTimeChart-Werte aufsummieren (Sekunden je Intervall).
            $seconds = 0.0;
            foreach ($chart as $v) {
                if (is_numeric($v)) $seconds += (float)$v;
            }

            $gb = $seconds * self::BITRATE_MBPS / 8 / 1024;

            $result = [
                'available'     => true,
                'gb'            => round($gb, 2),
                'watch_seconds' => (int)$seconds,
                'source'        => 'bunny_library_statistics',
                'shared'        => true, // library-weit, alle Tenants summiert
            ];
        } catch (\Throwable $e) {
            error_log('[BunnyStats] ' . $e->getMessage());
        }

        self::$cache[$cacheKey] = $result;
        return $result;
    }
}

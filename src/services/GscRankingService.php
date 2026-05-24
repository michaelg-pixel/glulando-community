<?php
/**
 * glulando.de — GscRankingService v1.0 (24.05.2026)
 *
 * Holt taeglich echte Ranking-Daten der /ratgeber/-Seiten aus der Google
 * Search Console (searchAnalytics.query) und schreibt Tages-Snapshots in
 * seo_rankings. Aggregation nach Woche/Monat/Jahr passiert spaeter per
 * GROUP BY in der Auswertung (SuperAdmin-Tab "Rankings").
 *
 * Auth: SELBER Service-Account wie Indexing/HealthCheck
 *       (SeoIndexingService::mintToken, Scope webmasters.readonly).
 *       Property aus .env GSC_SITE_URL (Default sc-domain:glulando.de).
 *
 * OHNE Service-Account: kompletter no-op (kein Fehler).
 *
 * Fenster: holt je Lauf die letzten WINDOW_DAYS Tage. GSC liefert Daten erst
 * mit ~2-3 Tagen Verzug; das Fenster + UNIQUE(url,keyword,date)+UPSERT sorgt
 * dafuer, dass spaet eintreffende Tage sauber nachgetragen werden.
 *
 * Serverseitiger Filter: nur Seiten mit /ratgeber/ im Pfad (haelt die Tabelle
 * fokussiert; Bonus-Keywords ohne Match in seo_pages werden mit page_id=NULL
 * trotzdem gespeichert, solange es eine Ratgeber-URL ist).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GscRankingService
{
    private const QUERY_URL  = 'https://searchconsole.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';
    private const SCOPE      = 'https://www.googleapis.com/auth/webmasters.readonly';
    private const WINDOW_DAYS = 5;      // letzte N Tage je Lauf
    private const ROW_LIMIT   = 25000;  // max je API-Seite
    private const MAX_PAGES   = 4;      // Sicherheits-Deckel (4 * 25k Zeilen)

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array Zusammenfassung fuer den Cron-Log. */
    public function run(): array
    {
        $out = ['enabled' => false, 'rows' => 0, 'matched' => 0, 'days' => 0];

        $token = SeoIndexingService::mintToken(self::SCOPE);
        if (!$token) return $out; // SA nicht konfiguriert → still no-op
        $out['enabled'] = true;

        $site  = getenv('GSC_SITE_URL') ?: 'sc-domain:glulando.de';
        $end   = date('Y-m-d', strtotime('-1 day'));
        $start = date('Y-m-d', strtotime('-' . self::WINDOW_DAYS . ' day'));

        $pageMap  = $this->pageMap();
        $startRow = 0;
        $seenDays = [];

        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            $rows = $this->queryApi($token, $site, $start, $end, $startRow);
            if ($rows === null) break;   // Fehler → abbrechen
            if (!$rows) break;           // keine weiteren Zeilen

            foreach ($rows as $r) {
                $keys = $r['keys'] ?? [];
                if (count($keys) < 3) continue;
                [$kw, $url, $day] = $keys;
                $pid = $this->matchPage($url, $pageMap);
                $this->upsert($pid, $url, $kw, $day, $r);
                $out['rows']++;
                if ($pid) $out['matched']++;
                $seenDays[$day] = true;
            }

            if (count($rows) < self::ROW_LIMIT) break;
            $startRow += self::ROW_LIMIT;
        }

        $out['days'] = count($seenDays);
        return $out;
    }

    // ─── Search Console searchAnalytics ───────────────────────────────────────

    /** @return array|null  Zeilen-Array oder null bei Fehler. */
    private function queryApi(string $token, string $site, string $start, string $end, int $startRow): ?array
    {
        $url = sprintf(self::QUERY_URL, rawurlencode($site));
        $payload = json_encode([
            'startDate'  => $start,
            'endDate'    => $end,
            'dimensions' => ['query', 'page', 'date'],
            'type'       => 'web',
            'rowLimit'   => self::ROW_LIMIT,
            'startRow'   => $startRow,
            'dimensionFilterGroups' => [[
                'filters' => [[
                    'dimension'  => 'page',
                    'operator'   => 'contains',
                    'expression' => '/ratgeber/',
                ]],
            ]],
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
        ]);
        $body = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($http >= 400) {
            error_log("[GscRanking] HTTP {$http}: " . substr((string)$body, 0, 180));
            return null;
        }
        $d = json_decode((string)$body, true);
        return $d['rows'] ?? [];
    }

    private function upsert(?int $pid, string $url, string $kw, string $day, array $r): void
    {
        $this->db->execute(
            "INSERT INTO seo_rankings
                (page_id, url, keyword, position, impressions, clicks, ctr, snapshot_date)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                page_id = VALUES(page_id), position = VALUES(position),
                impressions = VALUES(impressions), clicks = VALUES(clicks), ctr = VALUES(ctr)",
            [
                $pid,
                mb_substr($url, 0, 500),
                mb_substr($kw, 0, 255),
                round((float)($r['position'] ?? 0), 2),
                (int)($r['impressions'] ?? 0),
                (int)($r['clicks'] ?? 0),
                round((float)($r['ctr'] ?? 0), 4),
                $day,
            ]
        );
    }

    // ─── Page-Matching (/ratgeber/{silo}/{slug} → seo_pages.id) ───────────────

    /** @return array  "silo/slug" => page_id */
    private function pageMap(): array
    {
        $map = [];
        $rows = $this->db->query("SELECT id, silo, slug FROM seo_pages WHERE slug IS NOT NULL AND slug != ''");
        foreach (($rows ?: []) as $p) {
            $map[$p->silo . '/' . $p->slug] = (int)$p->id;
        }
        return $map;
    }

    private function matchPage(string $url, array $map): ?int
    {
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        if (!preg_match('#/ratgeber/([^/]+)/([^/?#]+)#', $path, $m)) return null;
        $key = rawurldecode($m[1]) . '/' . rawurldecode($m[2]);
        return $map[$key] ?? null;
    }
}

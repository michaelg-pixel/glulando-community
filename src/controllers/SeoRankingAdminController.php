<?php
/**
 * glulando.de — SeoRankingAdminController v1.2 (24.05.2026)
 *
 * Auswertung der echten Search-Console-Rankings (Tabelle seo_rankings, befuellt
 * vom GscRankingService im Daily-Cron). Liefert pro Zeitraum (Woche/Monat/Jahr):
 *   - Gesamt-Kennzahlen (Klicks, Impressionen, Ø-Position, Keyword-Anzahl)
 *     inkl. Vergleich zur Vorperiode (Trend)
 *   - Tages-Serie (fuer Verlaufs-Chart)
 *   - Keyword-Tabelle (welche Seite rankt mit welchem Keyword, Position, Klicks)
 *     mit Positions-/Klick-Delta gegenueber der Vorperiode
 *   - status(): GSC-Anbindungs-Status (verbunden / nicht konfiguriert) fuer ein
 *     Badge auf der Rankings-Seite — unterscheidet "warten" von "kaputt".
 *
 * Endpoint: GET /api/v1/superadmin/seo/rankings?period=week|month|year
 *           GET /api/v1/superadmin/seo/rankings/status
 * (Auth + Superadmin, wie restliche SEO-Admin-Endpoints).
 *
 * v1.2 24.05.2026: + status() — meldet, ob der Google-Service-Account (env
 *      GOOGLE_INDEXING_SA_JSON) hinterlegt ist UND ob ein Token mintbar ist
 *      (echter Auth-Test), plus GSC-Property + letzter Snapshot. Keine Secrets.
 * v1.1 24.05.2026: GROUP-BY-Fix — page_id/silo/slug in GROUP BY aufgenommen
 *      (ONLY_FULL_GROUP_BY ist aktiv; sind pro URL konstant, Gruppierung
 *      unveraendert). Vorher: SQL-Error 1055.
 *
 * Bewusst eigener Controller (statt SeoAdminController aufzublaehen).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SeoIndexingService;

class SeoRankingAdminController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /rankings?period=week|month|year */
    public function rankings(): void
    {
        $period = $_GET['period'] ?? 'month';
        $days = match ($period) { 'week' => 7, 'year' => 365, default => 30 };

        $today    = new \DateTimeImmutable('today');
        $curFrom  = $today->modify("-{$days} day")->format('Y-m-d');
        $prevFrom = $today->modify('-' . ($days * 2) . ' day')->format('Y-m-d');
        $prevTo   = $today->modify("-{$days} day")->format('Y-m-d'); // exklusiv

        Response::success([
            'period'      => $period,
            'days'        => $days,
            'range'       => ['from' => $curFrom, 'to' => $today->format('Y-m-d')],
            'totals'      => $this->totals($curFrom, null),
            'totals_prev' => $this->totals($prevFrom, $prevTo),
            'series'      => $this->series($curFrom),
            'keywords'    => $this->keywords($curFrom, $prevFrom, $prevTo),
        ]);
    }

    /**
     * GET /rankings/status — Anbindungs-Status fuer das Badge.
     * env_present: Service-Account-JSON in .env hinterlegt.
     * auth_ok:     Token liess sich tatsaechlich minten (echte Authentifizierung).
     * Keine Secrets im Response.
     */
    public function status(): void
    {
        $envPresent = trim((string)getenv('GOOGLE_INDEXING_SA_JSON')) !== '';
        $authOk = false;
        if ($envPresent) {
            $authOk = SeoIndexingService::mintToken(
                'https://www.googleapis.com/auth/webmasters.readonly'
            ) !== null;
        }
        $r = $this->db->queryOne("SELECT MAX(snapshot_date) d, COUNT(*) c FROM seo_rankings");
        Response::success([
            'env_present'   => $envPresent,
            'auth_ok'       => $authOk,
            'site_url'      => getenv('GSC_SITE_URL') ?: 'sc-domain:glulando.de',
            'last_snapshot' => $r->d ?? null,
            'rows'          => (int)($r->c ?? 0),
        ]);
    }

    // ─── Aggregationen ────────────────────────────────────────────────────────

    /** Gesamt-Kennzahlen ab $from (bis heute) oder $from..$to (exklusiv $to). */
    private function totals(string $from, ?string $to): array
    {
        [$cond, $args] = $this->dateCond($from, $to);
        $r = $this->db->queryOne(
            "SELECT COALESCE(SUM(clicks),0) clicks, COALESCE(SUM(impressions),0) impressions,
                    ROUND(AVG(position),1) position, COUNT(DISTINCT keyword) keywords
             FROM seo_rankings WHERE {$cond}",
            $args
        );
        return [
            'clicks'      => (int)($r->clicks ?? 0),
            'impressions' => (int)($r->impressions ?? 0),
            'position'    => $r->position !== null ? (float)$r->position : null,
            'keywords'    => (int)($r->keywords ?? 0),
        ];
    }

    /** Tages-Serie ab $from fuer den Verlaufs-Chart. */
    private function series(string $from): array
    {
        $rows = $this->db->query(
            "SELECT snapshot_date d, SUM(clicks) clicks, SUM(impressions) impressions,
                    ROUND(AVG(position),1) position
             FROM seo_rankings WHERE snapshot_date >= ?
             GROUP BY snapshot_date ORDER BY snapshot_date ASC",
            [$from]
        );
        return array_map(fn($r) => [
            'date'        => $r->d,
            'clicks'      => (int)$r->clicks,
            'impressions' => (int)$r->impressions,
            'position'    => $r->position !== null ? (float)$r->position : null,
        ], $rows ?: []);
    }

    /** Keyword-Tabelle inkl. Delta zur Vorperiode. */
    private function keywords(string $curFrom, string $prevFrom, string $prevTo): array
    {
        $cur = $this->db->query(
            "SELECT r.url, r.keyword, r.page_id, p.silo, p.slug,
                    ROUND(AVG(r.position),1) position, MIN(r.position) best,
                    SUM(r.clicks) clicks, SUM(r.impressions) impressions,
                    ROUND(AVG(r.ctr)*100,1) ctr
             FROM seo_rankings r
             LEFT JOIN seo_pages p ON p.id = r.page_id
             WHERE r.snapshot_date >= ?
             GROUP BY r.url, r.keyword, r.page_id, p.silo, p.slug
             ORDER BY impressions DESC, clicks DESC
             LIMIT 200",
            [$curFrom]
        );

        // Vorperiode als Lookup (url|keyword → position/clicks)
        $prev = $this->db->query(
            "SELECT r.url, r.keyword, ROUND(AVG(r.position),1) position, SUM(r.clicks) clicks
             FROM seo_rankings r
             WHERE r.snapshot_date >= ? AND r.snapshot_date < ?
             GROUP BY r.url, r.keyword",
            [$prevFrom, $prevTo]
        );
        $prevMap = [];
        foreach (($prev ?: []) as $p) {
            $prevMap[$p->url . '|' . $p->keyword] = ['position' => (float)$p->position, 'clicks' => (int)$p->clicks];
        }

        $out = [];
        foreach (($cur ?: []) as $r) {
            $pp = $prevMap[$r->url . '|' . $r->keyword] ?? null;
            // Positions-Delta: prev - cur. >0 = verbessert (in der Suche nach oben).
            $posDelta = $pp ? round($pp['position'] - (float)$r->position, 1) : null;
            $out[] = [
                'keyword'     => $r->keyword,
                'url'         => $r->url,
                'page_id'     => $r->page_id ? (int)$r->page_id : null,
                'silo'        => $r->silo,
                'slug'        => $r->slug,
                'position'    => (float)$r->position,
                'best'        => (float)$r->best,
                'clicks'      => (int)$r->clicks,
                'impressions' => (int)$r->impressions,
                'ctr'         => (float)$r->ctr,
                'pos_delta'   => $posDelta,
                'clicks_delta'=> $pp ? ((int)$r->clicks - $pp['clicks']) : null,
                'is_new'      => $pp === null,
            ];
        }
        return $out;
    }

    /** Baut WHERE-Bedingung + Args fuer einen Zeitraum. */
    private function dateCond(string $from, ?string $to): array
    {
        if ($to === null) return ['snapshot_date >= ?', [$from]];
        return ['snapshot_date >= ? AND snapshot_date < ?', [$from, $to]];
    }
}

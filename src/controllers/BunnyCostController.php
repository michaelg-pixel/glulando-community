<?php
/**
 * glulando.de — Bunny Traffic Cost Controller v1.1
 *
 * Schaetzt den ausgelieferten Bunny-Stream-Traffic pro Tenant (webapp_id)
 * aus den erfassten Watch-Sekunden (video_watch_log.seconds_watched) und
 * rechnet ihn in GB + EUR Kosten um.
 *
 * v1.1 26.06.2026: + ECHTE Library-Bandbreite von Bunny (BunnyStatsService)
 *       als Gegenprobe zur Log-Schaetzung. "real_bunny" im Response zeigt die
 *       von Bunny gemessene Gesamt-Watch-Time -> GB (library-weit, alle Tenants).
 *       So erkennt der SuperAdmin Drift/Missbrauch: Summe Schaetzung vs. echt.
 *
 * Formel:  GB  = Sekunden * BITRATE_MBPS / 8 / 1024
 *          EUR = (Storage-GB * STORAGE_EUR) + (Traffic-GB * TRAFFIC_EUR)
 *
 * Annahmen (konservativ, anpassbar):
 *  - BITRATE_MBPS = 2.5  (Bunny adaptiv, 720p-Schnitt)
 *  - TRAFFIC_EUR  = 0.01 EUR/GB ausgeliefert (EU/NA)
 *  - STORAGE_EUR  = 0.01 EUR/GB/Monat
 *
 * Storage wird nur grob geschaetzt (Anzahl Videos * AVG_VIDEO_GB), da die
 * exakte Dateigroesse nicht in der DB liegt.
 *
 * Route (SuperAdmin, Auth): GET /api/v1/superadmin/bunny-costs?month=YYYY-MM
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BunnyStatsService;

class BunnyCostController
{
    private Database $db;

    private const BITRATE_MBPS = 2.5;
    private const TRAFFIC_EUR  = 0.01;
    private const STORAGE_EUR  = 0.01;
    private const AVG_VIDEO_GB = 0.3; // grobe Annahme pro Video fuer Storage

    /** WebApp die den Bunny-Library-Key haelt (Master-Library). */
    private const MASTER_BUNNY_WEBAPP_ID = 1;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /api/v1/superadmin/bunny-costs?month=YYYY-MM */
    public function overview(): void
    {
        $user = $this->auth();
        if (($user->role ?? '') !== 'superadmin') {
            Response::error('Nur SuperAdmin.', 403); return;
        }

        // Monat validieren, sonst aktueller UTC-Monat.
        $month = (string)($_GET['month'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) { $month = gmdate('Y-m'); }
        $start = $month . '-01';

        // Traffic-Sekunden pro Tenant fuer den Monat.
        $rows = $this->db->query(
            "SELECT vwl.webapp_id,
                    w.name AS tenant_name,
                    SUM(vwl.seconds_watched) AS total_seconds,
                    COUNT(DISTINCT vwl.user_id) AS viewers
             FROM video_watch_log vwl
             LEFT JOIN webapps w ON w.id = vwl.webapp_id
             WHERE vwl.watch_date >= ?
               AND vwl.watch_date < DATE_ADD(?, INTERVAL 1 MONTH)
             GROUP BY vwl.webapp_id, w.name
             ORDER BY total_seconds DESC",
            [$start, $start]
        );

        // Storage grob: Anzahl Videos je Tenant.
        $storageRows = $this->db->query(
            "SELECT c.webapp_id, COUNT(cv.id) AS video_count
             FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             GROUP BY c.webapp_id"
        );
        $storageByTenant = [];
        foreach ($storageRows as $s) {
            $storageByTenant[(int)$s->webapp_id] = (int)$s->video_count;
        }

        $tenants = [];
        $sumTrafficGb = 0.0;
        $sumEur = 0.0;

        foreach ($rows as $r) {
            $wid = (int)$r->webapp_id;
            $seconds = (int)$r->total_seconds;
            $trafficGb = $seconds * self::BITRATE_MBPS / 8 / 1024;

            $videoCount = $storageByTenant[$wid] ?? 0;
            $storageGb = $videoCount * self::AVG_VIDEO_GB;

            $eur = ($trafficGb * self::TRAFFIC_EUR) + ($storageGb * self::STORAGE_EUR);

            $sumTrafficGb += $trafficGb;
            $sumEur += $eur;

            $tenants[] = [
                'webapp_id'   => $wid,
                'tenant_name' => $r->tenant_name ?: ('Tenant #' . $wid),
                'viewers'     => (int)$r->viewers,
                'hours'       => round($seconds / 3600, 1),
                'traffic_gb'  => round($trafficGb, 2),
                'storage_gb'  => round($storageGb, 2),
                'cost_eur'    => round($eur, 2),
            ];
        }

        // v1.1: ECHTE Library-Bandbreite von Bunny (library-weit, alle Tenants).
        // Fail-silent: bei Nichtverfuegbarkeit bleibt available=false.
        $realBunny = ['available' => false];
        try {
            $realBunny = BunnyStatsService::realBandwidthGb(self::MASTER_BUNNY_WEBAPP_ID, $month);
        } catch (\Throwable $e) {
            error_log('[BunnyCost] real stats err: ' . $e->getMessage());
        }

        // Drift: echt vs. Summe Schaetzung (nur wenn echte Zahl verfuegbar).
        $drift = null;
        if (!empty($realBunny['available'])) {
            $realGb = (float)($realBunny['gb'] ?? 0);
            $estGb = round($sumTrafficGb, 2);
            $drift = [
                'estimated_gb' => $estGb,
                'real_gb'      => $realGb,
                'diff_gb'      => round($realGb - $estGb, 2),
                'real_cost_eur'=> round($realGb * self::TRAFFIC_EUR, 2),
            ];
        }

        Response::success([
            'month'            => $month,
            'assumptions'      => [
                'bitrate_mbps' => self::BITRATE_MBPS,
                'traffic_eur_per_gb' => self::TRAFFIC_EUR,
                'storage_eur_per_gb' => self::STORAGE_EUR,
            ],
            'total_traffic_gb' => round($sumTrafficGb, 2),
            'total_cost_eur'   => round($sumEur, 2),
            'real_bunny'       => $realBunny,
            'drift'            => $drift,
            'tenants'          => $tenants,
        ]);
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

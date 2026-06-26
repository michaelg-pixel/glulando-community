<?php
/**
 * glulando.de — VideoQuotaService v1.0 (Services)
 *
 * Faire Limitierung der inklusiven Bunny-Video-Nutzung pro Tenant (webapp_id).
 * Schuetzt die geteilte Platform-Bunny-Library vor Power-User-Missbrauch.
 *
 * Zwei Dimensionen:
 *  1) SPEICHER  = Anzahl hochgeladener Videos  -> HART (Upload-Gate)
 *  2) BANDBREITE = ausgelieferter Stream-Traffic/Monat -> SOFT (Warnung/Flag)
 *
 * Bandbreite wird LIVE aus video_watch_log geschaetzt (gleiche Formel wie
 * BunnyCostController: Sekunden * 2.5 Mbps / 8 / 1024 = GB). Kein Cron noetig.
 *
 * webapp_id=1 (eigene Community) ist von allen Limits ausgenommen.
 *
 * Fail-safe: wirft nie. Bei DB-Fehler -> Upload wird ERLAUBT (kein Lockout
 * legitimer Admins durch technische Stoerung).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class VideoQuotaService
{
    /** Max. Anzahl Videos pro Tenant (Lifetime-Plan inklusive). */
    public const MAX_VIDEOS = 100;

    /** Max. ausgelieferte Bandbreite pro Kalendermonat in GB (Soft-Cap). */
    public const MAX_BANDWIDTH_GB = 150.0;

    /** Bitrate-Annahme fuer Traffic-Schaetzung (Bunny adaptiv, 720p-Schnitt). */
    private const BITRATE_MBPS = 2.5;

    /** Warnschwelle (Prozent) ab der die UI warnt. */
    private const WARN_PERCENT = 80;

    /** Tenants ohne Limit (eigene Community). */
    private const EXEMPT_WEBAPP_IDS = [1];

    /**
     * Darf dieser Tenant noch ein Video hochladen?
     * Bei DB-Fehler bewusst TRUE (kein Lockout durch Technik).
     */
    public static function canUpload(int $webappId): bool
    {
        if (self::isExempt($webappId)) return true;
        try {
            return self::countVideos($webappId) < self::MAX_VIDEOS;
        } catch (\Throwable $e) {
            error_log("[VideoQuota] canUpload err wid={$webappId}: " . $e->getMessage());
            return true;
        }
    }

    /** Anzahl Videos des Tenants (ueber dessen Kurse). */
    public static function countVideos(int $webappId): int
    {
        if ($webappId <= 0) return 0;
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT COUNT(cv.id) AS cnt
             FROM course_videos cv
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ?",
            [$webappId]
        );
        return $row ? (int)$row->cnt : 0;
    }

    /**
     * Geschaetzte ausgelieferte Bandbreite (GB) im angegebenen Monat (YYYY-MM).
     * Default: aktueller UTC-Monat.
     */
    public static function bandwidthGb(int $webappId, ?string $month = null): float
    {
        if ($webappId <= 0) return 0.0;
        if (!is_string($month) || !preg_match('/^\d{4}-\d{2}$/', (string)$month)) {
            $month = gmdate('Y-m');
        }
        $start = $month . '-01';

        try {
            $db = Database::getInstance();
            $row = $db->queryOne(
                "SELECT COALESCE(SUM(seconds_watched),0) AS secs
                 FROM video_watch_log
                 WHERE webapp_id = ?
                   AND watch_date >= ?
                   AND watch_date < DATE_ADD(?, INTERVAL 1 MONTH)",
                [$webappId, $start, $start]
            );
            $seconds = $row ? (int)$row->secs : 0;
            return $seconds * self::BITRATE_MBPS / 8 / 1024;
        } catch (\Throwable $e) {
            error_log("[VideoQuota] bandwidthGb err wid={$webappId}: " . $e->getMessage());
            return 0.0;
        }
    }

    /**
     * Vollstaendiger Quota-Status fuer UI (Admin-Panel + SuperAdmin).
     * Liefert beide Dimensionen inkl. Prozent, Warn-/Limit-Flags.
     */
    public static function getStatus(int $webappId): array
    {
        $exempt = self::isExempt($webappId);

        $videos = 0;
        $bwGb   = 0.0;
        try {
            $videos = self::countVideos($webappId);
            $bwGb   = self::bandwidthGb($webappId);
        } catch (\Throwable $e) {
            error_log("[VideoQuota] getStatus err wid={$webappId}: " . $e->getMessage());
        }

        $videoPct = self::MAX_VIDEOS > 0 ? (int)round($videos / self::MAX_VIDEOS * 100) : 0;
        $bwPct    = self::MAX_BANDWIDTH_GB > 0 ? (int)round($bwGb / self::MAX_BANDWIDTH_GB * 100) : 0;

        return [
            'exempt' => $exempt,
            'videos' => [
                'used'        => $videos,
                'limit'       => self::MAX_VIDEOS,
                'percent'     => $exempt ? 0 : min(100, $videoPct),
                'warn'        => !$exempt && $videoPct >= self::WARN_PERCENT,
                'exceeded'    => !$exempt && $videos >= self::MAX_VIDEOS,
            ],
            'bandwidth' => [
                'used_gb'     => round($bwGb, 1),
                'limit_gb'    => self::MAX_BANDWIDTH_GB,
                'percent'     => $exempt ? 0 : min(100, $bwPct),
                'warn'        => !$exempt && $bwPct >= self::WARN_PERCENT,
                'exceeded'    => !$exempt && $bwGb >= self::MAX_BANDWIDTH_GB,
            ],
        ];
    }

    /** Klartext-Meldung fuers Upload-Gate (HTTP 403). */
    public static function uploadDeniedMessage(int $webappId): string
    {
        $used = self::MAX_VIDEOS;
        try { $used = self::countVideos($webappId); } catch (\Throwable $e) {}
        return 'Video-Limit erreicht (' . $used . '/' . self::MAX_VIDEOS .
               '). Dein Plan beinhaltet bis zu ' . self::MAX_VIDEOS .
               ' Videos. Loesche nicht mehr benoetigte Videos oder kontaktiere den Support fuer eine Erweiterung.';
    }

    private static function isExempt(int $webappId): bool
    {
        return in_array($webappId, self::EXEMPT_WEBAPP_IDS, true);
    }
}

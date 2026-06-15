<?php
/**
 * glulando.de — Video Heartbeat Controller v1.1
 *
 * Zweck: Erfasst tatsaechlich angesehene Video-Sekunden pro Member/Video/Tag,
 * damit der ausgelieferte Bunny-Traffic pro Tenant (webapp_id) geschaetzt
 * werden kann (GB = Sekunden * Bitrate). Kein Bunny-API-Call noetig.
 *
 * Der Player sendet alle ~15s ein Delta (delta_seconds). Wir addieren es
 * tagesweise auf den Eintrag (webapp_id,user_id,video_id,watch_date).
 *
 * UTC-Konsistenz: watch_date via gmdate() (DB/Cron rechnen in UTC).
 *
 * v1.1: Tenant-Fallback ueber user_community_memberships (users hat KEINE
 *       webapp_id-Spalte). Primaerweg bleibt courses.webapp_id via course_id.
 *
 * Route (Member, Auth):  POST /api/v1/video/heartbeat
 *   Body: { "video_id": "GUID", "course_id": 123, "delta_seconds": 15 }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class VideoHeartbeatController
{
    private Database $db;

    /** Obergrenze pro Heartbeat – schuetzt vor manipulierten Deltas (max 5 Min). */
    private const MAX_DELTA = 300;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/video/heartbeat */
    public function beat(): void
    {
        $user = $this->auth();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $videoId = trim((string)($input['video_id'] ?? ''));
        $courseId = isset($input['course_id']) ? (int)$input['course_id'] : null;
        $delta = (int)($input['delta_seconds'] ?? 0);

        if ($videoId === '' || mb_strlen($videoId) > 100) {
            Response::error('Ungueltige video_id.', 422); return;
        }
        if ($delta <= 0) { Response::success(['saved' => false]); return; }
        if ($delta > self::MAX_DELTA) { $delta = self::MAX_DELTA; }

        // webapp_id des Members ermitteln (Tenant-Zuordnung).
        $webappId = $this->resolveWebappId($user, $courseId);
        if ($webappId <= 0) { Response::error('Kein Tenant-Kontext.', 422); return; }

        $today = gmdate('Y-m-d'); // UTC

        try {
            $this->db->insert(
                "INSERT INTO video_watch_log
                    (webapp_id, user_id, video_id, course_id, seconds_watched, watch_date, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    seconds_watched = seconds_watched + VALUES(seconds_watched)",
                [$webappId, (int)$user->sub, $videoId, $courseId, $delta, $today]
            );
        } catch (\Throwable $e) {
            // Fail-silent: Tracking darf den Player nie blockieren.
            error_log('[VideoHeartbeat] ' . $e->getMessage());
            Response::success(['saved' => false]);
            return;
        }

        Response::success(['saved' => true]);
    }

    /**
     * Tenant-Zuordnung: bevorzugt ueber den Kurs (courses.webapp_id),
     * sonst ueber Token bzw. die Community-Mitgliedschaft des Users.
     */
    private function resolveWebappId(object $user, ?int $courseId): int
    {
        if ($courseId) {
            $c = $this->db->queryOne(
                "SELECT webapp_id FROM courses WHERE id = ? LIMIT 1",
                [$courseId]
            );
            if ($c && (int)$c->webapp_id > 0) { return (int)$c->webapp_id; }
        }
        // Fallback: webapp_id aus dem Token (falls vorhanden) ...
        if (!empty($user->webapp_id)) { return (int)$user->webapp_id; }
        // ... oder ueber die juengste Community-Mitgliedschaft des Users.
        $u = $this->db->queryOne(
            "SELECT webapp_id FROM user_community_memberships
             WHERE user_id = ? ORDER BY joined_at DESC LIMIT 1",
            [(int)$user->sub]
        );
        return $u ? (int)$u->webapp_id : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

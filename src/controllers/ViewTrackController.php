<?php
/**
 * glulando.de — View Track Controller v1.0
 *
 * Zweck: Erfasst, welche Spaces / Kurse / Tools ein Member ansieht, damit
 * die BehavioralEngine darauf reagieren kann ("3x Kurs angesehen, kein Kauf").
 *
 * Aggregation tagesweise auf (webapp_id,user_id,target_type,target_id,view_date)
 * — kein Roh-Event-Log, dadurch klein und DSGVO-schonend.
 *
 * UTC-Konsistenz: view_date via gmdate() (DB/Cron rechnen in UTC).
 *
 * Route (Member, Auth):  POST /api/v1/track/view
 *   Body: { "target_type": "course", "target_id": 126 }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ViewTrackController
{
    private Database $db;

    private const TYPES = ['space', 'course', 'tool'];

    /** Gleiches Ziel zaehlt max. 1x pro N Sekunden (Reload-/Tab-Spam-Schutz). */
    private const MIN_GAP_SECONDS = 300;

    /** Obergrenze Views je Ziel und Tag — verhindert aufgeblaehte Zaehler. */
    private const MAX_PER_DAY = 20;

    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /api/v1/track/view */
    public function track(): void
    {
        $user = $this->auth();

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = strtolower(trim((string)($input['target_type'] ?? '')));
        $tid  = (int)($input['target_id'] ?? 0);

        if (!in_array($type, self::TYPES, true) || $tid <= 0) {
            Response::success(['saved' => false]);
            return;
        }

        $webappId = $this->resolveWebappId($user, $type, $tid);
        if ($webappId <= 0) { Response::success(['saved' => false]); return; }

        $userId = (int)$user->sub;
        $today  = gmdate('Y-m-d');

        try {
            // Debounce: gleicher View innerhalb der Sperrfrist wird ignoriert.
            $last = $this->db->queryOne(
                "SELECT view_count, last_view_at FROM member_view_log
                  WHERE webapp_id = ? AND user_id = ? AND target_type = ?
                    AND target_id = ? AND view_date = ? LIMIT 1",
                [$webappId, $userId, $type, $tid, $today]
            );

            if ($last) {
                if ((int)$last->view_count >= self::MAX_PER_DAY) {
                    Response::success(['saved' => false]); return;
                }
                $age = time() - strtotime((string)$last->last_view_at . ' UTC');
                if ($age < self::MIN_GAP_SECONDS) {
                    Response::success(['saved' => false]); return;
                }
            }

            $this->db->insert(
                "INSERT INTO member_view_log
                    (webapp_id, user_id, target_type, target_id, view_count, view_date, last_view_at)
                 VALUES (?, ?, ?, ?, 1, ?, UTC_TIMESTAMP())
                 ON DUPLICATE KEY UPDATE
                    view_count = view_count + 1,
                    last_view_at = UTC_TIMESTAMP()",
                [$webappId, $userId, $type, $tid, $today]
            );
        } catch (\Throwable $e) {
            // Fail-silent: Tracking darf die App nie blockieren.
            error_log('[ViewTrack] ' . $e->getMessage());
            Response::success(['saved' => false]);
            return;
        }

        Response::success(['saved' => true]);
    }

    /**
     * Tenant-Zuordnung: bevorzugt ueber das Ziel selbst (Space/Kurs kennen
     * ihre webapp_id), sonst Token bzw. juengste Community-Mitgliedschaft.
     */
    private function resolveWebappId(object $user, string $type, int $tid): int
    {
        $table = match ($type) {
            'space'  => 'community_spaces',
            'course' => 'courses',
            'tool'   => 'generated_tools',
            default  => '',
        };

        if ($table !== '') {
            try {
                $r = $this->db->queryOne("SELECT webapp_id FROM {$table} WHERE id = ? LIMIT 1", [$tid]);
                if ($r && (int)$r->webapp_id > 0) return (int)$r->webapp_id;
            } catch (\Throwable $e) { /* Tabelle fehlt -> Fallback */ }
        }

        if (!empty($user->webapp_id)) return (int)$user->webapp_id;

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

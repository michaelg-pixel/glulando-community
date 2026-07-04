<?php
/**
 * glulando.de — PushTargetService v1.0
 * Aktions-basiertes Targeting fuer Admin-Push-Kampagnen (/admin/push).
 * Segmente:
 *   all | active | inactive | ghost  (wie PushService::sendToSegment)
 *   new_7d       — Member beigetreten in den letzten 7 Tagen
 *   post_engaged — hat Post X geliked ODER kommentiert (braucht target_post_id)
 *   rsvp_going   — hat bei Event-Post X zugesagt (post_rsvps.status='going')
 * Zusaetzlich: Empfaenger-Count (Live-Vorschau), Quiet-Hours-Shift (22–8 Uhr),
 * Tageslimit-Check (gleiche Logik wie PushController::broadcastLimitBlock,
 * kompakt dupliziert, da dort private).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PushTargetService
{
    public const SEGMENTS = ['all', 'active', 'inactive', 'ghost', 'new_7d', 'post_engaged', 'rsvp_going'];
    private const UNLIMITED_FEATURE = 'unlimited_push_notifications';
    private const FREE_PUSH_PER_DAY = 3;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** WHERE-Zusatz + Params fuer ein Segment (Basis: push_subscriptions ps JOIN users u). */
    private function segmentCondition(string $segment, int $postId): array
    {
        switch ($segment) {
            case 'active':
                return [" AND u.last_login_at >= (NOW() - INTERVAL 7 DAY)", []];
            case 'inactive':
                return [" AND u.last_login_at IS NOT NULL AND u.last_login_at < (NOW() - INTERVAL 7 DAY)", []];
            case 'ghost':
                return [" AND u.last_login_at IS NULL", []];
            case 'new_7d':
                return [" AND u.created_at >= (NOW() - INTERVAL 7 DAY)", []];
            case 'post_engaged':
                return [
                    " AND (EXISTS(SELECT 1 FROM likes l WHERE l.post_id = ? AND l.user_id = u.id)
                       OR EXISTS(SELECT 1 FROM comments c WHERE c.post_id = ? AND c.user_id = u.id))",
                    [$postId, $postId]
                ];
            case 'rsvp_going':
                return [
                    " AND EXISTS(SELECT 1 FROM post_rsvps r WHERE r.post_id = ? AND r.user_id = u.id AND r.status = 'going')",
                    [$postId]
                ];
            default: // 'all'
                return ["", []];
        }
    }

    /** Subscriptions eines Segments (fuer PushService::sendToSubscriptions-kompatible Struktur). */
    public function resolveSubscriptions(int $webappId, string $segment, int $postId = 0): array
    {
        if (!in_array($segment, self::SEGMENTS, true)) $segment = 'all';
        if (in_array($segment, ['post_engaged', 'rsvp_going'], true) && $postId <= 0) return [];
        [$cond, $params] = $this->segmentCondition($segment, $postId);
        return $this->db->query(
            "SELECT ps.* FROM push_subscriptions ps
             JOIN users u ON u.id = ps.user_id
             WHERE ps.webapp_id = ? AND u.status = 'active'" . $cond,
            array_merge([$webappId], $params)
        );
    }

    /** Anzahl eindeutiger Empfaenger (Live-Vorschau im UI). */
    public function countTargets(int $webappId, string $segment, int $postId = 0): int
    {
        if (!in_array($segment, self::SEGMENTS, true)) $segment = 'all';
        if (in_array($segment, ['post_engaged', 'rsvp_going'], true) && $postId <= 0) return 0;
        [$cond, $params] = $this->segmentCondition($segment, $postId);
        $row = $this->db->queryOne(
            "SELECT COUNT(DISTINCT ps.user_id) AS c FROM push_subscriptions ps
             JOIN users u ON u.id = ps.user_id
             WHERE ps.webapp_id = ? AND u.status = 'active'" . $cond,
            array_merge([$webappId], $params)
        );
        return (int)($row->c ?? 0);
    }

    /** Letzte Posts fuer den Post-Picker im UI (post_engaged / rsvp_going). */
    public function recentPosts(int $webappId, int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $rows = $this->db->query(
            "SELECT id, LEFT(content, 90) AS excerpt, created_at
             FROM posts WHERE webapp_id = ?
             ORDER BY created_at DESC LIMIT " . $limit,
            [$webappId]
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [
                'id'      => (int)$r->id,
                'excerpt' => trim((string)$r->excerpt),
                'date'    => $r->created_at,
            ];
        }
        return $out;
    }

    /**
     * Quiet-Hours: 22:00–07:59 -> auf 08:00 verschieben (gleicher bzw. naechster Tag).
     * Gibt [DateTime, bool $shifted] zurueck.
     */
    public static function applyQuietHours(\DateTime $dt): array
    {
        $h = (int)$dt->format('G');
        if ($h >= 22) {
            $dt = (clone $dt)->modify('+1 day')->setTime(8, 0, 0);
            return [$dt, true];
        }
        if ($h < 8) {
            $dt = (clone $dt)->setTime(8, 0, 0);
            return [$dt, true];
        }
        return [$dt, false];
    }

    /**
     * Tageslimit-Check (analog PushController v2.8). true = blockiert.
     * Zaehlt broadcast + campaign + scheduled Sends von heute.
     */
    public function dailyLimitReached(int $webappId, int $tenantId): bool
    {
        if ($tenantId > 0 && (new FeatureService())->hasPurchased($tenantId, self::UNLIMITED_FEATURE)) {
            return false;
        }
        $limRow = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'lite_free_push_per_day' LIMIT 1");
        $limit = ($limRow && $limRow->value !== '' && $limRow->value !== null)
            ? max(0, (int)$limRow->value)
            : self::FREE_PUSH_PER_DAY;
        $used = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS c FROM push_send_log
             WHERE webapp_id = ? AND target_type IN ('broadcast','campaign','scheduled') AND created_at >= CURDATE()",
            [$webappId]
        )->c ?? 0);
        return $used >= $limit;
    }

    /** Tenant-ID zu einer WebApp (fuer Cron ohne Auth-Kontext). */
    public function tenantIdForWebapp(int $webappId): int
    {
        $row = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
        return (int)($row->tenant_id ?? 0);
    }
}

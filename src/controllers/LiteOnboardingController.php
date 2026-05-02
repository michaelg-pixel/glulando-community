<?php
/**
 * glulando.de - LiteOnboardingController v1.0
 * v1.0: Status-Endpoint fuer das Background-Seeding der KI-Experten beim
 *       Admin-Signup. Wird von admin-autopost-seeding-toast.js gepollt
 *       (alle 5 Sek), um nach erfolgreichem Seeding die Liste neu zu laden.
 *       Returns: {seeding:bool, count:int, max:10, age_seconds:int, blocked:bool}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LiteOnboardingController
{
    private const MAX_EXPERTS = 10;
    private const SEEDING_TIMEOUT_SECONDS = 300; // nach 5 min nicht mehr als seeding markieren

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/admin/onboarding/seeding-status */
    public function seedingStatus(array $params = []): void
    {
        $wid = $this->resolveWebappId();
        if (!$wid) { Response::error('WebApp', 404); return; }

        $webapp = $this->db->queryOne(
            "SELECT id, created_at FROM webapps WHERE id = ?",
            [$wid]
        );
        if (!$webapp) { Response::error('WebApp nicht gefunden', 404); return; }

        $countRow = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM fake_community_members
             WHERE webapp_id = ? AND specialty IS NOT NULL",
            [$wid]
        );
        $count = (int)($countRow->cnt ?? 0);

        $ageSeconds = max(0, time() - strtotime((string)$webapp->created_at));

        // Bereits geblockt? Dann gilt Seeding als abgeschlossen.
        $blockedRow = $this->db->queryOne(
            "SELECT 1 FROM feature_flags
             WHERE webapp_id = ? AND feature = 'platform_ai_fallback_blocked' AND enabled = 1
             LIMIT 1",
            [$wid]
        );
        $blocked = (bool)$blockedRow;

        // "seeding" = Webapp ist frisch UND Liste noch nicht voll UND Block-Flag noch nicht gesetzt.
        $seeding = !$blocked
            && $count < self::MAX_EXPERTS
            && $ageSeconds < self::SEEDING_TIMEOUT_SECONDS;

        Response::success([
            'seeding'      => $seeding,
            'count'        => $count,
            'max'          => self::MAX_EXPERTS,
            'age_seconds'  => $ageSeconds,
            'blocked'      => $blocked,
            'webapp_id'    => $wid,
        ]);
    }

    /**
     * Webapp-ID aufloesen wie FakeMemberBulkExpertController v2.3:
     *   1. ?webapp_id= Override
     *   2. users.active_webapp_id (Switcher)
     *   3. $GLOBALS['webapp_id'] (Subdomain)
     *   4. Erste aktive Webapp des Tenants
     */
    private function resolveWebappId(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return 0;
        $uid = (int)($u->sub ?? 0);
        if ($uid <= 0) return 0;
        $sa = ($u->role ?? '') === 'superadmin';

        $override = !empty($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if (!$override) {
            $r = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
            if ($r && $r->active_webapp_id) $override = (int)$r->active_webapp_id;
        }
        if (!$override) {
            $override = (int)($GLOBALS['webapp_id'] ?? 0);
        }

        if ($override) {
            $w = $sa
                ? $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$override])
                : $this->db->queryOne("SELECT w.id FROM webapps w JOIN tenants t ON t.id=w.tenant_id WHERE w.id=? AND t.owner_user_id=? AND w.status='active'", [$override, $uid]);
            if ($w) return (int)$w->id;
        }

        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1",
            [$uid]
        );
        return $w ? (int)$w->id : 0;
    }
}

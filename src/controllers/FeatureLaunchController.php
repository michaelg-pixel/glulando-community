<?php
/**
 * glulando.de - Feature Launch Controller v1.1
 *
 * v1.1: + backfill() - Nachholen vergangener Launches fuer eine einzelne
 *         SuperAdmin-WebApp (tenant_id=1). Nur erlaubt fuer SA-Webapps.
 *
 * Typ-C Toggle: Launch-Rollout per Cohort.
 *
 *  - GET  /superadmin/features/launches              : Launches + Statistiken
 *  - POST /superadmin/features/launch                : Cohort ausrollen
 *  - GET  /superadmin/features/launch/{cohort}       : Preview vor Rollout
 *  - POST /superadmin/features/webapp/{id}/backfill  : v1.1 - Vergangene Launches nachholen
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class FeatureLaunchController
{
    private Database $db;
    private FeatureService $svc;

    /** tenant_id von Michael - nur dessen Webapps duerfen Backfill */
    private const SUPERADMIN_TENANT_ID = 1;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new FeatureService();
    }

    /**
     * GET /superadmin/features/launches
     * Liefert alle Launch-Cohorts mit Statistiken (geplant, gelauncht, Kaeufer).
     */
    public function index(array $params = []): void
    {
        $cohorts = $this->db->query(
            "SELECT launch_cohort,
                    MIN(available_from) AS launch_date,
                    COUNT(*) AS feature_count,
                    SUM(CASE WHEN digistore_product_id IS NOT NULL THEN 1 ELSE 0 END) AS with_product,
                    SUM(CASE WHEN price_eur IS NOT NULL THEN 1 ELSE 0 END) AS with_price
             FROM platform_features
             WHERE launch_cohort IS NOT NULL AND is_meta = 0
             GROUP BY launch_cohort
             ORDER BY launch_date ASC"
        );

        foreach ($cohorts as $c) {
            $c->is_past = ($c->launch_date && $c->launch_date < date('Y-m-d'));
            $c->is_today = ($c->launch_date === date('Y-m-d'));
            $c->days_until = $c->launch_date
                ? (int)((strtotime($c->launch_date) - time()) / 86400)
                : null;
            $c->ready = ((int)$c->with_product === (int)$c->feature_count)
                     && ((int)$c->with_price === (int)$c->feature_count);
        }

        Response::success(['cohorts' => $cohorts]);
    }

    /**
     * GET /superadmin/features/launch/{cohort}
     * Preview vor Rollout: Wer bekommt was?
     */
    public function preview(array $params = []): void
    {
        $cohort = $params['cohort'] ?? '';
        if (empty($cohort)) { Response::error('cohort fehlt', 422); return; }

        $features = $this->db->query(
            "SELECT feature_key, label, icon, digistore_product_id, price_eur,
                    available_from
             FROM platform_features
             WHERE launch_cohort = ? AND is_meta = 0
             ORDER BY sort_order",
            [$cohort]
        );
        if (empty($features)) {
            Response::error('Keine Features in dieser Cohort', 404); return;
        }

        $keys = array_map(fn($f) => $f->feature_key, $features);
        $placeholders = implode(',', array_fill(0, count($keys), '?'));

        $buyers = $this->db->query(
            "SELECT DISTINCT fp.tenant_id, fp.feature_key, t.name
             FROM feature_purchases fp
             JOIN tenants t ON t.id = fp.tenant_id
             WHERE fp.feature_key IN ({$placeholders}) AND fp.status = 'paid'",
            $keys
        );

        $lifetimers = $this->db->query(
            "SELECT id, name, subdomain FROM tenants
             WHERE lifetime_upgrades = 1 AND status = 'active'"
        );

        $totalActive = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS n FROM tenants WHERE status = 'active'"
        )->n ?? 0);

        // v1.1 - Auch SuperAdmin-Webapps in Preview zeigen
        $saWebapps = $this->db->query(
            "SELECT id, name, subdomain FROM webapps
             WHERE tenant_id = ? AND status = 'active'",
            [self::SUPERADMIN_TENANT_ID]
        );

        Response::success([
            'cohort' => $cohort,
            'features' => $features,
            'buyers_count' => count($buyers),
            'buyers' => $buyers,
            'lifetime_count' => count($lifetimers),
            'lifetime_tenants' => $lifetimers,
            'superadmin_count' => count($saWebapps),
            'superadmin_webapps' => $saWebapps,
            'total_active_tenants' => $totalActive,
            'pending_non_buyers' => $totalActive - count($lifetimers) - count($buyers),
        ]);
    }

    /**
     * POST /superadmin/features/launch
     * Body: { launch_cohort, dry_run?: bool }
     *
     * Fuehrt den Launch-Rollout fuer die Cohort durch.
     * dry_run=true simuliert nur und gibt Statistik zurueck.
     */
    public function launch(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $cohort = $data['launch_cohort'] ?? '';
        $dryRun = (bool)($data['dry_run'] ?? false);
        $actorId = $GLOBALS['auth_user']->sub ?? 0;

        if (empty($cohort)) { Response::error('launch_cohort fehlt', 422); return; }

        if ($dryRun) {
            $previewStats = $this->svc->rolloutLaunch($cohort, $actorId);
            $previewStats['dry_run'] = true;
            Response::success($previewStats);
            return;
        }

        $stats = $this->svc->rolloutLaunch($cohort, $actorId);
        $this->logAudit('launch_rollout', 'cohort', 0, $stats);

        $this->sendAdminNotifications($cohort, $stats);

        Response::success($stats);
    }

    /**
     * v1.1 - POST /superadmin/features/webapp/{id}/backfill
     *
     * Holt fuer eine SuperAdmin-WebApp alle bereits gelaunchten Features nach.
     * Wichtig: Erlaubt NUR fuer Webapps mit tenant_id=1 (Sicherheits-Check).
     * Fuer Kunden-Webapps wuerde das die Bezahlschranke umgehen.
     */
    public function backfill(array $params = []): void
    {
        $webappId = (int)($params['id'] ?? 0);
        $actorId  = $GLOBALS['auth_user']->sub ?? 0;

        if ($webappId <= 0) {
            Response::error('webapp_id fehlt', 422);
            return;
        }

        $wa = $this->db->queryOne(
            "SELECT id, tenant_id, name, status
             FROM webapps WHERE id = ? LIMIT 1",
            [$webappId]
        );
        if (!$wa) {
            Response::error('WebApp nicht gefunden', 404);
            return;
        }
        if ((int)$wa->tenant_id !== self::SUPERADMIN_TENANT_ID) {
            Response::error('Backfill ist nur fuer SuperAdmin-Webapps erlaubt.', 403);
            return;
        }

        $stats = $this->svc->backfillPastLaunches($webappId, $actorId);
        $this->logAudit('launch_backfill', 'webapp', $webappId, $stats);

        Response::success($stats);
    }

    /**
     * Sendet Benachrichtigungen an betroffene Admins.
     * Kaeufer = Welcome-Push, Lifetime = Welcome-Push.
     */
    private function sendAdminNotifications(string $cohort, array $stats): void
    {
        try {
            $affected = $this->db->query(
                "SELECT DISTINCT t.id, t.name, t.owner_user_id, w.id AS webapp_id
                 FROM tenants t
                 JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
                 WHERE t.status = 'active'
                   AND (t.lifetime_upgrades = 1
                        OR t.id IN (SELECT tenant_id FROM feature_purchases
                                    WHERE feature_key IN
                                      (SELECT feature_key FROM platform_features
                                       WHERE launch_cohort = ?)))",
                [$cohort]
            );

            foreach ($affected as $a) {
                if (!$a->owner_user_id) continue;
                $this->db->insert(
                    "INSERT INTO notifications
                        (user_id, webapp_id, type, title, message, link, created_at)
                     VALUES (?, ?, 'feature_launch', ?, ?, '/admin/home', NOW())",
                    [(int)$a->owner_user_id, (int)$a->webapp_id,
                     'Neue Features freigeschaltet!',
                     "Im Launch {$cohort} sind neue Features fuer dich verfuegbar."]
                );
            }
        } catch (\Throwable $e) {
            error_log("Launch notification failed: " . $e->getMessage());
        }
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id,
                new_value, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$adminId, $action, $type, $id, json_encode($data),
             $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}

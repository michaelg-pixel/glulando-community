<?php
/**
 * glulando.de — Admin Controller
 * SuperAdmin-Verwaltung der Plattform
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/tenants
     * Alle Tenants mit Statistiken
     */
    public function tenants(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        if ($authUser->role !== 'superadmin') {
            Response::error('Nur SuperAdmin', 403);
        }

        $tenants = $this->db->query(
            "SELECT t.*,
                    (SELECT COUNT(*) FROM users u WHERE u.tenant_id = t.id) as user_count,
                    (SELECT COUNT(*) FROM webapps w WHERE w.tenant_id = t.id) as webapp_count,
                    (SELECT name FROM users WHERE id = t.owner_user_id) as owner_name
             FROM tenants t
             ORDER BY t.created_at DESC"
        );

        Response::success($tenants);
    }

    /**
     * GET /api/v1/admin/tenants/{id}
     */
    public function tenant(array $params): void
    {
        $id = (int) $params['id'];

        $tenant = $this->db->queryOne(
            "SELECT t.*,
                    (SELECT name FROM users WHERE id = t.owner_user_id) as owner_name,
                    (SELECT email FROM users WHERE id = t.owner_user_id) as owner_email
             FROM tenants t WHERE t.id = ?",
            [$id]
        );

        if (!$tenant) {
            Response::error('Tenant nicht gefunden', 404);
        }

        $webapps = $this->db->query(
            "SELECT id, name, subdomain, status, billing_plan, created_at
             FROM webapps WHERE tenant_id = ?",
            [$id]
        );

        $users = $this->db->query(
            "SELECT id, name, email, role, access_level, last_login_at, created_at
             FROM users WHERE tenant_id = ?
             ORDER BY created_at DESC LIMIT 50",
            [$id]
        );

        Response::success([
            'tenant'  => $tenant,
            'webapps' => $webapps,
            'users'   => $users,
        ]);
    }

    /**
     * PATCH /api/v1/admin/tenants/{id}
     */
    public function updateTenant(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        if ($authUser->role !== 'superadmin') {
            Response::error('Nur SuperAdmin', 403);
        }

        $id = (int) $params['id'];
        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];

        $updates = [];
        $values = [];

        $allowed = ['name', 'plan', 'plan_billing', 'status', 'primary_color', 'logo_url'];

        foreach ($allowed as $field) {
            if (isset($input[$field])) {
                $updates[] = "$field = ?";
                $values[] = $input[$field];
            }
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen', 422);
        }

        $values[] = $id;

        $this->db->execute(
            "UPDATE tenants SET " . implode(', ', $updates) . " WHERE id = ?",
            $values
        );

        // Audit Log
        $this->db->insert(
            "INSERT INTO audit_log (user_id, action, target_type, target_id, details, created_at)
             VALUES (?, 'tenant_update', 'tenant', ?, ?, NOW())",
            [$authUser->sub, $id, json_encode($input)]
        );

        Response::success(null, 'Tenant aktualisiert');
    }

    /**
     * GET /api/v1/admin/stats
     * Platform-weite Statistiken
     */
    public function platformStats(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        if ($authUser->role !== 'superadmin') {
            Response::error('Nur SuperAdmin', 403);
        }

        $stats = $this->db->queryOne(
            "SELECT 
                (SELECT COUNT(*) FROM tenants) as total_tenants,
                (SELECT COUNT(*) FROM tenants WHERE status = 'active') as active_tenants,
                (SELECT COUNT(*) FROM webapps) as total_webapps,
                (SELECT COUNT(*) FROM users) as total_users,
                (SELECT COUNT(*) FROM users WHERE last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) as active_users_7d,
                (SELECT COUNT(*) FROM chat_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as messages_24h,
                (SELECT COALESCE(SUM(balance), 0) FROM user_credits) as total_credits_balance,
                (SELECT COUNT(*) FROM posts) as total_posts"
        );

        // Revenue (letzte 30 Tage)
        $revenue = $this->db->queryOne(
            "SELECT COALESCE(SUM(ct.amount * 0.09), 0) as revenue_30d
             FROM credit_transactions ct
             WHERE ct.type = 'purchase'
             AND ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );

        Response::success([
            'tenants'    => [
                'total'  => (int) $stats->total_tenants,
                'active' => (int) $stats->active_tenants,
            ],
            'webapps'    => (int) $stats->total_webapps,
            'users'      => [
                'total'      => (int) $stats->total_users,
                'active_7d'  => (int) $stats->active_users_7d,
            ],
            'engagement' => [
                'messages_24h' => (int) $stats->messages_24h,
                'total_posts'  => (int) $stats->total_posts,
            ],
            'credits'    => [
                'total_balance'  => (int) $stats->total_credits_balance,
            ],
            'revenue_30d' => round($revenue->revenue_30d ?? 0, 2),
        ]);
    }
}

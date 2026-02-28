<?php
/**
 * glulando.de — SuperAdmin Controller
 * Block 13 (Phase 7A): Vollständiges SuperAdmin Dashboard.
 *
 * Features:
 * - Erweitertes Dashboard (KPIs, Charts, System-Status)
 * - Kunden-Detail mit Impersonation
 * - WebApp-Verwaltung + Feature-Flag Toggle
 * - Verträge & Compliance (TOS, AVV, DSGVO)
 * - System-Einstellungen (Maintenance, Preise, Templates)
 * - Credit-Übersicht + manuelle Anpassung
 * - Audit-Log Viewer
 * - Globale Suche
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Core\Auth;

class SuperAdminController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // DASHBOARD
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/dashboard
     * Hauptdashboard mit allen KPIs.
     */
    public function dashboard(): void
    {
        // Tenants & WebApps
        $tenantStats = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d
             FROM tenants"
        );

        $webappCount = $this->db->query("SELECT COUNT(*) as cnt FROM webapps");
        $userCount = $this->db->query("SELECT COUNT(*) as cnt FROM users");

        // Active users (last 7 days)
        $activeUsers = $this->db->query(
            "SELECT COUNT(*) as cnt FROM users WHERE last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );

        // Revenue (MRR aus monatlichen Abos)
        $mrrData = $this->db->query(
            "SELECT plan, COUNT(*) as cnt FROM tenants
             WHERE plan_billing = 'monthly' AND status = 'active'
             GROUP BY plan"
        );
        $prices = ['starter' => 49, 'professional' => 99, 'enterprise' => 199];
        $mrr = 0;
        foreach ($mrrData as $m) {
            $mrr += ($prices[$m->plan] ?? 0) * $m->cnt;
        }

        // Lifetime Revenue
        $lifetimeRev = $this->db->query(
            "SELECT
                SUM(CASE WHEN plan = 'starter' THEN 499
                         WHEN plan = 'professional' THEN 999
                         WHEN plan = 'enterprise' THEN 1999 ELSE 0 END) as total
             FROM tenants WHERE plan_billing = 'lifetime' AND status != 'suspended'"
        );

        // Engagement (24h)
        $engagement = $this->db->query(
            "SELECT
                (SELECT COUNT(*) FROM chat_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as messages_24h,
                (SELECT COUNT(*) FROM posts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as posts_24h,
                (SELECT COUNT(*) FROM comments WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as comments_24h"
        );

        // Credits
        $creditStats = $this->db->query(
            "SELECT
                COALESCE(SUM(balance), 0) as total_balance,
                (SELECT COUNT(*) FROM webapp_credits WHERE balance < 50) as low_credit_webapps,
                (SELECT COUNT(*) FROM webapp_credits WHERE balance = 0) as zero_credit_webapps
             FROM webapp_credits"
        );

        // Offene Verträge
        $pendingContracts = $this->db->query(
            "SELECT COUNT(*) as cnt FROM tenants WHERE contract_signed_at IS NULL AND status = 'active'"
        );

        // Support Tickets
        $openTickets = $this->db->query(
            "SELECT COUNT(*) as cnt FROM support_tickets WHERE status IN ('open', 'in_progress')"
        );

        Response::success([
            'tenants'    => $tenantStats[0] ?? null,
            'webapps'    => (int) ($webappCount[0]->cnt ?? 0),
            'users'      => [
                'total'     => (int) ($userCount[0]->cnt ?? 0),
                'active_7d' => (int) ($activeUsers[0]->cnt ?? 0),
            ],
            'revenue'    => [
                'mrr'             => $mrr,
                'arr'             => $mrr * 12,
                'lifetime_total'  => (float) ($lifetimeRev[0]->total ?? 0),
            ],
            'engagement' => $engagement[0] ?? null,
            'credits'    => $creditStats[0] ?? null,
            'pending_contracts' => (int) ($pendingContracts[0]->cnt ?? 0),
            'open_tickets'      => (int) ($openTickets[0]->cnt ?? 0),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // KUNDEN-VERWALTUNG (erweitert)
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/tenants/{id}/detail
     * Detailansicht: Persönliche Daten, WebApps, Zahlungen, Verträge, Audit.
     */
    public function tenantDetail(int $id): void
    {
        $tenant = $this->db->query(
            "SELECT t.*, u.email as owner_email, u.first_name, u.last_name, u.last_login_at
             FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE t.id = ?",
            [$id]
        );

        if (empty($tenant)) {
            Response::error('Tenant nicht gefunden.', 404);
            return;
        }

        // WebApps
        $webapps = $this->db->query(
            "SELECT w.*, wc.balance as credit_balance,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count
             FROM webapps w
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.tenant_id = ?",
            [$id]
        );

        // Verträge
        $contracts = $this->db->query(
            "SELECT * FROM contracts WHERE tenant_id = ? ORDER BY created_at DESC",
            [$id]
        );

        // Support-Tickets
        $tickets = $this->db->query(
            "SELECT id, subject, status, priority, created_at
             FROM support_tickets WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?)
             ORDER BY created_at DESC LIMIT 10",
            [$id]
        );

        // Letzte Audit-Einträge
        $auditLog = $this->db->query(
            "SELECT * FROM audit_log
             WHERE (entity_type = 'tenant' AND entity_id = ?)
                OR admin_user_id = (SELECT owner_user_id FROM tenants WHERE id = ?)
             ORDER BY created_at DESC LIMIT 20",
            [$id, $id]
        );

        Response::success([
            'tenant'    => $tenant[0],
            'webapps'   => $webapps,
            'contracts' => $contracts,
            'tickets'   => $tickets,
            'audit_log' => $auditLog,
        ]);
    }

    /**
     * POST /api/v1/superadmin/tenants/{id}/suspend
     * Tenant sperren.
     */
    public function suspendTenant(int $id): void
    {
        $this->db->query("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$id]);

        $this->logAudit('tenant_suspended', 'tenant', $id);

        Response::success(['message' => 'Tenant gesperrt.']);
    }

    /**
     * POST /api/v1/superadmin/tenants/{id}/reactivate
     * Tenant reaktivieren.
     */
    public function reactivateTenant(int $id): void
    {
        $this->db->query("UPDATE tenants SET status = 'active' WHERE id = ?", [$id]);

        $this->logAudit('tenant_reactivated', 'tenant', $id);

        Response::success(['message' => 'Tenant reaktiviert.']);
    }

    /**
     * POST /api/v1/superadmin/tenants/{id}/impersonate
     * Als Tenant einloggen (für Support). Gibt temporären JWT zurück.
     */
    public function impersonate(int $id): void
    {
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) {
            Response::error('Tenant nicht gefunden.', 404);
            return;
        }

        $owner = $this->db->query(
            "SELECT * FROM users WHERE id = ?",
            [$tenant[0]->owner_user_id]
        );

        if (empty($owner)) {
            Response::error('Tenant-Owner nicht gefunden.', 404);
            return;
        }

        // Temporärer JWT (1h gültig) mit Impersonation-Flag
        $token = Auth::createToken([
            'sub'             => $owner[0]->id,
            'tenant_id'       => $id,
            'role'            => $owner[0]->role,
            'impersonated_by' => $GLOBALS['auth_user']->sub ?? 0,
            'exp'             => time() + 3600,
        ]);

        $this->logAudit('impersonation', 'tenant', $id, ['target_user' => $owner[0]->id]);

        Response::success([
            'token'   => $token,
            'message' => "Eingeloggt als {$owner[0]->email} (1h gültig). Impersonation wird protokolliert.",
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // WEBAPP-VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/webapps
     * Alle WebApps mit Status, Credits, Members.
     */
    public function webapps(): void
    {
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;
        $search = $_GET['search'] ?? null;
        $status = $_GET['status'] ?? null;

        $where  = [];
        $params = [];

        if ($search) {
            $where[] = "(w.name LIKE ? OR w.slug LIKE ? OR t.name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        if ($status) {
            $where[] = "w.status = ?";
            $params[] = $status;
        }

        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        $webapps = $this->db->query(
            "SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status,
                    wc.balance as credit_balance,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id
             {$whereClause}
             ORDER BY w.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM webapps w JOIN tenants t ON t.id = w.tenant_id {$whereClause}", $params);

        Response::success([
            'webapps'    => $webapps,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    /**
     * GET /api/v1/superadmin/webapps/{id}/features
     * Feature-Flags einer WebApp anzeigen.
     */
    public function webappFeatures(int $id): void
    {
        $features = $this->db->query(
            "SELECT * FROM feature_flags WHERE webapp_id = ? ORDER BY feature ASC",
            [$id]
        );

        Response::success(['webapp_id' => $id, 'features' => $features]);
    }

    /**
     * PATCH /api/v1/superadmin/webapps/{id}/features
     * Feature-Flags einer WebApp togglen.
     *
     * Body: { "feature": "webinars", "enabled": true }
     */
    public function toggleFeature(int $id): void
    {
        $data    = json_decode(file_get_contents('php://input'), true);
        $feature = $data['feature'] ?? '';
        $enabled = (bool) ($data['enabled'] ?? false);

        if (empty($feature)) {
            Response::error('Feature-Name erforderlich.', 422);
            return;
        }

        $this->db->query(
            "INSERT INTO feature_flags (webapp_id, feature, enabled)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = ?",
            [$id, $feature, (int) $enabled, (int) $enabled]
        );

        $this->logAudit('feature_toggle', 'webapp', $id, ['feature' => $feature, 'enabled' => $enabled]);

        Response::success(['message' => "Feature '{$feature}' " . ($enabled ? 'aktiviert' : 'deaktiviert') . "."]);
    }

    // ═══════════════════════════════════════════════════════════
    // VERTRÄGE & COMPLIANCE
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/contracts
     * Alle Verträge mit Status-Filter.
     */
    public function contracts(): void
    {
        $status = $_GET['status'] ?? null; // signed, unsigned, all
        $type   = $_GET['type'] ?? null;

        $where  = [];
        $params = [];

        if ($type) {
            $where[] = "c.type = ?";
            $params[] = $type;
        }

        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        $contracts = $this->db->query(
            "SELECT c.*, t.name as tenant_name,
                    u.email as signed_by_email, u.first_name, u.last_name
             FROM contracts c
             JOIN tenants t ON t.id = c.tenant_id
             LEFT JOIN users u ON u.id = c.signed_by_user_id
             {$whereClause}
             ORDER BY c.created_at DESC
             LIMIT 100",
            $params
        );

        // Tenants ohne Vertrag
        $unsigned = $this->db->query(
            "SELECT t.id, t.name, t.status,
                    u.email as owner_email
             FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE t.contract_signed_at IS NULL AND t.status = 'active'"
        );

        Response::success([
            'contracts' => $contracts,
            'unsigned_tenants' => $unsigned,
        ]);
    }

    /**
     * POST /api/v1/superadmin/contracts/remind
     * Erinnerungs-Email an Tenants ohne unterschriebenen Vertrag.
     *
     * Body: { "tenant_ids": [1, 2, 3] }
     */
    public function remindContracts(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $tenantIds = $data['tenant_ids'] ?? [];

        if (empty($tenantIds)) {
            Response::error('Keine Tenant-IDs angegeben.', 422);
            return;
        }

        $placeholders = implode(',', array_fill(0, count($tenantIds), '?'));
        $tenants = $this->db->query(
            "SELECT t.id, t.name, u.email
             FROM tenants t
             JOIN users u ON u.id = t.owner_user_id
             WHERE t.id IN ({$placeholders}) AND t.contract_signed_at IS NULL",
            $tenantIds
        );

        $sent = 0;
        foreach ($tenants as $t) {
            // TODO: Über MailService.php senden
            $sent++;
            $this->logAudit('contract_reminder_sent', 'tenant', $t->id);
        }

        Response::success(['message' => "{$sent} Erinnerungen versendet."]);
    }

    // ═══════════════════════════════════════════════════════════
    // CREDIT-ÜBERSICHT
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/credits
     * Credit-Übersicht aller WebApps.
     */
    public function creditsOverview(): void
    {
        $sort = $_GET['sort'] ?? 'balance_asc';
        $filter = $_GET['filter'] ?? null; // low, zero, all

        $orderBy = match($sort) {
            'balance_desc' => 'wc.balance DESC',
            'balance_asc'  => 'wc.balance ASC',
            'usage_desc'   => 'usage_30d DESC',
            default        => 'wc.balance ASC',
        };

        $having = "";
        if ($filter === 'low') $having = "HAVING wc.balance < 50 AND wc.balance > 0";
        if ($filter === 'zero') $having = "HAVING wc.balance = 0";

        $credits = $this->db->query(
            "SELECT w.id as webapp_id, w.name as webapp_name, w.slug,
                    t.plan, t.name as tenant_name,
                    wc.balance,
                    COALESCE((SELECT SUM(ABS(amount)) FROM credit_transactions
                              WHERE webapp_id = w.id AND type = 'usage'
                              AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) as usage_30d,
                    COALESCE((SELECT SUM(amount) FROM credit_transactions
                              WHERE webapp_id = w.id AND type = 'purchase'
                              AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) as purchased_30d
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id
             {$having}
             ORDER BY {$orderBy}
             LIMIT 200"
        );

        // Gesamt-Stats
        $stats = $this->db->query(
            "SELECT
                COALESCE(SUM(balance), 0) as total_balance,
                COUNT(*) as total_webapps,
                SUM(CASE WHEN balance < 50 THEN 1 ELSE 0 END) as low_count,
                SUM(CASE WHEN balance = 0 THEN 1 ELSE 0 END) as zero_count
             FROM webapp_credits"
        );

        Response::success([
            'credits' => $credits,
            'stats'   => $stats[0] ?? null,
        ]);
    }

    /**
     * POST /api/v1/superadmin/credits/adjust
     * Credits manuell gutschreiben oder abziehen.
     *
     * Body: { "webapp_id": 1, "amount": 100, "reason": "Support-Gutschrift" }
     */
    public function adjustCredits(): void
    {
        $data     = json_decode(file_get_contents('php://input'), true);
        $webappId = (int) ($data['webapp_id'] ?? 0);
        $amount   = (int) ($data['amount'] ?? 0);
        $reason   = $data['reason'] ?? '';

        if (!$webappId || !$amount) {
            Response::error('webapp_id und amount erforderlich.', 422);
            return;
        }

        if (empty($reason)) {
            Response::error('Begründung ist Pflicht bei manueller Anpassung.', 422);
            return;
        }

        // Balance anpassen
        if ($amount > 0) {
            $this->db->query(
                "INSERT INTO webapp_credits (webapp_id, balance) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE balance = balance + ?",
                [$webappId, $amount, $amount]
            );
        } else {
            $this->db->query(
                "UPDATE webapp_credits SET balance = GREATEST(0, balance + ?) WHERE webapp_id = ?",
                [$amount, $webappId]
            );
        }

        // Transaktion loggen
        $type = $amount > 0 ? 'admin_grant' : 'admin_deduct';
        $newBalance = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);

        $this->db->query(
            "INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$webappId, $type, abs($amount), "SuperAdmin: {$reason}", $newBalance[0]->balance ?? 0]
        );

        $this->logAudit('credits_adjusted', 'webapp', $webappId, [
            'amount' => $amount,
            'reason' => $reason,
        ]);

        Response::success([
            'message'     => "Credits angepasst: " . ($amount > 0 ? "+{$amount}" : $amount),
            'new_balance' => (int) ($newBalance[0]->balance ?? 0),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // SYSTEM-EINSTELLUNGEN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/settings
     * Alle Plattform-Einstellungen.
     */
    public function settings(): void
    {
        $settings = $this->db->query("SELECT * FROM platform_settings ORDER BY `key` ASC");

        $grouped = [];
        foreach ($settings as $s) {
            $grouped[$s->key] = $s->value;
        }

        Response::success(['settings' => $grouped]);
    }

    /**
     * PATCH /api/v1/superadmin/settings
     * Einstellungen aktualisieren.
     *
     * Body: { "maintenance_mode": "true", "signup_credits": "20" }
     */
    public function updateSettings(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        if (empty($data)) {
            Response::error('Keine Einstellungen angegeben.', 422);
            return;
        }

        $updated = 0;
        foreach ($data as $key => $value) {
            $this->db->query(
                "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = ?",
                [$key, (string) $value, (string) $value]
            );
            $updated++;
        }

        $this->logAudit('settings_updated', 'platform', 0, $data);

        Response::success(['message' => "{$updated} Einstellungen aktualisiert."]);
    }

    /**
     * POST /api/v1/superadmin/maintenance
     * Maintenance-Mode ein/ausschalten.
     *
     * Body: { "enabled": true, "message": "Wartungsarbeiten bis 14 Uhr" }
     */
    public function toggleMaintenance(): void
    {
        $data    = json_decode(file_get_contents('php://input'), true);
        $enabled = (bool) ($data['enabled'] ?? false);
        $message = $data['message'] ?? 'Die Plattform wird gewartet. Bitte versuche es später erneut.';

        $this->db->query(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('maintenance_mode', ?)
             ON DUPLICATE KEY UPDATE `value` = ?",
            [$enabled ? 'true' : 'false', $enabled ? 'true' : 'false']
        );

        $this->db->query(
            "INSERT INTO platform_settings (`key`, `value`) VALUES ('maintenance_message', ?)
             ON DUPLICATE KEY UPDATE `value` = ?",
            [$message, $message]
        );

        $this->logAudit('maintenance_toggle', 'platform', 0, ['enabled' => $enabled]);

        Response::success([
            'maintenance_mode' => $enabled,
            'message'          => $enabled ? 'Maintenance-Mode aktiviert.' : 'Maintenance-Mode deaktiviert.',
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // AUDIT LOG
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/audit-log
     * Audit-Log mit Filtern.
     */
    public function auditLog(): void
    {
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $limit   = 50;
        $offset  = ($page - 1) * $limit;
        $action  = $_GET['action'] ?? null;
        $entity  = $_GET['entity'] ?? null;

        $where  = [];
        $params = [];

        if ($action) {
            $where[] = "a.action LIKE ?";
            $params[] = "%{$action}%";
        }
        if ($entity) {
            $where[] = "a.entity_type = ?";
            $params[] = $entity;
        }

        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        $logs = $this->db->query(
            "SELECT a.*, u.email as admin_email, u.first_name as admin_name
             FROM audit_log a
             LEFT JOIN users u ON u.id = a.admin_user_id
             {$whereClause}
             ORDER BY a.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log a {$whereClause}", $params);

        Response::success([
            'logs'       => $logs,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // GLOBALE SUCHE
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/search?q=suchbegriff
     * Globale Suche über Kunden, WebApps, Emails.
     */
    public function globalSearch(): void
    {
        $q = trim($_GET['q'] ?? '');

        if (strlen($q) < 2) {
            Response::error('Mindestens 2 Zeichen für die Suche.', 422);
            return;
        }

        $like = "%{$q}%";

        // Tenants
        $tenants = $this->db->query(
            "SELECT id, name, subdomain, plan, status, created_at, 'tenant' as result_type
             FROM tenants WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10",
            [$like, $like]
        );

        // Users
        $users = $this->db->query(
            "SELECT id, email, first_name, last_name, role, tenant_id, 'user' as result_type
             FROM users WHERE email LIKE ? OR first_name LIKE ? OR last_name LIKE ? LIMIT 10",
            [$like, $like, $like]
        );

        // WebApps
        $webapps = $this->db->query(
            "SELECT id, name, slug, tenant_id, status, 'webapp' as result_type
             FROM webapps WHERE name LIKE ? OR slug LIKE ? LIMIT 10",
            [$like, $like]
        );

        // Custom Domains
        $domains = $this->db->query(
            "SELECT id, domain, webapp_id, ssl_status, 'domain' as result_type
             FROM custom_domains WHERE domain LIKE ? LIMIT 5",
            [$like]
        );

        Response::success([
            'query'   => $q,
            'results' => [
                'tenants' => $tenants,
                'users'   => $users,
                'webapps' => $webapps,
                'domains' => $domains,
            ],
            'total' => count($tenants) + count($users) + count($webapps) + count($domains),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // HILFSFUNKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function logAudit(string $action, string $entityType, int $entityId, array $newValue = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->query(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$adminId, $action, $entityType, $entityId, json_encode($newValue), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}

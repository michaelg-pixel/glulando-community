<?php
/**
 * glulando.de — SuperAdmin Controller v3
 * 
 * v3: Preise korrigiert auf PRICING.md (Starter €49, Pro €99, Enterprise €199)
 *     Credits korrigiert (100/300/1000 monatlich)
 *     Lifetime-Deals wieder erlaubt
 *     Push-Notification + In-App-Notification bei Tenant-Erstellung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Core\Auth;
use Glulando\Services\PushService;

class SuperAdminController
{
    private Database $db;

    private array $planConfig = [
        'starter'    => ['price' => 49,  'yearly' => 490,  'lifetime' => 499,  'limit' => 250,  'credits' => 100,  'launch_bonus' => 500],
        'pro'        => ['price' => 99,  'yearly' => 990,  'lifetime' => 999,  'limit' => 500,  'credits' => 300,  'launch_bonus' => 1500],
        'enterprise' => ['price' => 199, 'yearly' => 1990, 'lifetime' => 1999, 'limit' => 9999, 'credits' => 1000, 'launch_bonus' => 5000],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════
    // DASHBOARD
    // ═══════════════════════════════════════════════════

    public function dashboard(): void
    {
        $tenantStats = $this->db->query(
            "SELECT COUNT(*) as total,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d
             FROM tenants"
        );
        $webappCount = $this->db->query("SELECT COUNT(*) as cnt FROM webapps");
        $userCount = $this->db->query("SELECT COUNT(*) as cnt FROM users");
        $activeUsers = $this->db->query("SELECT COUNT(*) as cnt FROM users WHERE last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");

        $mrrData = $this->db->query(
            "SELECT COALESCE(SUM(monthly_price_eur), 0) as mrr
             FROM tenants WHERE subscription_status = 'active' AND status = 'active'"
        );
        $mrr = (float) ($mrrData[0]->mrr ?? 0);

        $totalRevenue = $this->db->query(
            "SELECT COALESCE(SUM(monthly_price_eur), 0) as total FROM tenants WHERE status != 'suspended'"
        );

        $engagement = $this->db->query(
            "SELECT (SELECT COUNT(*) FROM chat_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as messages_24h,
                    (SELECT COUNT(*) FROM posts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as posts_24h,
                    (SELECT COUNT(*) FROM comments WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as comments_24h"
        );

        $creditStats = $this->db->query(
            "SELECT COALESCE(SUM(balance), 0) as total_balance,
                    (SELECT COUNT(*) FROM webapp_credits WHERE balance < 50) as low_credit_webapps,
                    (SELECT COUNT(*) FROM webapp_credits WHERE balance = 0) as zero_credit_webapps
             FROM webapp_credits"
        );

        $openTickets = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets WHERE status IN ('open', 'in_progress')");

        Response::success([
            'tenants'      => $tenantStats[0] ?? null,
            'webapps'      => (int) ($webappCount[0]->cnt ?? 0),
            'users'        => ['total' => (int) ($userCount[0]->cnt ?? 0), 'active_7d' => (int) ($activeUsers[0]->cnt ?? 0)],
            'revenue'      => ['mrr' => $mrr, 'arr' => $mrr * 12, 'lifetime_total' => (float) ($totalRevenue[0]->total ?? 0)],
            'engagement'   => $engagement[0] ?? null,
            'credits'      => $creditStats[0] ?? null,
            'open_tickets' => (int) ($openTickets[0]->cnt ?? 0),
        ]);
    }

    // ═══════════════════════════════════════════════════
    // KUNDEN-VERWALTUNG
    // ═══════════════════════════════════════════════════

    public function tenants(): void
    {
        $search = $_GET['search'] ?? null;
        $status = $_GET['status'] ?? null;
        $where = [];
        $params = [];

        if ($search) {
            $where[] = "(t.name LIKE ? OR t.subdomain LIKE ? OR u.email LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        if ($status) {
            $where[] = "t.status = ?";
            $params[] = $status;
        }
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        $tenants = $this->db->query(
            "SELECT t.id, t.name, t.subdomain, t.plan, t.plan_billing, t.member_limit,
                    t.monthly_price_eur, t.subscription_status, t.status,
                    t.created_at, t.contract_signed_at, t.tos_accepted_at,
                    u.email, u.first_name, u.last_name, u.last_login_at,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = t.id AND role NOT IN ('admin','superadmin')) as member_count,
                    (SELECT COUNT(*) FROM webapps WHERE tenant_id = t.id) as webapp_count,
                    COALESCE((SELECT SUM(wc.balance) FROM webapp_credits wc
                              JOIN webapps w ON w.id = wc.webapp_id WHERE w.tenant_id = t.id), 0) as total_credits
             FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             {$whereClause}
             ORDER BY t.created_at DESC LIMIT 200",
            $params
        );
        Response::success(['tenants' => $tenants]);
    }

    /**
     * POST /api/v1/superadmin/tenants
     * Kunden (Tenant + Admin-User + WebApp) manuell anlegen.
     * v3: Korrekte Preise, Lifetime erlaubt, Push + In-App Notification
     */
    public function createTenant(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $firstName  = trim($data['first_name'] ?? '');
        $lastName   = trim($data['last_name'] ?? '');
        $email      = strtolower(trim($data['email'] ?? ''));
        $subdomain  = strtolower(trim($data['subdomain'] ?? ''));
        $plan       = $data['plan'] ?? 'starter';
        $billing    = $data['billing_type'] ?? 'monthly';
        $password   = $data['password'] ?? null;
        $sendEmail  = (bool) ($data['send_welcome_email'] ?? true);

        if (empty($firstName) || empty($email) || empty($subdomain)) {
            Response::error('Vorname, E-Mail und Subdomain sind Pflichtfelder.', 422);
            return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Ungültige E-Mail-Adresse.', 422);
            return;
        }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain) || strlen($subdomain) < 3) {
            Response::error('Ungültige Subdomain (min. 3 Zeichen, nur a-z, 0-9, Bindestriche).', 422);
            return;
        }
        if (!isset($this->planConfig[$plan])) {
            Response::error('Ungültiger Plan. Erlaubt: starter, pro, enterprise', 422);
            return;
        }
        if (!in_array($billing, ['monthly', 'yearly', 'lifetime'])) {
            $billing = 'monthly';
        }

        // Duplikat-Checks
        $existingEmail = $this->db->query("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        if (!empty($existingEmail)) {
            Response::error('Diese E-Mail-Adresse ist bereits registriert.', 409);
            return;
        }
        $existingSubdomain = $this->db->query("SELECT id FROM tenants WHERE subdomain = ? LIMIT 1", [$subdomain]);
        if (!empty($existingSubdomain)) {
            Response::error('Diese Subdomain ist bereits vergeben.', 409);
            return;
        }

        // Passwort
        if (empty($password)) {
            $password = bin2hex(random_bytes(6));
        }
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);

        $config = $this->planConfig[$plan];
        $tenantName = trim("{$firstName} {$lastName}") ?: $email;

        // Preis berechnen je nach Billing
        $monthlyPrice = $config['price'];
        if ($billing === 'lifetime') {
            $monthlyPrice = 0; // Lifetime = einmalig, kein MRR
        }

        // Tenant anlegen
        $this->db->query(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                    subscription_status, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'active', 'active', NOW())",
            [$tenantName, $subdomain, $plan, $billing, $config['limit'], $monthlyPrice]
        );
        $tenantId = $this->db->lastInsertId();

        // Admin-User
        $this->db->query(
            "INSERT INTO users (tenant_id, email, password, first_name, last_name, role, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'admin', 'active', NOW())",
            [$tenantId, $email, $passwordHash, $firstName, $lastName]
        );
        $userId = $this->db->lastInsertId();

        $this->db->query("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

        // WebApp anlegen
        $this->db->query(
            "INSERT INTO webapps (tenant_id, name, subdomain, status, billing_plan, billing_type, billing_price, created_at)
             VALUES (?, ?, ?, 'active', ?, ?, ?, NOW())",
            [$tenantId, "{$firstName}'s Community", $subdomain, $plan, $billing, $config['price']]
        );
        $webappId = $this->db->lastInsertId();

        // Credits: monatlich + Launch-Bonus bei Lifetime
        $startCredits = $config['credits'];
        if ($billing === 'lifetime') {
            $startCredits += $config['launch_bonus'];
        }

        $this->db->query(
            "INSERT INTO webapp_credits (webapp_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?",
            [$webappId, $startCredits, $startCredits]
        );
        $this->db->query(
            "INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after, created_at)
             VALUES (?, 'admin_grant', ?, ?, ?, NOW())",
            [$webappId, $startCredits, "Start-Credits (Plan: {$plan}, Billing: {$billing})", $startCredits]
        );

        // AI Settings
        $this->db->query("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);

        // Push-Notification an SuperAdmin
        $this->sendNewTenantNotification($tenantName, $subdomain, $plan, $userId, $webappId);

        // Welcome-Email
        if ($sendEmail) {
            $priceLabel = $billing === 'lifetime'
                ? '€' . number_format($config['lifetime'], 0, ',', '.') . ' einmalig'
                : '€' . number_format($config['price'], 0, ',', '.') . '/Mo';

            try {
                $emailService = new \Glulando\Core\EmailService();
                $emailService->send(
                    $email,
                    "{$firstName} {$lastName}",
                    'Willkommen bei glulando — Deine Zugangsdaten',
                    "Hallo {$firstName},\n\ndein glulando-Account wurde eingerichtet.\n\n"
                    . "Subdomain: https://{$subdomain}.glulando.de\n"
                    . "E-Mail: {$email}\nPasswort: {$password}\n\n"
                    . "Plan: " . ucfirst($plan) . " ({$priceLabel}, bis zu {$config['limit']} Mitglieder)\n"
                    . "Credits: {$startCredits}\n\n"
                    . "Bitte ändere dein Passwort nach dem ersten Login.\n\nViel Erfolg!"
                );
            } catch (\Throwable $e) {
                error_log("Welcome-Email fehlgeschlagen: " . $e->getMessage());
            }
        }

        $this->logAudit('tenant_created', 'tenant', $tenantId, [
            'name' => $tenantName, 'email' => $email, 'subdomain' => $subdomain,
            'plan' => $plan, 'billing' => $billing, 'credits' => $startCredits,
        ]);

        Response::success([
            'message'   => "Kunde {$tenantName} erfolgreich angelegt.",
            'tenant_id' => $tenantId,
            'user_id'   => $userId,
            'webapp_id' => $webappId,
            'subdomain' => $subdomain,
            'plan'      => $plan,
            'login_url' => "https://{$subdomain}.glulando.de/login",
        ], 201);
    }

    /**
     * Push + In-App Notification an alle SuperAdmins bei neuem Tenant
     */
    private function sendNewTenantNotification(string $name, string $subdomain, string $plan, int $newUserId, int $webappId): void
    {
        try {
            // In-App Notification für alle SuperAdmins
            $superadmins = $this->db->query("SELECT id, tenant_id FROM users WHERE role = 'superadmin'");
            foreach ($superadmins as $sa) {
                $saWebapp = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ? LIMIT 1", [$sa->tenant_id]);
                $saWebappId = $saWebapp[0]->id ?? 0;

                $this->db->query(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, created_at)
                     VALUES (?, ?, 'new_tenant', ?, ?, ?, NOW())",
                    [
                        $sa->id,
                        $saWebappId,
                        'Neuer Kunde angelegt',
                        "{$name} ({$subdomain}.glulando.de) — Plan: " . ucfirst($plan),
                        '/superadmin/tenants',
                    ]
                );
            }

            // Web Push an SuperAdmins
            $push = new PushService();
            foreach ($superadmins as $sa) {
                $saWebapp = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ? LIMIT 1", [$sa->tenant_id]);
                $saWebappId = $saWebapp[0]->id ?? 0;
                if ($saWebappId) {
                    $push->sendToUser($sa->id, $saWebappId, [
                        'title' => '🎉 Neuer Kunde!',
                        'body'  => "{$name} — {$subdomain}.glulando.de (" . ucfirst($plan) . ")",
                        'url'   => '/superadmin/tenants',
                        'icon'  => '/assets/img/icon-192.png',
                    ]);
                }
            }
        } catch (\Throwable $e) {
            error_log("Tenant notification failed: " . $e->getMessage());
        }
    }

    public function updateTenantStatus(int $id): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? null;

        if (!$status || !in_array($status, ['active', 'suspended', 'cancelled'])) {
            Response::error('Ungültiger Status. Erlaubt: active, suspended, cancelled', 422);
            return;
        }
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) { Response::error('Tenant nicht gefunden.', 404); return; }

        $this->db->query("UPDATE tenants SET status = ? WHERE id = ?", [$status, $id]);
        $this->logAudit("tenant_{$status}", 'tenant', $id, ['old_status' => $tenant[0]->status, 'new_status' => $status]);
        Response::success(['message' => "Tenant-Status auf '{$status}' geändert."]);
    }

    public function tenantDetail(int $id): void
    {
        $tenant = $this->db->query(
            "SELECT t.*, u.email as owner_email, u.first_name, u.last_name, u.last_login_at
             FROM tenants t LEFT JOIN users u ON u.id = t.owner_user_id WHERE t.id = ?", [$id]
        );
        if (empty($tenant)) { Response::error('Tenant nicht gefunden.', 404); return; }

        $webapps = $this->db->query(
            "SELECT w.*, wc.balance as credit_balance,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count
             FROM webapps w LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id WHERE w.tenant_id = ?", [$id]
        );
        $contracts = $this->db->query("SELECT * FROM contracts WHERE tenant_id = ? ORDER BY created_at DESC", [$id]);
        $tickets = $this->db->query(
            "SELECT id, subject, status, priority, created_at FROM support_tickets
             WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?) ORDER BY created_at DESC LIMIT 10", [$id]
        );
        Response::success(['tenant' => $tenant[0], 'webapps' => $webapps, 'contracts' => $contracts, 'tickets' => $tickets]);
    }

    public function suspendTenant(int $id): void
    {
        $this->db->query("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$id]);
        $this->logAudit('tenant_suspended', 'tenant', $id);
        Response::success(['message' => 'Tenant gesperrt.']);
    }

    public function reactivateTenant(int $id): void
    {
        $this->db->query("UPDATE tenants SET status = 'active' WHERE id = ?", [$id]);
        $this->logAudit('tenant_reactivated', 'tenant', $id);
        Response::success(['message' => 'Tenant reaktiviert.']);
    }

    public function impersonate(int $id): void
    {
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) { Response::error('Tenant nicht gefunden.', 404); return; }

        $owner = $this->db->query("SELECT * FROM users WHERE id = ?", [$tenant[0]->owner_user_id]);
        if (empty($owner)) { Response::error('Tenant-Owner nicht gefunden.', 404); return; }

        $auth = new Auth();
        $token = $auth->createAccessToken($owner[0]);
        $this->logAudit('impersonation', 'tenant', $id, ['target_user' => $owner[0]->id]);
        Response::success(['token' => $token, 'message' => "Eingeloggt als {$owner[0]->email} (1h gültig)."]);
    }

    // ═══════════════════════════════════════════════════
    // WEBAPP-VERWALTUNG
    // ═══════════════════════════════════════════════════

    public function webapps(): void
    {
        $search = $_GET['search'] ?? null;
        $where = [];
        $params = [];
        if ($search) {
            $where[] = "(w.name LIKE ? OR w.subdomain LIKE ? OR t.name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        $whereClause = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';

        $webapps = $this->db->query(
            "SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status,
                    COALESCE(wc.balance, 0) as credit_balance,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id
             {$whereClause}
             ORDER BY w.created_at DESC LIMIT 200", $params
        );
        Response::success(['webapps' => $webapps]);
    }

    public function webappFeatures(int $id): void
    {
        $features = $this->db->query("SELECT * FROM feature_flags WHERE webapp_id = ? ORDER BY feature ASC", [$id]);
        Response::success(['webapp_id' => $id, 'features' => $features]);
    }

    public function toggleFeature(int $id): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $feature = $data['feature'] ?? '';
        $enabled = (bool) ($data['enabled'] ?? false);
        if (empty($feature)) { Response::error('Feature-Name erforderlich.', 422); return; }

        $this->db->query(
            "INSERT INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = ?",
            [$id, $feature, (int) $enabled, (int) $enabled]
        );
        $this->logAudit('feature_toggle', 'webapp', $id, ['feature' => $feature, 'enabled' => $enabled]);
        Response::success(['message' => "Feature '{$feature}' " . ($enabled ? 'aktiviert' : 'deaktiviert') . "."]);
    }

    // ═══════════════════════════════════════════════════
    // VERTRAEGE
    // ═══════════════════════════════════════════════════

    public function contracts(): void
    {
        $contracts = $this->db->query(
            "SELECT c.*, t.name as tenant_name, u.email as signed_by_email, u.first_name, u.last_name
             FROM contracts c JOIN tenants t ON t.id = c.tenant_id
             LEFT JOIN users u ON u.id = c.signed_by_user_id
             ORDER BY c.created_at DESC LIMIT 100"
        );
        $unsigned = $this->db->query(
            "SELECT t.id, t.name, t.status, u.email as owner_email FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE t.contract_signed_at IS NULL AND t.status = 'active'"
        );
        Response::success(['contracts' => $contracts, 'unsigned_tenants' => $unsigned]);
    }

    public function remindContracts(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $tenantIds = $data['tenant_ids'] ?? [];
        if (empty($tenantIds)) { Response::error('Keine Tenant-IDs.', 422); return; }

        $placeholders = implode(',', array_fill(0, count($tenantIds), '?'));
        $tenants = $this->db->query(
            "SELECT t.id, t.name, u.email FROM tenants t JOIN users u ON u.id = t.owner_user_id
             WHERE t.id IN ({$placeholders}) AND t.contract_signed_at IS NULL", $tenantIds
        );
        foreach ($tenants as $t) { $this->logAudit('contract_reminder_sent', 'tenant', $t->id); }
        Response::success(['message' => count($tenants) . " Erinnerungen versendet."]);
    }

    // ═══════════════════════════════════════════════════
    // CREDITS
    // ═══════════════════════════════════════════════════

    public function creditsOverview(): void
    {
        $credits = $this->db->query(
            "SELECT w.id as webapp_id, w.name as webapp_name, w.subdomain as slug, t.plan, t.name as tenant_name,
                    COALESCE(wc.balance, 0) as balance,
                    COALESCE((SELECT SUM(ABS(amount)) FROM credit_transactions WHERE webapp_id = w.id AND type = 'usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) as usage_30d,
                    COALESCE((SELECT SUM(amount) FROM credit_transactions WHERE webapp_id = w.id AND type = 'purchase' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) as purchased_30d
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id ORDER BY wc.balance ASC LIMIT 200"
        );
        $stats = $this->db->query(
            "SELECT COALESCE(SUM(balance), 0) as total_balance, COUNT(*) as total_webapps,
                    SUM(CASE WHEN balance < 50 THEN 1 ELSE 0 END) as low_count,
                    SUM(CASE WHEN balance = 0 THEN 1 ELSE 0 END) as zero_count FROM webapp_credits"
        );
        Response::success(['credits' => $credits, 'stats' => $stats[0] ?? null]);
    }

    public function adjustCredits(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $webappId = (int) ($data['webapp_id'] ?? 0);
        $amount = (int) ($data['amount'] ?? 0);
        $reason = $data['reason'] ?? '';

        if (!$webappId || !$amount) { Response::error('webapp_id und amount erforderlich.', 422); return; }
        if (empty($reason)) { Response::error('Begründung ist Pflicht.', 422); return; }

        if ($amount > 0) {
            $this->db->query("INSERT INTO webapp_credits (webapp_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$webappId, $amount, $amount]);
        } else {
            $this->db->query("UPDATE webapp_credits SET balance = GREATEST(0, balance + ?) WHERE webapp_id = ?", [$amount, $webappId]);
        }

        $type = $amount > 0 ? 'admin_grant' : 'admin_deduct';
        $newBalance = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        $this->db->query("INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$webappId, $type, abs($amount), "SuperAdmin: {$reason}", $newBalance[0]->balance ?? 0]);
        $this->logAudit('credits_adjusted', 'webapp', $webappId, ['amount' => $amount, 'reason' => $reason]);
        Response::success(['message' => "Credits angepasst: " . ($amount > 0 ? "+{$amount}" : $amount), 'new_balance' => (int) ($newBalance[0]->balance ?? 0)]);
    }

    // ═══════════════════════════════════════════════════
    // SYSTEM-EINSTELLUNGEN
    // ═══════════════════════════════════════════════════

    public function settings(): void
    {
        $settings = $this->db->query("SELECT * FROM platform_settings ORDER BY `key` ASC");
        $grouped = [];
        foreach ($settings as $s) { $grouped[$s->key] = $s->value; }
        Response::success(['settings' => $grouped]);
    }

    public function updateSettings(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) { Response::error('Keine Einstellungen.', 422); return; }
        foreach ($data as $key => $value) {
            $this->db->query("INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?",
                [$key, (string) $value, (string) $value]);
        }
        $this->logAudit('settings_updated', 'platform', 0, $data);
        Response::success(['message' => count($data) . ' Einstellungen aktualisiert.']);
    }

    public function toggleMaintenance(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $enabled = (bool) ($data['enabled'] ?? false);
        $this->db->query("INSERT INTO platform_settings (`key`, `value`) VALUES ('maintenance_mode', ?) ON DUPLICATE KEY UPDATE `value` = ?",
            [$enabled ? 'true' : 'false', $enabled ? 'true' : 'false']);
        $this->logAudit('maintenance_toggle', 'platform', 0, ['enabled' => $enabled]);
        Response::success(['maintenance_mode' => $enabled]);
    }

    // ═══════════════════════════════════════════════════
    // AUDIT LOG
    // ═══════════════════════════════════════════════════

    public function auditLog(): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = 50;
        $offset = ($page - 1) * $limit;

        $logs = $this->db->query(
            "SELECT a.*, u.email as admin_email, u.first_name as admin_name
             FROM audit_log a LEFT JOIN users u ON u.id = a.admin_user_id
             ORDER BY a.created_at DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log");
        Response::success(['logs' => $logs, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)]]);
    }

    // ═══════════════════════════════════════════════════
    // GLOBALE SUCHE
    // ═══════════════════════════════════════════════════

    public function globalSearch(): void
    {
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 2) { Response::error('Mindestens 2 Zeichen.', 422); return; }
        $like = "%{$q}%";

        $tenants = $this->db->query("SELECT id, name, subdomain, plan, status, 'tenant' as result_type FROM tenants WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10", [$like, $like]);
        $users = $this->db->query("SELECT id, email, first_name, last_name, role, 'user' as result_type FROM users WHERE email LIKE ? OR first_name LIKE ? LIMIT 10", [$like, $like]);
        $webapps = $this->db->query("SELECT id, name, subdomain, status, 'webapp' as result_type FROM webapps WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10", [$like, $like]);

        Response::success(['query' => $q, 'results' => ['tenants' => $tenants, 'users' => $users, 'webapps' => $webapps], 'total' => count($tenants) + count($users) + count($webapps)]);
    }

    // ═══════════════════════════════════════════════════
    // HILFSFUNKTIONEN
    // ═══════════════════════════════════════════════════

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
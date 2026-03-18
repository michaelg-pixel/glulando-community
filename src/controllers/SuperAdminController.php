<?php
/**
 * glulando.de — SuperAdmin Controller v4.5
 * 
 * v4.5: + deleteTenant (Soft-Delete), impersonate gibt subdomain zurück
 * v4.4: Fix Welcome-Email — MailService (Mailjet) statt nicht-existenter EmailService
 * v4.3: Fix credit_transactions.type ENUM
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Core\Auth;
use Glulando\Services\PushService;
use Glulando\Services\MailService;

class SuperAdminController
{
    private Database $db;

    private array $tiers = [
        ['min' => 0,    'max' => 100,  'price' => 0],
        ['min' => 101,  'max' => 200,  'price' => 49],
        ['min' => 201,  'max' => 400,  'price' => 99],
        ['min' => 401,  'max' => 700,  'price' => 149],
        ['min' => 701,  'max' => 1000, 'price' => 199],
        ['min' => 1001, 'max' => 99999,'price' => -1],
    ];

    private const DEFAULT_START_CREDITS = 10;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getTier(int $memberCount): array
    {
        foreach ($this->tiers as $tier) {
            if ($memberCount >= $tier['min'] && $memberCount <= $tier['max']) return $tier;
        }
        return $this->tiers[0];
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
            "SELECT COALESCE(SUM(monthly_price_eur), 0) as mrr FROM tenants WHERE subscription_status = 'active' AND status = 'active'"
        );
        $mrr = (float) ($mrrData[0]->mrr ?? 0);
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
            'revenue'      => ['mrr' => $mrr, 'arr' => $mrr * 12],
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
        $where = []; $params = [];
        if ($search) {
            $where[] = "(t.name LIKE ? OR t.subdomain LIKE ? OR u.email LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
        if ($status) { $where[] = "t.status = ?"; $params[] = $status; }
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
             FROM tenants t LEFT JOIN users u ON u.id = t.owner_user_id
             {$whereClause} ORDER BY t.created_at DESC LIMIT 200", $params
        );
        Response::success(['tenants' => $tenants]);
    }

    public function createTenant(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $firstName  = trim($data['first_name'] ?? '');
        $lastName   = trim($data['last_name'] ?? '');
        $email      = strtolower(trim($data['email'] ?? ''));
        $subdomain  = strtolower(trim($data['subdomain'] ?? ''));
        $password   = $data['password'] ?? null;
        $sendEmail  = (bool) ($data['send_welcome_email'] ?? true);
        $startCredits = max(0, min(10000, (int) ($data['start_credits'] ?? self::DEFAULT_START_CREDITS)));

        if (empty($firstName) || empty($email) || empty($subdomain)) {
            Response::error('Vorname, E-Mail und Subdomain sind Pflichtfelder.', 422); return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Ungültige E-Mail-Adresse.', 422); return;
        }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain) || strlen($subdomain) < 3) {
            Response::error('Ungültige Subdomain (min. 3 Zeichen, nur a-z, 0-9, Bindestriche).', 422); return;
        }
        if (!empty($this->db->query("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]))) {
            Response::error('Diese E-Mail ist bereits registriert.', 409); return;
        }
        if (!empty($this->db->query("SELECT id FROM tenants WHERE subdomain = ? LIMIT 1", [$subdomain]))) {
            Response::error('Diese Subdomain ist bereits vergeben.', 409); return;
        }

        if (empty($password)) $password = bin2hex(random_bytes(6));
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        $tenantName = trim("{$firstName} {$lastName}") ?: $email;

        $tenantId = $this->db->insert(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                    subscription_status, status, created_at)
             VALUES (?, ?, 'starter', 'monthly', 100, 0, 'active', 'active', NOW())",
            [$tenantName, $subdomain]
        );
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, first_name, last_name, role, status, created_at)
             VALUES (?, ?, ?, ?, ?, 'admin', 'active', NOW())",
            [$tenantId, $email, $passwordHash, $firstName, $lastName]
        );
        $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);
        $webappId = $this->db->insert(
            "INSERT INTO webapps (tenant_id, name, subdomain, status, billing_plan, billing_type, billing_price, created_at)
             VALUES (?, ?, ?, 'active', 'starter', 'monthly', 0, NOW())",
            [$tenantId, "{$firstName}'s Community", $subdomain]
        );
        if ($startCredits > 0) {
            $this->db->execute("INSERT INTO webapp_credits (webapp_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$webappId, $startCredits, $startCredits]);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after, created_at) VALUES (?, 'admin_adjustment', ?, 'Start-Credits (Willkommen)', ?, NOW())", [$webappId, $startCredits, $startCredits]);
        }
        $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);
        $this->sendNewTenantNotification($tenantName, $subdomain, $userId, $webappId);
        if ($sendEmail) { $this->sendAdminWelcomeEmail($email, $firstName, $lastName, $subdomain, $password, $startCredits); }
        $this->logAudit('tenant_created', 'tenant', $tenantId, ['name' => $tenantName, 'email' => $email, 'subdomain' => $subdomain, 'credits' => $startCredits]);
        Response::success(['message' => "Kunde {$tenantName} angelegt ({$startCredits} Credits).", 'tenant_id' => $tenantId, 'user_id' => $userId, 'webapp_id' => $webappId, 'subdomain' => $subdomain, 'login_url' => "https://{$subdomain}.glulando.de/login"], 201);
    }

    private function sendAdminWelcomeEmail(string $email, string $firstName, string $lastName, string $subdomain, string $password, int $credits): void
    {
        try {
            $mailService = new MailService();
            if (!$mailService->isConfigured()) { error_log("Welcome-Email: Mailjet nicht konfiguriert"); return; }
            $name = trim("{$firstName} {$lastName}");
            $loginUrl = "https://{$subdomain}.glulando.de/login";
            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;'>"
                . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#1E40AF;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr>"
                . "<tr><td style='padding:32px 24px;'>"
                . "<h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>Willkommen bei glulando!</h1>"
                . "<div style='font-size:15px;line-height:1.6;color:#475569;'>"
                . "<p>Hallo {$firstName},</p><p>dein Account wurde eingerichtet:</p>"
                . "<table style='background:#f8fafc;border-radius:6px;width:100%;margin:16px 0;border-collapse:collapse;'>"
                . "<tr><td style='padding:8px 12px;font-size:14px;color:#64748b;'>Community</td><td style='padding:8px 12px;font-size:14px;font-weight:600;color:#1e293b;'><a href='{$loginUrl}' style='color:#1E40AF;'>{$subdomain}.glulando.de</a></td></tr>"
                . "<tr><td style='padding:8px 12px;font-size:14px;color:#64748b;'>E-Mail</td><td style='padding:8px 12px;font-size:14px;font-weight:600;color:#1e293b;'>{$email}</td></tr>"
                . "<tr><td style='padding:8px 12px;font-size:14px;color:#64748b;'>Passwort</td><td style='padding:8px 12px;font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$password}</td></tr>"
                . "<tr><td style='padding:8px 12px;font-size:14px;color:#64748b;'>Credits</td><td style='padding:8px 12px;font-size:14px;font-weight:600;color:#1e293b;'>{$credits}</td></tr>"
                . "</table>"
                . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 28px;'><a href='{$loginUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt einloggen</a></td></tr></table>"
                . "<p style='font-size:13px;color:#94a3b8;'>Bitte ändere dein Passwort nach dem ersten Login.</p>"
                . "</div></td></tr>"
                . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>glulando.de</td></tr>"
                . "</table></td></tr></table></body></html>";
            $mailService->send($email, $name, 'Willkommen bei glulando — Deine Zugangsdaten', $html);
        } catch (\Throwable $e) { error_log("Welcome-Email fehlgeschlagen: " . $e->getMessage()); }
    }

    /**
     * DELETE /api/v1/superadmin/tenants/{id} — Tenant komplett löschen
     */
    public function deleteTenant(int $id): void
    {
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $t = $tenant[0];

        // Webapp-IDs für Kaskade
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$id]);
        $wids = array_map(fn($w) => $w->id, $webapps);

        if (!empty($wids)) {
            $ph = implode(',', array_fill(0, count($wids), '?'));
            // Credits + Transaktionen
            $this->db->execute("DELETE FROM webapp_credits WHERE webapp_id IN ({$ph})", $wids);
            $this->db->execute("DELETE FROM credit_transactions WHERE webapp_id IN ({$ph})", $wids);
            // Feature Flags, AI Settings
            $this->db->execute("DELETE FROM feature_flags WHERE webapp_id IN ({$ph})", $wids);
            $this->db->execute("DELETE FROM webapp_ai_settings WHERE webapp_id IN ({$ph})", $wids);
        }

        // User-bezogene Daten
        $this->db->execute("DELETE FROM user_credits WHERE user_id IN (SELECT id FROM users WHERE tenant_id = ?)", [$id]);
        $this->db->execute("DELETE FROM user_intent_profiles WHERE user_id IN (SELECT id FROM users WHERE tenant_id = ?)", [$id]);
        $this->db->execute("DELETE FROM push_subscriptions WHERE user_id IN (SELECT id FROM users WHERE tenant_id = ?)", [$id]);
        $this->db->execute("DELETE FROM notifications WHERE user_id IN (SELECT id FROM users WHERE tenant_id = ?)", [$id]);

        // Hauptdaten
        $this->db->execute("DELETE FROM users WHERE tenant_id = ?", [$id]);
        $this->db->execute("DELETE FROM webapps WHERE tenant_id = ?", [$id]);
        $this->db->execute("DELETE FROM tenants WHERE id = ?", [$id]);

        $this->logAudit('tenant_deleted', 'tenant', $id, ['name' => $t->name, 'subdomain' => $t->subdomain]);
        Response::success(['message' => "Kunde '{$t->name}' gelöscht."]);
    }

    public function impersonate(int $id): void
    {
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $owner = $this->db->query("SELECT * FROM users WHERE id = ?", [$tenant[0]->owner_user_id]);
        if (empty($owner)) { Response::error('Owner nicht gefunden.', 404); return; }
        $auth = new Auth();
        $token = $auth->createAccessToken($owner[0]);
        $this->logAudit('impersonation', 'tenant', $id, ['target' => $owner[0]->id]);
        Response::success([
            'token' => $token,
            'subdomain' => $tenant[0]->subdomain,
            'message' => "Eingeloggt als {$owner[0]->email}.",
        ]);
    }

    public function recalculateTiers(): void
    {
        $tenants = $this->db->query("SELECT t.id, t.monthly_price_eur, t.member_limit, (SELECT COUNT(*) FROM users WHERE tenant_id = t.id AND role NOT IN ('admin','superadmin')) as member_count FROM tenants t WHERE t.status = 'active'");
        $updated = 0;
        foreach ($tenants as $t) {
            $tier = $this->getTier($t->member_count);
            if ($tier['price'] === -1) continue;
            $newPrice = max(0, $tier['price']);
            if ((float) $t->monthly_price_eur !== (float) $newPrice || (int) $t->member_limit !== $tier['max']) {
                $this->db->execute("UPDATE tenants SET monthly_price_eur = ?, member_limit = ? WHERE id = ?", [$newPrice, $tier['max'], $t->id]);
                if ((float) $t->monthly_price_eur !== (float) $newPrice && (float) $t->monthly_price_eur > 0) { $this->notifyTierChange($t->id, $t->monthly_price_eur, $newPrice, $t->member_count); }
                $updated++;
            }
        }
        Response::success(['message' => "{$updated} Tenants aktualisiert.", 'checked' => count($tenants)]);
    }

    private function notifyTierChange(int $tenantId, float $oldPrice, float $newPrice, int $memberCount): void
    {
        try {
            $owner = $this->db->query("SELECT owner_user_id FROM tenants WHERE id = ?", [$tenantId]);
            $userId = $owner[0]->owner_user_id ?? 0; if (!$userId) return;
            $webapp = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ? LIMIT 1", [$tenantId]);
            $webappId = $webapp[0]->id ?? 0;
            $dir = $newPrice > $oldPrice ? '📈 Upgrade' : '📉 Downgrade';
            $msg = "{$dir}: €" . number_format($oldPrice, 0) . " → €" . number_format($newPrice, 0) . "/Mo ({$memberCount} Members).";
            $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, created_at) VALUES (?, ?, 'tier_change', ?, ?, '/admin/plan', NOW())", [$userId, $webappId, 'Preisänderung', $msg]);
            if ($webappId) { (new PushService())->sendToUser($userId, $webappId, ['title' => $dir, 'body' => $msg, 'url' => '/admin/plan', 'icon' => '/assets/img/icon-192.png']); }
        } catch (\Throwable $e) { error_log("Tier notify failed: " . $e->getMessage()); }
    }

    private function sendNewTenantNotification(string $name, string $subdomain, int $newUserId, int $webappId): void
    {
        try {
            $superadmins = $this->db->query("SELECT id, tenant_id FROM users WHERE role = 'superadmin'");
            foreach ($superadmins as $sa) {
                $saWebapp = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ? LIMIT 1", [$sa->tenant_id]);
                $saWid = $saWebapp[0]->id ?? 0;
                $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, created_at) VALUES (?, ?, 'new_tenant', ?, ?, '/superadmin/tenants', NOW())", [$sa->id, $saWid, 'Neuer Kunde', "{$name} ({$subdomain}.glulando.de)"]);
                if ($saWid) { (new PushService())->sendToUser($sa->id, $saWid, ['title' => '🎉 Neuer Kunde!', 'body' => "{$name} — {$subdomain}.glulando.de", 'url' => '/superadmin/tenants', 'icon' => '/assets/img/icon-192.png']); }
            }
        } catch (\Throwable $e) { error_log("Tenant notify failed: " . $e->getMessage()); }
    }

    public function updateTenantStatus(int $id): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? null;
        if (!$status || !in_array($status, ['active', 'suspended', 'cancelled'])) { Response::error('Ungültiger Status.', 422); return; }
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $this->db->execute("UPDATE tenants SET status = ? WHERE id = ?", [$status, $id]);
        $this->logAudit("tenant_{$status}", 'tenant', $id, ['old' => $tenant[0]->status, 'new' => $status]);
        Response::success(['message' => "Status → '{$status}'."]);
    }

    public function tenantDetail(int $id): void
    {
        $tenant = $this->db->query("SELECT t.*, u.email as owner_email, u.first_name, u.last_name, u.last_login_at FROM tenants t LEFT JOIN users u ON u.id = t.owner_user_id WHERE t.id = ?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $webapps = $this->db->query("SELECT w.*, wc.balance as credit_balance, (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count FROM webapps w LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id WHERE w.tenant_id = ?", [$id]);
        $contracts = $this->db->query("SELECT * FROM contracts WHERE tenant_id = ? ORDER BY created_at DESC", [$id]);
        $tickets = $this->db->query("SELECT id, subject, status, priority, created_at FROM support_tickets WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?) ORDER BY created_at DESC LIMIT 10", [$id]);
        Response::success(['tenant' => $tenant[0], 'webapps' => $webapps, 'contracts' => $contracts, 'tickets' => $tickets]);
    }

    public function suspendTenant(int $id): void
    {
        $this->db->execute("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$id]);
        $this->logAudit('tenant_suspended', 'tenant', $id);
        Response::success(['message' => 'Gesperrt.']);
    }

    public function reactivateTenant(int $id): void
    {
        $this->db->execute("UPDATE tenants SET status = 'active' WHERE id = ?", [$id]);
        $this->logAudit('tenant_reactivated', 'tenant', $id);
        Response::success(['message' => 'Reaktiviert.']);
    }

    // ═══════════════════════════════════════════════════
    // WEBAPPS
    // ═══════════════════════════════════════════════════
    public function webapps(): void
    {
        $search = $_GET['search'] ?? null;
        $where = []; $params = [];
        if ($search) { $where[] = "(w.name LIKE ? OR w.subdomain LIKE ? OR t.name LIKE ?)"; $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]); }
        $wc = !empty($where) ? "WHERE " . implode(' AND ', $where) : '';
        $webapps = $this->db->query("SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status, COALESCE(wc.balance, 0) as credit_balance, (SELECT COUNT(*) FROM users WHERE tenant_id = w.tenant_id) as member_count FROM webapps w JOIN tenants t ON t.id = w.tenant_id LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id {$wc} ORDER BY w.created_at DESC LIMIT 200", $params);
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
        $feature = $data['feature'] ?? ''; $enabled = (bool) ($data['enabled'] ?? false);
        if (empty($feature)) { Response::error('Feature-Name fehlt.', 422); return; }
        $this->db->execute("INSERT INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = ?", [$id, $feature, (int) $enabled, (int) $enabled]);
        $this->logAudit('feature_toggle', 'webapp', $id, ['feature' => $feature, 'enabled' => $enabled]);
        Response::success(['message' => "'{$feature}' " . ($enabled ? 'an' : 'aus') . "."]);
    }

    // ═══════════════════════════════════════════════════
    // VERTRAEGE
    // ═══════════════════════════════════════════════════
    public function contracts(): void
    {
        $contracts = $this->db->query("SELECT c.*, t.name as tenant_name, u.email as signed_by_email, u.first_name, u.last_name FROM contracts c JOIN tenants t ON t.id = c.tenant_id LEFT JOIN users u ON u.id = c.signed_by_user_id ORDER BY c.created_at DESC LIMIT 100");
        $unsigned = $this->db->query("SELECT t.id, t.name, t.status, u.email as owner_email FROM tenants t LEFT JOIN users u ON u.id = t.owner_user_id WHERE t.contract_signed_at IS NULL AND t.status = 'active'");
        Response::success(['contracts' => $contracts, 'unsigned_tenants' => $unsigned]);
    }

    public function remindContracts(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $ids = $data['tenant_ids'] ?? [];
        if (empty($ids)) { Response::error('Keine IDs.', 422); return; }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $tenants = $this->db->query("SELECT t.id FROM tenants t WHERE t.id IN ({$ph}) AND t.contract_signed_at IS NULL", $ids);
        foreach ($tenants as $t) { $this->logAudit('contract_reminder', 'tenant', $t->id); }
        Response::success(['message' => count($tenants) . " Erinnerungen."]);
    }

    // ═══════════════════════════════════════════════════
    // CREDITS
    // ═══════════════════════════════════════════════════
    public function creditsOverview(): void
    {
        $credits = $this->db->query("SELECT w.id as webapp_id, w.name as webapp_name, w.subdomain as slug, t.name as tenant_name, COALESCE(wc.balance, 0) as balance, COALESCE((SELECT SUM(ABS(amount)) FROM credit_transactions WHERE webapp_id = w.id AND type = 'usage' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) as usage_30d FROM webapps w JOIN tenants t ON t.id = w.tenant_id LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id ORDER BY wc.balance ASC LIMIT 200");
        $stats = $this->db->query("SELECT COALESCE(SUM(balance), 0) as total_balance, COUNT(*) as total_webapps, SUM(CASE WHEN balance < 50 THEN 1 ELSE 0 END) as low_count, SUM(CASE WHEN balance = 0 THEN 1 ELSE 0 END) as zero_count FROM webapp_credits");
        Response::success(['credits' => $credits, 'stats' => $stats[0] ?? null]);
    }

    public function adjustCredits(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $wid = (int) ($data['webapp_id'] ?? 0); $amount = (int) ($data['amount'] ?? 0); $reason = $data['reason'] ?? '';
        if (!$wid || !$amount) { Response::error('webapp_id + amount nötig.', 422); return; }
        if (empty($reason)) { Response::error('Begründung Pflicht.', 422); return; }
        if ($amount > 0) { $this->db->execute("INSERT INTO webapp_credits (webapp_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?", [$wid, $amount, $amount]); }
        else { $this->db->execute("UPDATE webapp_credits SET balance = GREATEST(0, balance + ?) WHERE webapp_id = ?", [$amount, $wid]); }
        $bal = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after, created_at) VALUES (?, 'admin_adjustment', ?, ?, ?, NOW())", [$wid, abs($amount), "SA: {$reason}", $bal[0]->balance ?? 0]);
        $this->logAudit('credits_adjusted', 'webapp', $wid, ['amount' => $amount, 'reason' => $reason]);
        Response::success(['message' => ($amount > 0 ? "+{$amount}" : $amount) . " Credits", 'new_balance' => (int) ($bal[0]->balance ?? 0)]);
    }

    // ═══════════════════════════════════════════════════
    // EINSTELLUNGEN
    // ═══════════════════════════════════════════════════
    public function settings(): void
    {
        $rows = $this->db->query("SELECT * FROM platform_settings ORDER BY `key` ASC");
        $s = []; foreach ($rows as $r) { $s[$r->key] = $r->value; }
        Response::success(['settings' => $s]);
    }

    public function updateSettings(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) { Response::error('Leer.', 422); return; }
        foreach ($data as $k => $v) { $this->db->execute("INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = ?", [$k, (string)$v, (string)$v]); }
        $this->logAudit('settings_updated', 'platform', 0, $data);
        Response::success(['message' => count($data) . ' Einstellungen gespeichert.']);
    }

    public function toggleMaintenance(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $on = (bool) ($data['enabled'] ?? false);
        $this->db->execute("INSERT INTO platform_settings (`key`, `value`) VALUES ('maintenance_mode', ?) ON DUPLICATE KEY UPDATE `value` = ?", [$on ? 'true' : 'false', $on ? 'true' : 'false']);
        $this->logAudit('maintenance_toggle', 'platform', 0, ['enabled' => $on]);
        Response::success(['maintenance_mode' => $on]);
    }

    // ═══════════════════════════════════════════════════
    // AUDIT + SUCHE
    // ═══════════════════════════════════════════════════
    public function auditLog(): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1)); $limit = 50; $offset = ($page - 1) * $limit;
        $logs = $this->db->query("SELECT a.*, u.email as admin_email, u.first_name as admin_name FROM audit_log a LEFT JOIN users u ON u.id = a.admin_user_id ORDER BY a.created_at DESC LIMIT {$limit} OFFSET {$offset}");
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log");
        Response::success(['logs' => $logs, 'pagination' => ['page' => $page, 'total' => (int) ($total[0]->cnt ?? 0)]]);
    }

    public function globalSearch(): void
    {
        $q = trim($_GET['q'] ?? ''); if (strlen($q) < 2) { Response::error('Min. 2 Zeichen.', 422); return; }
        $like = "%{$q}%";
        $tenants = $this->db->query("SELECT id, name, subdomain, status, 'tenant' as type FROM tenants WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10", [$like, $like]);
        $users = $this->db->query("SELECT id, email, first_name, last_name, role, 'user' as type FROM users WHERE email LIKE ? OR first_name LIKE ? LIMIT 10", [$like, $like]);
        $webapps = $this->db->query("SELECT id, name, subdomain, status, 'webapp' as type FROM webapps WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10", [$like, $like]);
        Response::success(['query' => $q, 'results' => compact('tenants', 'users', 'webapps'), 'total' => count($tenants)+count($users)+count($webapps)]);
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())", [$adminId, $action, $type, $id, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']);
    }
}

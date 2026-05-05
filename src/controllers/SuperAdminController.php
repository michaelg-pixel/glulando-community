<?php
/**
 * glulando.de — SuperAdmin Controller v4.12
 *
 * v4.12: + System-Protection: deleteTenant/updateTenantStatus/suspendTenant
 *        respektieren webapps.is_system_protected (403). tenants() liefert
 *        is_system_protected (max ueber alle Webapps des Tenants).
 * v4.11: addAdditional()
 * v4.10: tenants() Filter ?type=primary|additional|all + counts.
 * v4.9.2: u.referral_digistore_id, referral_locked_at, referred_member_count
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

    public function __construct() { $this->db = Database::getInstance(); }

    private function getTier(int $mc): array
    {
        foreach ($this->tiers as $t) { if ($mc >= $t['min'] && $mc <= $t['max']) return $t; }
        return $this->tiers[0];
    }

    private function id(array $params): int { return (int) ($params['id'] ?? 0); }

    /**
     * v4.12: Wirft 403 wenn IRGENDEIN webapp des Tenants is_system_protected=1.
     * Greift fuer ALLE Rollen (auch SuperAdmin selbst).
     */
    private function assertNotProtected(int $tenantId): void
    {
        $row = $this->db->queryOne(
            "SELECT 1 FROM webapps WHERE tenant_id = ? AND is_system_protected = 1 LIMIT 1",
            [$tenantId]
        );
        if ($row) {
            Response::error("System-gesch\u{00fc}tzt. Diese Aktion ist nicht erlaubt.", 403);
        }
    }

    // ═══════════════════════════════════════════════════
    // DASHBOARD
    // ═══════════════════════════════════════════════════
    public function dashboard(array $params = []): void
    {
        $ts = $this->db->query("SELECT COUNT(*) as total, SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) as active, SUM(CASE WHEN status='suspended' THEN 1 ELSE 0 END) as suspended, SUM(CASE WHEN status='cancelled' THEN 1 ELSE 0 END) as cancelled, SUM(CASE WHEN created_at >= CURDATE() THEN 1 ELSE 0 END) as new_today, SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as new_7d FROM tenants");
        $wc = $this->db->query("SELECT COUNT(*) as cnt FROM webapps");
        $uc = $this->db->query("SELECT COUNT(*) as cnt FROM users");
        $au = $this->db->query("SELECT COUNT(*) as cnt FROM users WHERE last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
        $md = $this->db->query("SELECT COALESCE(SUM(monthly_price_eur),0) as mrr FROM tenants WHERE subscription_status='active' AND status='active'");
        $mrr = (float)($md[0]->mrr ?? 0);
        $eng = $this->db->query("SELECT (SELECT COUNT(*) FROM chat_messages WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as messages_24h, (SELECT COUNT(*) FROM posts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as posts_24h, (SELECT COUNT(*) FROM comments WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as comments_24h");
        $cs = $this->db->query("SELECT COALESCE(SUM(balance),0) as total_balance, COUNT(*) as total_webapps, SUM(CASE WHEN balance < 50 THEN 1 ELSE 0 END) as low_credit_webapps, SUM(CASE WHEN balance = 0 THEN 1 ELSE 0 END) as zero_credit_webapps FROM webapp_credits");
        $ot = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets WHERE status IN ('open','in_progress')");
        $pm = $this->db->query("SELECT COUNT(CASE WHEN digistore_order_id IS NOT NULL AND digistore_order_id != '' THEN 1 END) as digistore, COUNT(CASE WHEN stripe_customer_id IS NOT NULL AND stripe_customer_id != '' THEN 1 END) as stripe, COUNT(CASE WHEN lifetime_granted_at IS NOT NULL THEN 1 END) as lifetime, COUNT(CASE WHEN (digistore_order_id IS NULL OR digistore_order_id='') AND (stripe_customer_id IS NULL OR stripe_customer_id='') AND lifetime_granted_at IS NULL THEN 1 END) as manual_count FROM tenants WHERE id != 1");
        $dh = $this->db->query("SELECT COUNT(*) as total_events, SUM(CASE WHEN created_at >= DATE_SUB(NOW(),INTERVAL 30 DAY) THEN 1 ELSE 0 END) as events_30d, SUM(CASE WHEN created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) THEN 1 ELSE 0 END) as events_7d, MAX(created_at) as last_event_at FROM audit_log WHERE action='digistore24_ipn'");
        Response::success(['tenants'=>$ts[0]??null,'webapps'=>(int)($wc[0]->cnt??0),'users'=>['total'=>(int)($uc[0]->cnt??0),'active_7d'=>(int)($au[0]->cnt??0)],'revenue'=>['mrr'=>$mrr,'arr'=>$mrr*12],'engagement'=>$eng[0]??null,'credits'=>$cs[0]??null,'open_tickets'=>(int)($ot[0]->cnt??0),'payment_methods'=>$pm[0]??null,'digistore_health'=>$dh[0]??null]);
    }

    // ═══════════════════════════════════════════════════
    // KUNDEN-VERWALTUNG
    // ═══════════════════════════════════════════════════
    public function tenants(array $params = []): void
    {
        $search = $_GET['search'] ?? null;
        $status = $_GET['status'] ?? null;
        $type   = $_GET['type']   ?? null;
        $where = []; $p = [];
        if ($search) { $where[] = "(t.name LIKE ? OR t.subdomain LIKE ? OR u.email LIKE ? OR u.referral_digistore_id LIKE ?)"; $p = array_merge($p, ["%{$search}%","%{$search}%","%{$search}%","%{$search}%"]); }
        if ($status) { $where[] = "t.status = ?"; $p[] = $status; }
        if ($type === 'primary' || $type === 'additional') { $where[] = "t.tenant_type = ?"; $p[] = $type; }
        $wc = !empty($where) ? "WHERE ".implode(' AND ',$where) : '';

        $countWhere = []; $cp = [];
        if ($search) { $countWhere[] = "(t.name LIKE ? OR t.subdomain LIKE ? OR u.email LIKE ? OR u.referral_digistore_id LIKE ?)"; $cp = array_merge($cp, ["%{$search}%","%{$search}%","%{$search}%","%{$search}%"]); }
        if ($status) { $countWhere[] = "t.status = ?"; $cp[] = $status; }
        $cwc = !empty($countWhere) ? "WHERE ".implode(' AND ',$countWhere) : '';
        $countRow = $this->db->query("SELECT COUNT(*) AS total, SUM(CASE WHEN t.tenant_type='primary' THEN 1 ELSE 0 END) AS primary_count, SUM(CASE WHEN t.tenant_type='additional' THEN 1 ELSE 0 END) AS additional_count FROM tenants t LEFT JOIN users u ON u.id=t.owner_user_id {$cwc}", $cp);

        // v4.12: + is_system_protected (Subselect MAX ueber alle Webapps des Tenants)
        $tenants = $this->db->query("SELECT t.id,t.name,t.subdomain,t.plan,t.plan_billing,t.member_limit,t.monthly_price_eur,t.subscription_status,t.status,t.tenant_type,t.parent_tenant_id,t.created_at,t.contract_signed_at,t.tos_accepted_at,t.next_billing_date,t.digistore_order_id,t.stripe_customer_id,t.lifetime_granted_at,u.id as owner_user_id,u.email,u.first_name,u.last_name,u.last_login_at,u.referral_digistore_id,u.referral_locked_at,p.name as parent_name,p.subdomain as parent_subdomain,(SELECT COUNT(*) FROM users WHERE tenant_id=t.id AND role NOT IN('admin','superadmin')) as member_count,(SELECT COUNT(*) FROM users WHERE tenant_id=t.id AND referral_digistore_id IS NOT NULL) as referred_member_count,(SELECT COUNT(*) FROM webapps WHERE tenant_id=t.id) as webapp_count,(SELECT COUNT(*) FROM tenants ch WHERE ch.parent_tenant_id=t.id) as additional_count,COALESCE((SELECT SUM(wc2.balance) FROM webapp_credits wc2 JOIN webapps w2 ON w2.id=wc2.webapp_id WHERE w2.tenant_id=t.id),0) as total_credits,(SELECT COUNT(*) FROM push_subscriptions ps JOIN users u2 ON u2.id=ps.user_id WHERE u2.tenant_id=t.id) as push_subs,(SELECT COUNT(*) FROM webapp_api_integrations wai JOIN webapps w3 ON w3.id=wai.webapp_id WHERE w3.tenant_id=t.id AND wai.api_key_enc IS NOT NULL AND wai.api_key_enc != '') as own_api_count,(SELECT a.promo_code FROM affiliates a WHERE a.user_id = t.owner_user_id AND a.status = 'active' LIMIT 1) as promo_code,COALESCE((SELECT MAX(is_system_protected) FROM webapps WHERE tenant_id=t.id),0) as is_system_protected FROM tenants t LEFT JOIN users u ON u.id=t.owner_user_id LEFT JOIN tenants p ON p.id=t.parent_tenant_id {$wc} ORDER BY t.created_at DESC LIMIT 200", $p);

        Response::success([
            'tenants' => $tenants,
            'counts'  => [
                'total'      => (int)($countRow[0]->total ?? 0),
                'primary'    => (int)($countRow[0]->primary_count ?? 0),
                'additional' => (int)($countRow[0]->additional_count ?? 0),
            ],
            'filter' => ['type' => $type ?: 'all', 'status' => $status, 'search' => $search],
        ]);
    }

    public function createTenant(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $firstName = trim($data['first_name'] ?? ''); $lastName = trim($data['last_name'] ?? '');
        $email = strtolower(trim($data['email'] ?? '')); $subdomain = strtolower(trim($data['subdomain'] ?? ''));
        $password = $data['password'] ?? null; $sendEmail = (bool)($data['send_welcome_email'] ?? true);
        $startCredits = max(0, min(10000, (int)($data['start_credits'] ?? self::DEFAULT_START_CREDITS)));

        if (empty($firstName)||empty($email)||empty($subdomain)) { Response::error('Vorname, E-Mail und Subdomain sind Pflichtfelder.', 422); return; }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { Response::error("Ung\u{00fc}ltige E-Mail.", 422); return; }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain)||strlen($subdomain)<3) { Response::error("Ung\u{00fc}ltige Subdomain.", 422); return; }
        if (!empty($this->db->query("SELECT id FROM users WHERE email=? LIMIT 1",[$email]))) { Response::error('E-Mail bereits registriert.', 409); return; }
        if (!empty($this->db->query("SELECT id FROM tenants WHERE subdomain=? LIMIT 1",[$subdomain]))) { Response::error('Subdomain vergeben.', 409); return; }

        if (empty($password)) $password = bin2hex(random_bytes(6));
        $pwHash = password_hash($password, PASSWORD_ARGON2ID);
        $tenantName = trim("{$firstName} {$lastName}") ?: $email;

        $tenantId = $this->db->insert("INSERT INTO tenants (name,subdomain,plan,plan_billing,member_limit,monthly_price_eur,subscription_status,status,tenant_type,created_at) VALUES (?,?,'starter','monthly',100,0,'active','active','primary',NOW())", [$tenantName, $subdomain]);
        $userId = $this->db->insert("INSERT INTO users (tenant_id,email,password,first_name,last_name,role,status,created_at) VALUES (?,?,?,?,?,'admin','active',NOW())", [$tenantId,$email,$pwHash,$firstName,$lastName]);
        $this->db->execute("UPDATE tenants SET owner_user_id=? WHERE id=?", [$userId,$tenantId]);
        $webappId = $this->db->insert("INSERT INTO webapps (tenant_id,name,subdomain,status,billing_plan,billing_type,billing_price,created_at) VALUES (?,?,?,'active','starter','monthly',0,NOW())", [$tenantId,"{$firstName}'s Community",$subdomain]);

        if ($startCredits > 0) {
            $this->db->execute("INSERT INTO webapp_credits (webapp_id,balance) VALUES (?,?) ON DUPLICATE KEY UPDATE balance=balance+?", [$webappId,$startCredits,$startCredits]);
            $this->db->insert("INSERT INTO credit_transactions (webapp_id,type,amount,description,balance_after,created_at) VALUES (?,'admin_adjustment',?,'Start-Credits',?,NOW())", [$webappId,$startCredits,$startCredits]);
        }
        $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);
        $this->sendNewTenantNotification($tenantName, $subdomain, $userId, $webappId);
        if ($sendEmail) { $this->sendAdminWelcomeEmail($email, $firstName, $lastName, $subdomain, $password, $startCredits); }
        $this->logAudit('tenant_created','tenant',$tenantId,['name'=>$tenantName,'email'=>$email,'subdomain'=>$subdomain]);
        Response::success(['message'=>"Kunde {$tenantName} angelegt.",'tenant_id'=>$tenantId,'user_id'=>$userId,'webapp_id'=>$webappId,'subdomain'=>$subdomain,'login_url'=>"https://{$subdomain}.glulando.de/login"], 201);
    }

    /**
     * v4.11: Zusatz-Community fuer bestehenden Hauptkunden anlegen.
     * Owner = parent.owner_user_id, tenant_type='additional', parent_tenant_id=parent.id.
     * Kein neuer User, kein Welcome-Mail.
     */
    public function addAdditional(array $params = []): void
    {
        $parentId = $this->id($params);
        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $subdomain = strtolower(trim($data['subdomain'] ?? ''));
        $name = trim($data['name'] ?? '');

        $parent = $this->db->query("SELECT * FROM tenants WHERE id=?", [$parentId]);
        if (empty($parent)) { Response::error('Hauptkunde nicht gefunden.', 404); return; }
        $p = $parent[0];

        if ($p->tenant_type !== 'primary') { Response::error('Zusatz-Communities k\u{00f6}nnen nur an Hauptkunden angeh\u{00e4}ngt werden.', 422); return; }
        if (empty($p->owner_user_id)) { Response::error('Hauptkunde hat keinen Owner.', 422); return; }
        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain) || strlen($subdomain) < 3 || strlen($subdomain) > 32) {
            Response::error("Ung\u{00fc}ltige Subdomain (3\u{2013}32 Zeichen, a\u{2013}z, 0\u{2013}9, -).", 422); return;
        }
        if (!empty($this->db->query("SELECT id FROM tenants WHERE subdomain=? LIMIT 1", [$subdomain]))) { Response::error('Subdomain bereits vergeben.', 409); return; }
        if (!empty($this->db->query("SELECT id FROM webapps WHERE subdomain=? LIMIT 1", [$subdomain]))) { Response::error('Subdomain bereits vergeben (webapp).', 409); return; }

        if (empty($name)) $name = ucfirst(str_replace('-', ' ', $subdomain));

        try {
            $tenantId = $this->db->insert(
                "INSERT INTO tenants (owner_user_id,name,subdomain,plan,plan_billing,member_limit,monthly_price_eur,subscription_status,status,tenant_type,parent_tenant_id,created_at) VALUES (?,?,?,'starter','monthly',100,0,'active','active','additional',?,NOW())",
                [(int)$p->owner_user_id, $name, $subdomain, $parentId]
            );
            $webappId = $this->db->insert(
                "INSERT INTO webapps (tenant_id,name,subdomain,status,billing_plan,billing_type,billing_price,created_at) VALUES (?,?,?,'active','starter','monthly',0,NOW())",
                [$tenantId, $name, $subdomain]
            );
            $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);
        } catch (\Throwable $e) {
            error_log("addAdditional fehlgeschlagen: " . $e->getMessage());
            Response::error('Anlegen fehlgeschlagen: ' . $e->getMessage(), 500); return;
        }

        $this->logAudit('additional_tenant_created', 'tenant', $tenantId, ['parent_id' => $parentId, 'name' => $name, 'subdomain' => $subdomain, 'owner_user_id' => (int)$p->owner_user_id]);

        Response::success([
            'message'    => "Zusatz-Community '{$name}' angelegt.",
            'tenant_id'  => $tenantId,
            'webapp_id'  => $webappId,
            'subdomain'  => $subdomain,
            'parent_id'  => $parentId,
            'login_url'  => "https://{$subdomain}.glulando.de/login",
        ], 201);
    }

    private function sendAdminWelcomeEmail(string $email, string $fn, string $ln, string $sub, string $pw, int $cr): void
    {
        try {
            $ms = new MailService();
            if (!$ms->isConfigured()) { error_log("Welcome-Email: Mailjet nicht konfiguriert"); return; }
            $name = trim("{$fn} {$ln}"); $url = "https://{$sub}.glulando.de/login";
            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head><body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'><table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'><table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'><tr><td style='background:#1E40AF;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr><tr><td style='padding:32px 24px;'><h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>Willkommen!</h1><div style='font-size:15px;line-height:1.6;color:#475569;'><p>Hallo {$fn},</p><p>dein Account wurde eingerichtet:</p><table style='background:#f8fafc;border-radius:6px;width:100%;margin:16px 0;border-collapse:collapse;'><tr><td style='padding:8px 12px;color:#64748b;'>Community</td><td style='padding:8px 12px;font-weight:600;'><a href='{$url}' style='color:#1E40AF;'>{$sub}.glulando.de</a></td></tr><tr><td style='padding:8px 12px;color:#64748b;'>E-Mail</td><td style='padding:8px 12px;font-weight:600;'>{$email}</td></tr><tr><td style='padding:8px 12px;color:#64748b;'>Passwort</td><td style='padding:8px 12px;font-weight:600;font-family:monospace;'>{$pw}</td></tr></table><table cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 28px;'><a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt einloggen</a></td></tr></table><p style='font-size:13px;color:#94a3b8;'>Bitte \u{00e4}ndere dein Passwort nach dem ersten Login.</p></div></td></tr><tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;'>glulando.de</td></tr></table></td></tr></table></body></html>";
            $ms->send($email, $name, "Willkommen bei glulando \u{2014} Deine Zugangsdaten", $html);
        } catch (\Throwable $e) { error_log("Welcome-Email fehlgeschlagen: " . $e->getMessage()); }
    }

    /** v4.12: + System-Protection-Guard */
    public function deleteTenant(array $params = []): void
    {
        $id = $this->id($params);
        $this->assertNotProtected($id);
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id=?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $t = $tenant[0];
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id=?", [$id]);
        $wids = array_map(fn($w)=>$w->id, $webapps);
        if (!empty($wids)) {
            $ph = implode(',', array_fill(0, count($wids), '?'));
            $this->db->execute("DELETE FROM webapp_credits WHERE webapp_id IN ({$ph})", $wids);
            $this->db->execute("DELETE FROM credit_transactions WHERE webapp_id IN ({$ph})", $wids);
            $this->db->execute("DELETE FROM feature_flags WHERE webapp_id IN ({$ph})", $wids);
            $this->db->execute("DELETE FROM webapp_ai_settings WHERE webapp_id IN ({$ph})", $wids);
        }
        $this->db->execute("DELETE FROM user_credits WHERE user_id IN (SELECT id FROM users WHERE tenant_id=?)", [$id]);
        $this->db->execute("DELETE FROM user_intent_profiles WHERE user_id IN (SELECT id FROM users WHERE tenant_id=?)", [$id]);
        $this->db->execute("DELETE FROM push_subscriptions WHERE user_id IN (SELECT id FROM users WHERE tenant_id=?)", [$id]);
        $this->db->execute("DELETE FROM notifications WHERE user_id IN (SELECT id FROM users WHERE tenant_id=?)", [$id]);
        $this->db->execute("DELETE FROM users WHERE tenant_id=?", [$id]);
        $this->db->execute("DELETE FROM webapps WHERE tenant_id=?", [$id]);
        $this->db->execute("UPDATE tenants SET parent_tenant_id=NULL, tenant_type='primary' WHERE parent_tenant_id=?", [$id]);
        $this->db->execute("DELETE FROM tenants WHERE id=?", [$id]);
        $this->logAudit('tenant_deleted','tenant',$id,['name'=>$t->name,'subdomain'=>$t->subdomain]);
        Response::success(['message'=>"Kunde '{$t->name}' gel\u{00f6}scht."]);
    }

    public function impersonate(array $params = []): void
    {
        $id = $this->id($params);
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id=?", [$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.', 404); return; }
        $owner = $this->db->query("SELECT * FROM users WHERE id=?", [$tenant[0]->owner_user_id]);
        if (empty($owner)) { Response::error('Owner nicht gefunden.', 404); return; }
        $auth = new Auth();
        $token = $auth->createAccessToken($owner[0]);
        $this->logAudit('impersonation','tenant',$id,['target'=>$owner[0]->id]);
        Response::success(['token'=>$token,'subdomain'=>$tenant[0]->subdomain,'message'=>"Eingeloggt als {$owner[0]->email}."]);
    }

    /** v4.12: + System-Protection-Guard (verhindert auch Umweg ueber status='cancelled'/'suspended') */
    public function updateTenantStatus(array $params = []): void
    {
        $id = $this->id($params);
        $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? null;
        if (!$status||!in_array($status,['active','suspended','cancelled'])) { Response::error("Ung\u{00fc}ltiger Status.",422); return; }
        // Reaktivieren ist immer ok, sperren/cancellen nur wenn nicht protected
        if (in_array($status, ['suspended','cancelled'], true)) {
            $this->assertNotProtected($id);
        }
        $tenant = $this->db->query("SELECT * FROM tenants WHERE id=?",[$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.',404); return; }
        $this->db->execute("UPDATE tenants SET status=? WHERE id=?",[$status,$id]);
        $this->logAudit("tenant_{$status}",'tenant',$id,['old'=>$tenant[0]->status,'new'=>$status]);
        Response::success(['message'=>"Status \u{2192} '{$status}'."]);
    }

    public function tenantDetail(array $params = []): void
    {
        $id = $this->id($params);
        $tenant = $this->db->query("SELECT t.*,u.email as owner_email,u.first_name,u.last_name,u.last_login_at,u.referral_digistore_id,u.referral_locked_at,p.name as parent_name,p.subdomain as parent_subdomain FROM tenants t LEFT JOIN users u ON u.id=t.owner_user_id LEFT JOIN tenants p ON p.id=t.parent_tenant_id WHERE t.id=?",[$id]);
        if (empty($tenant)) { Response::error('Nicht gefunden.',404); return; }
        $webapps = $this->db->query("SELECT w.*,wc.balance as credit_balance,(SELECT COUNT(*) FROM users WHERE tenant_id=w.tenant_id) as member_count FROM webapps w LEFT JOIN webapp_credits wc ON wc.webapp_id=w.id WHERE w.tenant_id=?",[$id]);
        $contracts = $this->db->query("SELECT * FROM contracts WHERE tenant_id=? ORDER BY created_at DESC",[$id]);
        $tickets = $this->db->query("SELECT id,subject,status,priority,created_at FROM support_tickets WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id=?) ORDER BY created_at DESC LIMIT 10",[$id]);
        $children = $this->db->query("SELECT id,name,subdomain,status,created_at FROM tenants WHERE parent_tenant_id=? ORDER BY created_at DESC",[$id]);
        Response::success(['tenant'=>$tenant[0],'webapps'=>$webapps,'contracts'=>$contracts,'tickets'=>$tickets,'children'=>$children]);
    }

    /** v4.12: + System-Protection-Guard */
    public function suspendTenant(array $params = []): void
    {
        $id = $this->id($params);
        $this->assertNotProtected($id);
        $this->db->execute("UPDATE tenants SET status='suspended' WHERE id=?",[$id]);
        $this->logAudit('tenant_suspended','tenant',$id);
        Response::success(['message'=>'Gesperrt.']);
    }

    public function reactivateTenant(array $params = []): void
    {
        $id = $this->id($params);
        $this->db->execute("UPDATE tenants SET status='active' WHERE id=?",[$id]);
        $this->logAudit('tenant_reactivated','tenant',$id);
        Response::success(['message'=>'Reaktiviert.']);
    }

    public function recalculateTiers(array $params = []): void
    {
        $tenants = $this->db->query("SELECT t.id,t.monthly_price_eur,t.member_limit,(SELECT COUNT(*) FROM users WHERE tenant_id=t.id AND role NOT IN('admin','superadmin')) as member_count FROM tenants t WHERE t.status='active'");
        $updated = 0;
        foreach ($tenants as $t) {
            $tier = $this->getTier($t->member_count); if ($tier['price']===-1) continue;
            $np = max(0,$tier['price']);
            if ((float)$t->monthly_price_eur!==(float)$np||(int)$t->member_limit!==$tier['max']) {
                $this->db->execute("UPDATE tenants SET monthly_price_eur=?,member_limit=? WHERE id=?",[$np,$tier['max'],$t->id]);
                if ((float)$t->monthly_price_eur!==(float)$np&&(float)$t->monthly_price_eur>0) $this->notifyTierChange($t->id,$t->monthly_price_eur,$np,$t->member_count);
                $updated++;
            }
        }
        Response::success(['message'=>"{$updated} Tenants aktualisiert.",'checked'=>count($tenants)]);
    }

    private function notifyTierChange(int $tid, float $old, float $new, int $mc): void
    {
        try {
            $o = $this->db->query("SELECT owner_user_id FROM tenants WHERE id=?",[$tid]);
            $uid = $o[0]->owner_user_id ?? 0; if (!$uid) return;
            $w = $this->db->query("SELECT id FROM webapps WHERE tenant_id=? LIMIT 1",[$tid]);
            $wid = $w[0]->id ?? 0;
            $dir = $new > $old ? "\u{1F4C8} Upgrade" : "\u{1F4C9} Downgrade";
            $msg = "{$dir}: \u{20AC}".number_format($old,0)." \u{2192} \u{20AC}".number_format($new,0)."/Mo ({$mc} Members).";
            $this->db->insert("INSERT INTO notifications (user_id,webapp_id,type,title,message,link,created_at) VALUES (?,?,'tier_change',?,?,'/admin/plan',NOW())",[$uid,$wid,"Preis\u{00e4}nderung",$msg]);
            if ($wid) { (new PushService())->sendToUser($uid,$wid,['title'=>$dir,'body'=>$msg,'url'=>'/admin/plan','icon'=>'/assets/img/icon-192.png']); }
        } catch (\Throwable $e) { error_log("Tier notify: ".$e->getMessage()); }
    }

    private function sendNewTenantNotification(string $name, string $sub, int $uid, int $wid): void
    {
        try {
            $sas = $this->db->query("SELECT id,tenant_id FROM users WHERE role='superadmin'");
            foreach ($sas as $sa) {
                $sw = $this->db->query("SELECT id FROM webapps WHERE tenant_id=? LIMIT 1",[$sa->tenant_id]);
                $swid = $sw[0]->id ?? 0;
                $this->db->insert("INSERT INTO notifications (user_id,webapp_id,type,title,message,link,created_at) VALUES (?,?,'new_tenant',?,?,'/superadmin/tenants',NOW())",[$sa->id,$swid,'Neuer Kunde',"{$name} ({$sub}.glulando.de)"]);
                if ($swid) { (new PushService())->sendToUser($sa->id,$swid,['title'=>"\u{1F389} Neuer Kunde!",'body'=>"{$name} \u{2014} {$sub}.glulando.de",'url'=>'/superadmin/tenants','icon'=>'/assets/img/icon-192.png']); }
            }
        } catch (\Throwable $e) { error_log("Tenant notify: ".$e->getMessage()); }
    }

    public function webapps(array $params = []): void
    {
        $search = $_GET['search'] ?? null; $where = []; $p = [];
        if ($search) { $where[] = "(w.name LIKE ? OR w.subdomain LIKE ? OR t.name LIKE ?)"; $p = ["%{$search}%","%{$search}%","%{$search}%"]; }
        $wc = !empty($where) ? "WHERE ".implode(' AND ',$where) : '';
        $webapps = $this->db->query("SELECT w.*,t.name as tenant_name,t.plan,t.status as tenant_status,COALESCE(wc.balance,0) as credit_balance,(SELECT COUNT(*) FROM users WHERE tenant_id=w.tenant_id) as member_count FROM webapps w JOIN tenants t ON t.id=w.tenant_id LEFT JOIN webapp_credits wc ON wc.webapp_id=w.id {$wc} ORDER BY w.created_at DESC LIMIT 200",$p);
        Response::success(['webapps'=>$webapps]);
    }

    public function webappFeatures(array $params = []): void
    {
        $id = $this->id($params);
        $features = $this->db->query("SELECT * FROM feature_flags WHERE webapp_id=? ORDER BY feature ASC",[$id]);
        Response::success(['webapp_id'=>$id,'features'=>$features]);
    }

    public function toggleFeature(array $params = []): void
    {
        $id = $this->id($params);
        $data = json_decode(file_get_contents('php://input'), true);
        $f = $data['feature'] ?? ''; $en = (bool)($data['enabled'] ?? false);
        if (empty($f)) { Response::error('Feature-Name fehlt.',422); return; }
        $this->db->execute("INSERT INTO feature_flags (webapp_id,feature,enabled) VALUES (?,?,?) ON DUPLICATE KEY UPDATE enabled=?",[$id,$f,(int)$en,(int)$en]);
        $this->logAudit('feature_toggle','webapp',$id,['feature'=>$f,'enabled'=>$en]);
        Response::success(['message'=>"'{$f}' ".($en?'an':'aus')."."]);
    }

    public function contracts(array $params = []): void
    {
        $contracts = $this->db->query("SELECT c.*,t.name as tenant_name,u.email as signed_by_email,u.first_name,u.last_name FROM contracts c JOIN tenants t ON t.id=c.tenant_id LEFT JOIN users u ON u.id=c.signed_by_user_id ORDER BY c.created_at DESC LIMIT 100");
        $unsigned = $this->db->query("SELECT t.id,t.name,t.status,u.email as owner_email FROM tenants t LEFT JOIN users u ON u.id=t.owner_user_id WHERE t.contract_signed_at IS NULL AND t.status='active'");
        Response::success(['contracts'=>$contracts,'unsigned_tenants'=>$unsigned]);
    }

    public function remindContracts(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $ids = $data['tenant_ids'] ?? [];
        if (empty($ids)) { Response::error('Keine IDs.',422); return; }
        $ph = implode(',',array_fill(0,count($ids),'?'));
        $tenants = $this->db->query("SELECT id FROM tenants WHERE id IN ({$ph}) AND contract_signed_at IS NULL",$ids);
        foreach ($tenants as $t) $this->logAudit('contract_reminder','tenant',$t->id);
        Response::success(['message'=>count($tenants)." Erinnerungen."]);
    }

    public function creditsOverview(array $params = []): void
    {
        $credits = $this->db->query("SELECT w.id as webapp_id,w.name as webapp_name,w.subdomain as slug,t.name as tenant_name,COALESCE(wc.balance,0) as balance,COALESCE((SELECT SUM(ABS(amount)) FROM credit_transactions WHERE webapp_id=w.id AND type='usage' AND created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)),0) as usage_30d FROM webapps w JOIN tenants t ON t.id=w.tenant_id LEFT JOIN webapp_credits wc ON wc.webapp_id=w.id ORDER BY wc.balance ASC LIMIT 200");
        $stats = $this->db->query("SELECT COALESCE(SUM(balance),0) as total_balance,COUNT(*) as total_webapps,SUM(CASE WHEN balance<50 THEN 1 ELSE 0 END) as low_count,SUM(CASE WHEN balance=0 THEN 1 ELSE 0 END) as zero_count FROM webapp_credits");
        Response::success(['credits'=>$credits,'stats'=>$stats[0]??null]);
    }

    public function adjustCredits(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $wid = (int)($data['webapp_id']??0); $amt = (int)($data['amount']??0); $reason = $data['reason']??'';
        if (!$wid||!$amt) { Response::error("webapp_id + amount n\u{00f6}tig.",422); return; }
        if (empty($reason)) { Response::error("Begr\u{00fc}ndung Pflicht.",422); return; }
        if ($amt>0) $this->db->execute("INSERT INTO webapp_credits (webapp_id,balance) VALUES (?,?) ON DUPLICATE KEY UPDATE balance=balance+?",[$wid,$amt,$amt]);
        else $this->db->execute("UPDATE webapp_credits SET balance=GREATEST(0,balance+?) WHERE webapp_id=?",[$amt,$wid]);
        $bal = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id=?",[$wid]);
        $this->db->insert("INSERT INTO credit_transactions (webapp_id,type,amount,description,balance_after,created_at) VALUES (?,'admin_adjustment',?,?,?,NOW())",[$wid,abs($amt),"SA: {$reason}",$bal[0]->balance??0]);
        $this->logAudit('credits_adjusted','webapp',$wid,['amount'=>$amt,'reason'=>$reason]);
        Response::success(['message'=>($amt>0?"+{$amt}":$amt)." Credits",'new_balance'=>(int)($bal[0]->balance??0)]);
    }

    public function settings(array $params = []): void
    {
        $rows = $this->db->query("SELECT * FROM platform_settings ORDER BY `key` ASC");
        $s = []; foreach ($rows as $r) $s[$r->key] = $r->value;
        Response::success(['settings'=>$s]);
    }

    public function updateSettings(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        if (empty($data)) { Response::error('Leer.',422); return; }
        foreach ($data as $k=>$v) $this->db->execute("INSERT INTO platform_settings (`key`,`value`) VALUES (?,?) ON DUPLICATE KEY UPDATE `value`=?",[$k,(string)$v,(string)$v]);
        $this->logAudit('settings_updated','platform',0,$data);
        Response::success(['message'=>count($data).' Einstellungen gespeichert.']);
    }

    public function toggleMaintenance(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $on = (bool)($data['enabled']??false);
        $this->db->execute("INSERT INTO platform_settings (`key`,`value`) VALUES ('maintenance_mode',?) ON DUPLICATE KEY UPDATE `value`=?",[$on?'true':'false',$on?'true':'false']);
        $this->logAudit('maintenance_toggle','platform',0,['enabled'=>$on]);
        Response::success(['maintenance_mode'=>$on]);
    }

    public function auditLog(array $params = []): void
    {
        $page = max(1,(int)($_GET['page']??1)); $limit = 50; $offset = ($page-1)*$limit;
        $logs = $this->db->query("SELECT a.*,u.email as admin_email,u.first_name as admin_name FROM audit_log a LEFT JOIN users u ON u.id=a.admin_user_id ORDER BY a.created_at DESC LIMIT {$limit} OFFSET {$offset}");
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM audit_log");
        Response::success(['logs'=>$logs,'pagination'=>['page'=>$page,'total'=>(int)($total[0]->cnt??0)]]);
    }

    public function globalSearch(array $params = []): void
    {
        $q = trim($_GET['q']??''); if (strlen($q)<2) { Response::error('Min. 2 Zeichen.',422); return; }
        $like = "%{$q}%";
        $tenants = $this->db->query("SELECT id,name,subdomain,status,'tenant' as type FROM tenants WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10",[$like,$like]);
        $users = $this->db->query("SELECT id,email,first_name,last_name,role,'user' as type FROM users WHERE email LIKE ? OR first_name LIKE ? LIMIT 10",[$like,$like]);
        $webapps = $this->db->query("SELECT id,name,subdomain,status,'webapp' as type FROM webapps WHERE name LIKE ? OR subdomain LIKE ? LIMIT 10",[$like,$like]);
        Response::success(['query'=>$q,'results'=>compact('tenants','users','webapps'),'total'=>count($tenants)+count($users)+count($webapps)]);
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert("INSERT INTO audit_log (admin_user_id,action,entity_type,entity_id,new_value,ip_address,created_at) VALUES (?,?,?,?,?,?,NOW())",[$adminId,$action,$type,$id,json_encode($data),$_SERVER['REMOTE_ADDR']??'']);
    }
}

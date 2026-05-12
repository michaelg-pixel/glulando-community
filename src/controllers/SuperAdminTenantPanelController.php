<?php
/**
 * glulando.de — SuperAdmin Tenant Panel Controller v1.3
 *
 * v1.3 12.05.2026:
 *  - panel(): + withdrawal_waiver_at + withdrawal_waiver_ip im SELECT,
 *    damit das Detail-Panel den § 356 Abs. 5 BGB-Verzichtsstatus anzeigt.
 * v1.2 05.05.2026:
 *  - panel(): + is_system_protected (max ueber alle Webapps des Tenants).
 * v1.1 05.05.2026:
 *  - panel(): + addon_communities_available, addon_communities_purchased
 *  - + grantSlots(): manuelle Slot-Vergabe ohne DS24-Kauf.
 * v1.0: Initial.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\PushService;

class SuperAdminTenantPanelController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /superadmin/tenants/{id}/panel */
    public function panel(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('id fehlt', 422); return; }

        $t = $this->db->queryOne(
            "SELECT t.id, t.name, t.subdomain, t.plan, t.status, t.monthly_price_eur,
                    t.subscription_status, t.created_at, t.contract_signed_at,
                    t.next_billing_date, t.lifetime_granted_at,
                    t.tenant_type, t.parent_tenant_id,
                    t.addon_communities_available, t.addon_communities_purchased,
                    t.tos_accepted_at, t.tos_version,
                    t.withdrawal_waiver_at, t.withdrawal_waiver_ip,
                    u.id AS owner_user_id, u.email, u.first_name, u.last_name,
                    u.last_login_at, u.referral_digistore_id, u.referral_locked_at,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = t.id
                      AND role NOT IN ('admin','superadmin')) AS member_count,
                    (SELECT COUNT(*) FROM users WHERE tenant_id = t.id
                      AND referral_digistore_id IS NOT NULL) AS referred_count,
                    (SELECT COUNT(*) FROM push_subscriptions ps JOIN users u2 ON u2.id=ps.user_id
                      WHERE u2.tenant_id = t.id) AS push_subs,
                    (SELECT COUNT(*) FROM tenants ct
                      WHERE ct.parent_tenant_id = t.id AND ct.tenant_type='additional') AS addon_used,
                    COALESCE((SELECT MAX(is_system_protected) FROM webapps WHERE tenant_id = t.id),0) AS is_system_protected
             FROM tenants t
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE t.id = ?",
            [$id]
        );
        if (!$t) { Response::error('Nicht gefunden', 404); return; }

        $webapps = $this->db->query(
            "SELECT w.id, w.name, w.subdomain, w.status, w.is_system_protected,
                    COALESCE(wc.balance, 0) AS credit_balance
             FROM webapps w
             LEFT JOIN webapp_credits wc ON wc.webapp_id = w.id
             WHERE w.tenant_id = ?",
            [$id]
        );

        $features = $this->db->query(
            "SELECT pf.feature_key, pf.label, pf.icon, ff.source, ff.activated_at
             FROM feature_flags ff
             JOIN platform_features pf ON pf.feature_key = ff.feature
             JOIN webapps w ON w.id = ff.webapp_id
             WHERE w.tenant_id = ? AND ff.enabled = 1 AND pf.is_meta = 0
             ORDER BY pf.sort_order ASC",
            [$id]
        );

        $purchases = $this->db->query(
            "SELECT feature_key, amount_eur, purchased_at, status
             FROM feature_purchases
             WHERE tenant_id = ? AND status = 'paid'
             ORDER BY purchased_at DESC LIMIT 20",
            [$id]
        );
        $totalRevenue = 0.0;
        foreach ($purchases as $p) { $totalRevenue += (float)$p->amount_eur; }

        $tickets = $this->db->query(
            "SELECT id, subject, status, priority, created_at
             FROM support_tickets
             WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?)
             ORDER BY created_at DESC LIMIT 5",
            [$id]
        );

        $activity = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE webapp_id IN
                  (SELECT id FROM webapps WHERE tenant_id = ?)
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS posts_7d,
                (SELECT COUNT(*) FROM chat_messages WHERE webapp_id IN
                  (SELECT id FROM webapps WHERE tenant_id = ?)
                  AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS messages_7d,
                (SELECT COUNT(*) FROM users WHERE tenant_id = ?
                  AND last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS active_users_7d",
            [$id, $id, $id]
        );

        Response::success([
            'tenant'         => $t,
            'webapps'        => $webapps,
            'features'       => $features,
            'purchases'      => $purchases,
            'total_revenue'  => round($totalRevenue, 2),
            'tickets'        => $tickets,
            'activity'       => $activity,
        ]);
    }

    /**
     * v1.1: POST /superadmin/tenants/{id}/grant-slots  body: {count: 3}
     * Erhoeht addon_communities_available + addon_communities_purchased.
     * Funktioniert nur fuer Primary-Tenants.
     */
    public function grantSlots(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $count = (int)($data['count'] ?? 0);

        if (!$id) { Response::error('id fehlt', 422); return; }
        if ($count < 1 || $count > 100) { Response::error("Anzahl 1\u{2013}100 erlaubt", 422); return; }

        $t = $this->db->queryOne(
            "SELECT id, name, tenant_type, addon_communities_available, addon_communities_purchased
             FROM tenants WHERE id = ?",
            [$id]
        );
        if (!$t) { Response::error('Tenant nicht gefunden', 404); return; }
        if ($t->tenant_type !== 'primary') {
            Response::error('Slots koennen nur an Primary-Tenants vergeben werden', 422); return;
        }

        $this->db->execute(
            "UPDATE tenants
             SET addon_communities_available = addon_communities_available + ?,
                 addon_communities_purchased = addon_communities_purchased + ?
             WHERE id = ?",
            [$count, $count, $id]
        );

        $newAvailable = (int)$t->addon_communities_available + $count;
        $newPurchased = (int)$t->addon_communities_purchased + $count;

        $this->logAudit('sa_grant_slots', 'tenant', $id, [
            'count'         => $count,
            'new_available' => $newAvailable,
            'new_purchased' => $newPurchased,
        ]);

        Response::success([
            'message'                       => "+{$count} Slots vergeben",
            'addon_communities_available'   => $newAvailable,
            'addon_communities_purchased'   => $newPurchased,
        ]);
    }

    /** POST /superadmin/tenants/{id}/send-message  {subject, body} */
    public function sendMessage(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $subject = trim($data['subject'] ?? '');
        $body    = trim($data['body'] ?? '');

        if (!$id || !$subject || !$body) {
            Response::error('id, subject, body erforderlich', 422); return;
        }

        $owner = $this->db->queryOne(
            "SELECT u.id, u.email, u.first_name, u.last_name
             FROM tenants t JOIN users u ON u.id = t.owner_user_id WHERE t.id = ?",
            [$id]
        );
        if (!$owner || !$owner->email) {
            Response::error('Owner nicht gefunden', 404); return;
        }

        $name = trim(($owner->first_name ?? '') . ' ' . ($owner->last_name ?? '')) ?: 'Hallo';
        $html = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
        $full = "<p>Hallo {$name},</p><p>{$html}</p><p>Viele Gr\u{00fc}\u{00df}e<br>Michael von glulando</p>";

        try {
            (new MailService())->send($owner->email, $name, $subject, $full);
        } catch (\Throwable $e) {
            error_log('[SA-Panel] Mail failed: ' . $e->getMessage());
            Response::error('Versand fehlgeschlagen', 500); return;
        }

        $this->logAudit('sa_send_email', 'tenant', $id, ['to' => $owner->email, 'subject' => $subject]);
        Response::success(['message' => 'E-Mail gesendet', 'to' => $owner->email]);
    }

    /** POST /superadmin/tenants/{id}/send-push  {title, body, url?} */
    public function sendPush(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $title = trim($data['title'] ?? '');
        $body  = trim($data['body'] ?? '');
        $url   = trim($data['url'] ?? '/admin/home');

        if (!$id || !$title || !$body) {
            Response::error('id, title, body erforderlich', 422); return;
        }

        $owner = $this->db->queryOne(
            "SELECT u.id, u.first_name, (SELECT w.id FROM webapps w WHERE w.tenant_id = t.id LIMIT 1) AS webapp_id
             FROM tenants t JOIN users u ON u.id = t.owner_user_id WHERE t.id = ?",
            [$id]
        );
        if (!$owner) { Response::error('Owner nicht gefunden', 404); return; }
        if (!$owner->webapp_id) { Response::error('Keine WebApp', 404); return; }

        try {
            $sent = (new PushService())->sendToUser((int)$owner->id, (int)$owner->webapp_id, [
                'title' => $title,
                'body'  => $body,
                'url'   => $url,
                'icon'  => '/assets/img/icon-192.png',
            ]);
        } catch (\Throwable $e) {
            error_log('[SA-Panel] Push failed: ' . $e->getMessage());
            Response::error('Push fehlgeschlagen', 500); return;
        }

        $this->logAudit('sa_send_push', 'tenant', $id, ['title' => $title, 'user_id' => $owner->id]);
        Response::success(['message' => 'Push gesendet', 'sent' => $sent]);
    }

    /** POST /superadmin/tenants/{id}/data-export */
    public function dataExport(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('id fehlt', 422); return; }

        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE id = ?", [$id]);
        if (!$tenant) { Response::error('Nicht gefunden', 404); return; }

        $users = $this->db->query(
            "SELECT id, email, first_name, last_name, role, status, created_at,
                    last_login_at, referral_digistore_id, email_verified_at
             FROM users WHERE tenant_id = ?",
            [$id]
        );
        $webapps = $this->db->query("SELECT * FROM webapps WHERE tenant_id = ?", [$id]);
        $contracts = $this->db->query("SELECT * FROM contracts WHERE tenant_id = ?", [$id]);
        $purchases = $this->db->query(
            "SELECT feature_key, digistore_order_id, amount_eur, status, purchased_at
             FROM feature_purchases WHERE tenant_id = ?", [$id]
        );

        $export = [
            'export_date'     => date('c'),
            'export_scope'    => 'DSGVO Art. 15/20 - Auskunft & Datenuebertragbarkeit',
            'tenant'          => $tenant,
            'users'           => $users,
            'webapps'         => $webapps,
            'contracts'       => $contracts,
            'feature_purchases' => $purchases,
        ];

        $this->logAudit('sa_data_export', 'tenant', $id, ['user_count' => count($users)]);
        Response::success($export);
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$adminId, $action, $type, $id, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) { error_log('[SA-Panel] Audit: ' . $e->getMessage()); }
    }
}

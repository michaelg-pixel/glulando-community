<?php
/**
 * glulando.de — Billing Controller
 * Block 11 (Phase 6): Pro-WebApp-Billing + Digistore24 IPN Webhook.
 *
 * Features:
 * - Digistore24 IPN Webhook (payment, subscription, refund)
 * - Plan-Aktivierung nach Kauf (starter/professional/enterprise)
 * - Feature-Flags sync basierend auf Plan
 * - Subscription-Management (Abo starten, kündigen)
 * - Stripe Subscription für Monatsabos (nach Launch)
 * - SuperAdmin: Revenue Dashboard Daten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BillingController
{
    private Database $db;

    // Digistore24 Produkt-IDs → Plan Mapping
    private array $productPlanMap = [
        'starter_lifetime'      => ['plan' => 'starter',      'billing' => 'lifetime'],
        'professional_lifetime' => ['plan' => 'professional', 'billing' => 'lifetime'],
        'enterprise_lifetime'   => ['plan' => 'enterprise',   'billing' => 'lifetime'],
        'starter_monthly'       => ['plan' => 'starter',      'billing' => 'monthly'],
        'professional_monthly'  => ['plan' => 'professional', 'billing' => 'monthly'],
        'enterprise_monthly'    => ['plan' => 'enterprise',   'billing' => 'monthly'],
    ];

    // Feature-Flags pro Plan
    // ⚠️ Keys MÜSSEN exakt den Werten in feature_flags.feature entsprechen!
    private array $planFeatures = [
        'starter' => [
            'community_feed'   => true,
            'video_courses'    => true,
            'webinars'         => false,
            'ki_coach'         => true,
            'onboarding_flow'  => true,
            'contentflow'      => false,
            'smart_crm'        => false,
            'voice_clone'      => false,
            'gamification'     => false,
            'buddy_system'     => false,
        ],
        'professional' => [
            'community_feed'   => true,
            'video_courses'    => true,
            'webinars'         => true,
            'ki_coach'         => true,
            'onboarding_flow'  => true,
            'contentflow'      => true,
            'smart_crm'        => false,
            'voice_clone'      => false,
            'gamification'     => true,
            'buddy_system'     => false,
        ],
        'enterprise' => [
            'community_feed'   => true,
            'video_courses'    => true,
            'webinars'         => true,
            'ki_coach'         => true,
            'onboarding_flow'  => true,
            'contentflow'      => true,
            'smart_crm'        => true,
            'voice_clone'      => true,
            'gamification'     => true,
            'buddy_system'     => true,
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // DIGISTORE24 IPN WEBHOOK
    // ═══════════════════════════════════════════════════════════

    /**
     * POST /api/webhooks/digistore24
     */
    public function digistore24Webhook(): void
    {
        $data = $_POST;

        $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';

        if (!$this->verifyDigistoreSignature($data, $ipnPassword)) {
            error_log('[Billing] Digistore24 IPN: Ungültige Signatur');
            Response::error('Ungültige Signatur.', 403);
            return;
        }

        $event = $data['event'] ?? '';
        $orderId = $data['order_id'] ?? '';

        // Idempotenz
        if (!empty($orderId)) {
            $existing = $this->db->query(
                "SELECT id FROM audit_log WHERE action = 'digistore24_ipn' AND old_value = ?",
                [json_encode(['order_id' => $orderId, 'event' => $event])]
            );
            if (!empty($existing)) {
                Response::success(['message' => 'Already processed.']);
                return;
            }
        }

        switch ($event) {
            case 'payment':
                $this->handlePayment($data);
                break;
            case 'subscription_created':
            case 'subscription.created':
                $this->handleSubscriptionCreated($data);
                break;
            case 'subscription_cancelled':
            case 'subscription.cancelled':
                $this->handleSubscriptionCancelled($data);
                break;
            case 'refund':
                $this->handleRefund($data);
                break;
            case 'subscription_payment':
                $this->handleSubscriptionPayment($data);
                break;
            default:
                error_log("[Billing] Digistore24 IPN: Unbekannter Event '{$event}'");
        }

        // Audit Log
        $this->db->query(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
             VALUES (0, 'digistore24_ipn', 'order', 0, ?, ?, ?)",
            [
                json_encode(['order_id' => $orderId, 'event' => $event]),
                json_encode($data),
                $_SERVER['REMOTE_ADDR'] ?? ''
            ]
        );

        Response::success(['message' => 'OK']);
    }

    /**
     * Digistore24 Event: Neue Zahlung.
     */
    private function handlePayment(array $data): void
    {
        $email     = $data['email'] ?? '';
        $productId = $data['product_id'] ?? '';
        $orderId   = $data['order_id'] ?? '';
        $firstName = $data['address_first_name'] ?? '';
        $lastName  = $data['address_last_name'] ?? '';
        $amount    = (float) ($data['billing_amount'] ?? 0);
        $affiliateId = $data['affiliate'] ?? null;

        if (empty($email) || empty($productId)) {
            error_log('[Billing] Payment: Email oder Product-ID fehlt');
            return;
        }

        $planInfo = $this->resolveProductPlan($productId);
        if (!$planInfo) {
            error_log("[Billing] Payment: Unbekannte Product-ID '{$productId}'");
            return;
        }

        $user = $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);

        if (empty($user)) {
            $this->createCustomerFromPurchase($email, $firstName, $lastName, $planInfo, $orderId, $productId);
        } else {
            $user = $user[0];
            $tenant = $this->db->query("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
            if (!empty($tenant)) {
                $this->activatePlan($tenant[0]->id, $planInfo, $orderId, $productId);
            }
        }

        if (!empty($affiliateId)) {
            $this->trackAffiliateConversion($affiliateId, $orderId, $productId, $amount);
        }

        error_log("[Billing] Payment OK: {$email} → {$planInfo['plan']} ({$planInfo['billing']})");
    }

    private function handleSubscriptionCreated(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);
        if (empty($user)) return;

        $tenant = $this->db->query("SELECT * FROM tenants WHERE owner_user_id = ?", [$user[0]->id]);
        if (empty($tenant)) return;

        $nextBilling = date('Y-m-d', strtotime('+30 days'));
        $this->db->query(
            "UPDATE tenants SET next_billing_date = ?, status = 'active' WHERE id = ?",
            [$nextBilling, $tenant[0]->id]
        );
    }

    private function handleSubscriptionCancelled(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);
        if (empty($user)) return;

        $tenant = $this->db->query("SELECT * FROM tenants WHERE owner_user_id = ?", [$user[0]->id]);
        if (empty($tenant)) return;

        $this->db->query("UPDATE tenants SET status = 'cancelled' WHERE id = ?", [$tenant[0]->id]);
    }

    private function handleRefund(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);
        if (empty($user)) return;

        $tenant = $this->db->query("SELECT * FROM tenants WHERE owner_user_id = ?", [$user[0]->id]);
        if (empty($tenant)) return;

        $this->db->query("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$tenant[0]->id]);
    }

    private function handleSubscriptionPayment(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->query("SELECT * FROM users WHERE email = ?", [$email]);
        if (empty($user)) return;

        $tenant = $this->db->query("SELECT * FROM tenants WHERE owner_user_id = ?", [$user[0]->id]);
        if (empty($tenant)) return;

        $nextBilling = date('Y-m-d', strtotime('+30 days'));
        $this->db->query(
            "UPDATE tenants SET next_billing_date = ?, status = 'active' WHERE id = ?",
            [$nextBilling, $tenant[0]->id]
        );
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: PLAN MANAGEMENT
    // ═══════════════════════════════════════════════════════════

    public function currentPlan(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webapp = $this->db->query(
            "SELECT w.*, t.plan, t.plan_billing, t.status AS tenant_status, t.next_billing_date,
                    t.digistore_order_id, t.digistore_product_id, t.contract_signed_at
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ?",
            [$webappId]
        );

        if (empty($webapp)) {
            Response::error('WebApp nicht gefunden.', 404);
            return;
        }

        $webapp = $webapp[0];

        $features = $this->db->query(
            "SELECT feature, enabled, config FROM feature_flags WHERE webapp_id = ?",
            [$webappId]
        );

        $featureMap = [];
        foreach ($features as $f) {
            $featureMap[$f->feature] = [
                'enabled' => (bool) $f->enabled,
                'config'  => json_decode($f->config ?? '{}', true),
            ];
        }

        Response::success([
            'plan'              => $webapp->plan,
            'billing'           => $webapp->plan_billing,
            'status'            => $webapp->tenant_status,
            'next_billing_date' => $webapp->next_billing_date,
            'contract_signed'   => !empty($webapp->contract_signed_at),
            'features'          => $featureMap,
        ]);
    }

    public function availablePlans(): void
    {
        $plans = [
            [
                'id'       => 'starter',
                'name'     => 'Starter',
                'lifetime' => 499,
                'monthly'  => 49,
                'yearly'   => 468,
                'features' => $this->planFeatures['starter'],
                'highlights' => ['Community Feed', 'Video-Kurse', 'KI-Coach'],
            ],
            [
                'id'       => 'professional',
                'name'     => 'Professional',
                'lifetime' => 999,
                'monthly'  => 99,
                'yearly'   => 948,
                'features' => $this->planFeatures['professional'],
                'highlights' => ['Alles aus Starter', 'Webinare', 'VSLs', 'ContentFlow', 'Smart Booking'],
                'badge'    => 'Beliebteste Wahl',
            ],
            [
                'id'       => 'enterprise',
                'name'     => 'Enterprise',
                'lifetime' => 1999,
                'monthly'  => 199,
                'yearly'   => 1908,
                'features' => $this->planFeatures['enterprise'],
                'highlights' => ['Alles aus Professional', 'Smart CRM', 'Auto-Pilot', 'Priority Support'],
                'badge'    => 'Maximale Power',
            ],
        ];

        Response::success(['plans' => $plans]);
    }

    public function createCheckout(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $plan    = $data['plan'] ?? '';
        $billing = $data['billing'] ?? 'lifetime';

        if (!in_array($plan, ['starter', 'professional', 'enterprise'])) {
            Response::error('Ungültiger Plan.', 422);
            return;
        }

        if (!in_array($billing, ['lifetime', 'monthly', 'yearly'])) {
            Response::error('Ungültiges Billing-Intervall.', 422);
            return;
        }

        $setting = $this->db->query(
            "SELECT value FROM platform_settings WHERE `key` = ?",
            ["digistore_product_{$plan}_{$billing}"]
        );

        if (!empty($setting)) {
            $productId = $setting[0]->value;
            $checkoutUrl = "https://www.digistore24.com/product/{$productId}";

            $affiliateCode = $_GET['ref'] ?? $data['ref'] ?? null;
            if ($affiliateCode) {
                $checkoutUrl .= "?voucher={$affiliateCode}";
            }

            Response::success([
                'provider'     => 'digistore24',
                'checkout_url' => $checkoutUrl,
                'plan'         => $plan,
                'billing'      => $billing,
            ]);
            return;
        }

        Response::error('Kein Checkout für diesen Plan konfiguriert.', 422);
    }

    // ═══════════════════════════════════════════════════════════
    // SUPERADMIN: REVENUE DASHBOARD
    // ═══════════════════════════════════════════════════════════

    public function revenue(): void
    {
        $planStats = $this->db->query(
            "SELECT plan, plan_billing, COUNT(*) as count
             FROM tenants WHERE status = 'active'
             GROUP BY plan, plan_billing"
        );

        $mrr = 0;
        foreach ($planStats as $ps) {
            $prices = ['starter' => 49, 'professional' => 99, 'enterprise' => 199];
            if ($ps->plan_billing === 'monthly') {
                $mrr += ($prices[$ps->plan] ?? 0) * $ps->count;
            }
        }

        $lifetimeRevenue = $this->db->query(
            "SELECT SUM(CASE WHEN plan = 'starter' THEN 499
                              WHEN plan = 'professional' THEN 999
                              WHEN plan = 'enterprise' THEN 1999 ELSE 0 END) as total
             FROM tenants WHERE plan_billing = 'lifetime' AND status != 'suspended'"
        );

        $newTenants30d = $this->db->query(
            "SELECT COUNT(*) as cnt FROM tenants WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );

        $churn30d = $this->db->query(
            "SELECT COUNT(*) as cnt FROM tenants
             WHERE status = 'cancelled' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );

        $totals = $this->db->query(
            "SELECT COUNT(*) as total_tenants,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(CASE WHEN status = 'suspended' THEN 1 ELSE 0 END) as suspended,
                    SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
             FROM tenants"
        );

        Response::success([
            'mrr'              => $mrr,
            'arr'              => $mrr * 12,
            'lifetime_revenue' => (float) ($lifetimeRevenue[0]->total ?? 0),
            'plan_breakdown'   => $planStats,
            'new_tenants_30d'  => (int) ($newTenants30d[0]->cnt ?? 0),
            'churn_30d'        => (int) ($churn30d[0]->cnt ?? 0),
            'totals'           => $totals[0] ?? null,
        ]);
    }

    public function manualActivate(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $tenantId = (int) ($data['tenant_id'] ?? 0);
        $plan     = $data['plan'] ?? '';
        $billing  = $data['billing'] ?? 'lifetime';

        if (!$tenantId || !in_array($plan, ['starter', 'professional', 'enterprise'])) {
            Response::error('tenant_id und gültiger Plan erforderlich.', 422);
            return;
        }

        $this->activatePlan($tenantId, ['plan' => $plan, 'billing' => $billing], 'manual', 'superadmin');

        Response::success(['message' => "Tenant {$tenantId} auf {$plan} ({$billing}) aktiviert."]);
    }

    // ═══════════════════════════════════════════════════════════
    // HILFSFUNKTIONEN
    // ═══════════════════════════════════════════════════════════

    /**
     * Neuen Kunden aus Digistore24-Kauf anlegen.
     * Spalten gemäß DB-Schema: users(password, name), webapps(subdomain)
     */
    private function createCustomerFromPurchase(string $email, string $firstName, string $lastName, array $planInfo, string $orderId, string $productId): void
    {
        $fullName = trim("{$firstName} {$lastName}") ?: 'Neuer Kunde';
        $slug = strtolower(preg_replace('/[^a-z0-9]/', '', $firstName . $lastName)) ?: 'webapp' . time();

        // Tenant anlegen
        $this->db->query(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, status, digistore_order_id, digistore_product_id)
             VALUES (?, ?, ?, ?, 'active', ?, ?)",
            [$fullName, $slug, $planInfo['plan'], $planInfo['billing'], $orderId, $productId]
        );
        $tenantId = $this->db->lastInsertId();

        // User anlegen — Schema: users(tenant_id, email, password, name, role)
        $tempPassword = bin2hex(random_bytes(8));
        $this->db->query(
            "INSERT INTO users (tenant_id, email, password, name, role)
             VALUES (?, ?, ?, ?, 'admin')",
            [$tenantId, $email, password_hash($tempPassword, PASSWORD_BCRYPT), $fullName]
        );
        $userId = $this->db->lastInsertId();

        // Tenant owner setzen
        $this->db->query("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

        // WebApp anlegen — Schema: webapps(tenant_id, name, subdomain, status)
        $this->db->query(
            "INSERT INTO webapps (tenant_id, name, subdomain, status) VALUES (?, ?, ?, 'active')",
            [$tenantId, "{$firstName}'s WebApp", $slug]
        );
        $webappId = $this->db->lastInsertId();

        // Feature-Flags setzen
        $this->syncFeatureFlags($webappId, $planInfo['plan']);

        // Signup Credits
        $signupCredits = $this->db->query(
            "SELECT value FROM platform_settings WHERE `key` = 'signup_credits'"
        );
        $credits = (int) ($signupCredits[0]->value ?? 10);

        $this->db->query(
            "INSERT INTO user_credits (user_id, webapp_id, balance) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE balance = balance + ?",
            [$userId, $webappId, $credits, $credits]
        );

        // WebApp AI Settings + API Config Defaults anlegen
        $this->db->query("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);
        $this->db->query("INSERT IGNORE INTO webapp_api_configs (webapp_id) VALUES (?)", [$webappId]);

        // TODO: Password-Reset-Mail senden damit User Passwort setzen kann

        error_log("[Billing] New customer: {$email}, Tenant: {$tenantId}, WebApp: {$webappId}, Plan: {$planInfo['plan']}");
    }

    private function activatePlan(int $tenantId, array $planInfo, string $orderId = '', string $productId = ''): void
    {
        $updates = "plan = ?, plan_billing = ?, status = 'active'";
        $params = [$planInfo['plan'], $planInfo['billing']];

        if (!empty($orderId)) {
            $updates .= ", digistore_order_id = ?";
            $params[] = $orderId;
        }
        if (!empty($productId)) {
            $updates .= ", digistore_product_id = ?";
            $params[] = $productId;
        }

        if ($planInfo['billing'] !== 'lifetime') {
            $updates .= ", next_billing_date = ?";
            $params[] = date('Y-m-d', strtotime('+30 days'));
        }

        $params[] = $tenantId;
        $this->db->query("UPDATE tenants SET {$updates} WHERE id = ?", $params);

        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) {
            $this->syncFeatureFlags($wa->id, $planInfo['plan']);
        }
    }

    private function syncFeatureFlags(int $webappId, string $plan): void
    {
        $features = $this->planFeatures[$plan] ?? $this->planFeatures['starter'];

        foreach ($features as $feature => $enabled) {
            $this->db->query(
                "INSERT INTO feature_flags (webapp_id, feature, enabled)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE enabled = ?",
                [$webappId, $feature, (int) $enabled, (int) $enabled]
            );
        }
    }

    private function resolveProductPlan(string $productId): ?array
    {
        $settings = $this->db->query(
            "SELECT `key`, value FROM platform_settings WHERE `key` LIKE 'digistore_product_%'"
        );

        foreach ($settings as $s) {
            if ($s->value === $productId) {
                $parts = explode('_', str_replace('digistore_product_', '', $s->key));
                if (count($parts) >= 2) {
                    return ['plan' => $parts[0], 'billing' => $parts[1]];
                }
            }
        }

        return $this->productPlanMap[$productId] ?? null;
    }

    private function trackAffiliateConversion(string $affiliateVendorId, string $orderId, string $productId, float $amount): void
    {
        $affiliate = $this->db->query(
            "SELECT * FROM affiliates WHERE digistore_vendor_id = ? AND status = 'active'",
            [$affiliateVendorId]
        );

        if (empty($affiliate)) return;
        $affiliate = $affiliate[0];

        $commission = $amount * ($affiliate->commission_rate / 100);

        $this->db->query(
            "INSERT INTO affiliate_conversions (affiliate_id, digistore_order_id, product_id, sale_amount, commission_amount, status)
             VALUES (?, ?, ?, ?, ?, 'pending')",
            [$affiliate->id, $orderId, $productId, $amount, $commission]
        );

        $this->db->query(
            "UPDATE affiliates SET total_sales = total_sales + 1, total_earnings = total_earnings + ? WHERE id = ?",
            [$commission, $affiliate->id]
        );
    }

    private function verifyDigistoreSignature(array $data, string $ipnPassword): bool
    {
        if (empty($ipnPassword)) {
            error_log('[Billing] DIGISTORE_IPN_PASSWORD nicht konfiguriert — akzeptiere alle');
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);

        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') {
                $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
            }
        }

        $expectedSign = strtoupper(sha1($signString));
        return hash_equals($expectedSign, strtoupper($shaSign));
    }
}

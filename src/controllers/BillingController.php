<?php
/**
 * glulando.de — Billing Controller v2
 * 
 * UPDATE 01.03.2026:
 * - Pricing: Lifetime → Monatsabos
 *   B2B: starter(€199/250), pro(€299/500), business(€399/750), enterprise(individuell)
 *   B2C: Mitgliedschaft ab €49/Mo + Credits
 * - Stripe Subscription Checkout (B2B + B2C)
 * - Digistore24 IPN bleibt als Fallback
 * - Revenue-Berechnung auf neue Preise umgestellt
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BillingController
{
    private Database $db;

    // B2B Plans: Coaches, Kursersteller, Marketer
    private array $b2bPlans = [
        'starter'    => ['price' => 199, 'yearly' => 1990, 'limit' => 250,  'credits' => 500],
        'pro'        => ['price' => 299, 'yearly' => 2990, 'limit' => 500,  'credits' => 1500],
        'business'   => ['price' => 399, 'yearly' => 3990, 'limit' => 750,  'credits' => 3000],
        'enterprise' => ['price' => 0,   'yearly' => 0,    'limit' => 9999, 'credits' => 10000],
    ];

    // Feature-Flags pro Plan
    private array $planFeatures = [
        'starter' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => false, 'smart_crm' => false,
            'voice_clone' => false, 'auto_pilot' => false, 'custom_domain' => false,
        ],
        'pro' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => false, 'auto_pilot' => false, 'custom_domain' => true,
        ],
        'business' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => true, 'auto_pilot' => true, 'custom_domain' => true,
        ],
        'enterprise' => [
            'community_feed' => true, 'video_courses' => true, 'webinars' => true,
            'ki_coach' => true, 'onboarding_flow' => true, 'vsl' => true,
            'smart_booking' => true, 'contentflow' => true, 'smart_crm' => true,
            'voice_clone' => true, 'auto_pilot' => true, 'custom_domain' => true,
        ],
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // STRIPE SUBSCRIPTION CHECKOUT (B2B)
    // ═══════════════════════════════════════════════════════════

    /**
     * POST /api/v1/billing/checkout
     * Erstellt Stripe Checkout Session für B2B-Abo
     */
    public function createCheckout(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $plan    = $data['plan'] ?? '';
        $billing = $data['billing'] ?? 'monthly';

        if (!isset($this->b2bPlans[$plan]) || $plan === 'enterprise') {
            Response::error('Ungültiger Plan. Enterprise bitte per Kontakt.', 422);
            return;
        }

        if (!in_array($billing, ['monthly', 'yearly'])) {
            Response::error('Ungültiges Billing-Intervall.', 422);
            return;
        }

        $stripeKey = getenv('STRIPE_SECRET_KEY');
        if (empty($stripeKey)) {
            // Fallback: Digistore24
            $this->createDigistoreCheckout($plan, $billing, $data);
            return;
        }

        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) {
            Response::error('Nicht autorisiert.', 401);
            return;
        }

        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ?", [$authUser->sub]);
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);

        // Stripe Price ID aus subscription_plans laden
        $priceColumn = $billing === 'yearly' ? 'stripe_price_id_yearly' : 'stripe_price_id_monthly';
        $subPlan = $this->db->queryOne(
            "SELECT * FROM subscription_plans WHERE plan_key = ? AND active = 1",
            ["b2b_{$plan}"]
        );

        if (!$subPlan || empty($subPlan->$priceColumn)) {
            Response::error('Stripe-Preise noch nicht konfiguriert. Bitte Admin kontaktieren.', 422);
            return;
        }

        // Stripe Customer holen oder erstellen
        $customerId = $tenant->stripe_customer_id ?? null;
        if (!$customerId) {
            $customer = $this->stripePost('/customers', [
                'email' => $user->email,
                'name'  => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->name,
                'metadata[tenant_id]' => $tenant->id,
                'metadata[user_id]'   => $user->id,
            ], $stripeKey);

            if (!isset($customer['id'])) {
                Response::error('Stripe-Customer konnte nicht erstellt werden.', 500);
                return;
            }

            $customerId = $customer['id'];
            $this->db->execute(
                "UPDATE tenants SET stripe_customer_id = ? WHERE id = ?",
                [$customerId, $tenant->id]
            );
        }

        // Checkout Session erstellen (Subscription)
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = "{$protocol}://{$host}";

        $session = $this->stripePost('/checkout/sessions', [
            'customer'    => $customerId,
            'mode'        => 'subscription',
            'line_items[0][price]'    => $subPlan->$priceColumn,
            'line_items[0][quantity]' => 1,
            'success_url' => "{$baseUrl}/admin?checkout=success&plan={$plan}",
            'cancel_url'  => "{$baseUrl}/admin?checkout=cancelled",
            'metadata[tenant_id]'  => $tenant->id,
            'metadata[plan]'       => $plan,
            'metadata[billing]'    => $billing,
            'subscription_data[metadata][tenant_id]' => $tenant->id,
            'subscription_data[metadata][plan]'      => $plan,
            'allow_promotion_codes' => 'true',
        ], $stripeKey);

        if (!isset($session['url'])) {
            $error = $session['error']['message'] ?? 'Unbekannter Fehler';
            error_log("[Billing] Stripe Checkout Error: {$error}");
            Response::error('Checkout konnte nicht erstellt werden.', 500);
            return;
        }

        Response::success([
            'provider'     => 'stripe',
            'checkout_url' => $session['url'],
            'session_id'   => $session['id'],
            'plan'         => $plan,
            'billing'      => $billing,
        ]);
    }

    /**
     * POST /api/v1/billing/portal
     * Stripe Customer Portal für Abo-Verwaltung
     */
    public function customerPortal(): void
    {
        $stripeKey = getenv('STRIPE_SECRET_KEY');
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert.', 401); return; }

        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ?", [$authUser->sub]);
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);

        if (empty($tenant->stripe_customer_id)) {
            Response::error('Kein Stripe-Abo vorhanden.', 404);
            return;
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

        $portal = $this->stripePost('/billing_portal/sessions', [
            'customer'   => $tenant->stripe_customer_id,
            'return_url' => "{$protocol}://{$host}/admin/settings",
        ], $stripeKey);

        if (!isset($portal['url'])) {
            Response::error('Portal konnte nicht geöffnet werden.', 500);
            return;
        }

        Response::success(['portal_url' => $portal['url']]);
    }

    // ═══════════════════════════════════════════════════════════
    // STRIPE WEBHOOK
    // ═══════════════════════════════════════════════════════════

    /**
     * POST /api/webhooks/stripe
     */
    public function stripeWebhook(): void
    {
        $payload = file_get_contents('php://input');
        $sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
        $webhookSecret = getenv('STRIPE_WEBHOOK_SECRET');

        // Signatur verifizieren
        if (!empty($webhookSecret) && !$this->verifyStripeSignature($payload, $sigHeader, $webhookSecret)) {
            error_log('[Billing] Stripe Webhook: Ungültige Signatur');
            Response::error('Ungültige Signatur.', 400);
            return;
        }

        $event = json_decode($payload, true);
        $type = $event['type'] ?? '';
        $object = $event['data']['object'] ?? [];

        error_log("[Billing] Stripe Webhook: {$type}");

        switch ($type) {
            case 'checkout.session.completed':
                $this->handleStripeCheckoutCompleted($object);
                break;

            case 'customer.subscription.updated':
                $this->handleStripeSubscriptionUpdated($object);
                break;

            case 'customer.subscription.deleted':
                $this->handleStripeSubscriptionDeleted($object);
                break;

            case 'invoice.payment_succeeded':
                $this->handleStripeInvoicePaid($object);
                break;

            case 'invoice.payment_failed':
                $this->handleStripeInvoiceFailed($object);
                break;

            default:
                error_log("[Billing] Stripe Webhook: Unbehandelter Event '{$type}'");
        }

        // Audit
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address)
             VALUES (0, ?, 'stripe_event', 0, ?, ?)",
            ["stripe_{$type}", json_encode(['id' => $object['id'] ?? '', 'type' => $type]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        Response::success(['received' => true]);
    }

    private function handleStripeCheckoutCompleted(array $session): void
    {
        if (($session['mode'] ?? '') !== 'subscription') return;

        $tenantId = $session['metadata']['tenant_id'] ?? null;
        $plan = $session['metadata']['plan'] ?? 'starter';
        $billing = $session['metadata']['billing'] ?? 'monthly';
        $subscriptionId = $session['subscription'] ?? '';
        $customerId = $session['customer'] ?? '';

        if (!$tenantId) {
            error_log('[Billing] Stripe Checkout: tenant_id fehlt in metadata');
            return;
        }

        $planConfig = $this->b2bPlans[$plan] ?? $this->b2bPlans['starter'];

        $this->db->execute(
            "UPDATE tenants SET 
                plan = ?, plan_billing = ?, member_limit = ?, monthly_price_eur = ?,
                stripe_customer_id = ?, stripe_subscription_id = ?,
                subscription_status = 'active', status = 'active',
                next_billing_date = DATE_ADD(NOW(), INTERVAL ? DAY)
             WHERE id = ?",
            [
                $plan, $billing, $planConfig['limit'], $planConfig['price'],
                $customerId, $subscriptionId,
                $billing === 'yearly' ? 365 : 30,
                $tenantId
            ]
        );

        // Feature-Flags synchronisieren
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) {
            $this->syncFeatureFlags($wa->id, $plan);

            // WebApp billing sync
            $this->db->execute(
                "UPDATE webapps SET billing_plan = ?, billing_type = ?, billing_price = ? WHERE id = ?",
                [$plan, $billing, $planConfig['price'], $wa->id]
            );
        }

        // Monatliche Credits gutschreiben
        $this->creditMonthlyAllowance($tenantId, $planConfig['credits']);

        error_log("[Billing] Stripe Checkout OK: Tenant {$tenantId} → {$plan}/{$billing}");
    }

    private function handleStripeSubscriptionUpdated(array $sub): void
    {
        $tenantId = $sub['metadata']['tenant_id'] ?? null;
        if (!$tenantId) return;

        $status = $sub['status'] ?? '';
        $statusMap = [
            'active'   => 'active',
            'past_due' => 'past_due',
            'canceled' => 'cancelled',
            'trialing' => 'trialing',
            'unpaid'   => 'past_due',
        ];

        $glStatus = $statusMap[$status] ?? 'active';
        $this->db->execute(
            "UPDATE tenants SET subscription_status = ?, stripe_subscription_id = ? WHERE id = ?",
            [$glStatus, $sub['id'], $tenantId]
        );

        // Bei cancelled → Tenant am Ende der Periode sperren
        if ($status === 'canceled') {
            $periodEnd = $sub['current_period_end'] ?? null;
            if ($periodEnd) {
                $this->db->execute(
                    "UPDATE tenants SET next_billing_date = ? WHERE id = ?",
                    [date('Y-m-d', $periodEnd), $tenantId]
                );
            }
        }
    }

    private function handleStripeSubscriptionDeleted(array $sub): void
    {
        $tenantId = $sub['metadata']['tenant_id'] ?? null;
        if (!$tenantId) return;

        $this->db->execute(
            "UPDATE tenants SET subscription_status = 'cancelled', status = 'suspended', 
                    stripe_subscription_id = NULL WHERE id = ?",
            [$tenantId]
        );

        error_log("[Billing] Stripe Subscription gelöscht: Tenant {$tenantId}");
    }

    private function handleStripeInvoicePaid(array $invoice): void
    {
        $subscriptionId = $invoice['subscription'] ?? '';
        if (!$subscriptionId) return;

        $tenant = $this->db->queryOne(
            "SELECT * FROM tenants WHERE stripe_subscription_id = ?",
            [$subscriptionId]
        );
        if (!$tenant) return;

        $planConfig = $this->b2bPlans[$tenant->plan] ?? $this->b2bPlans['starter'];

        $this->db->execute(
            "UPDATE tenants SET subscription_status = 'active', status = 'active',
                    next_billing_date = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?",
            [$tenant->id]
        );

        // Monatliche Credits gutschreiben
        $this->creditMonthlyAllowance($tenant->id, $planConfig['credits']);

        error_log("[Billing] Invoice bezahlt: Tenant {$tenant->id}, +{$planConfig['credits']} Credits");
    }

    private function handleStripeInvoiceFailed(array $invoice): void
    {
        $subscriptionId = $invoice['subscription'] ?? '';
        if (!$subscriptionId) return;

        $tenant = $this->db->queryOne(
            "SELECT * FROM tenants WHERE stripe_subscription_id = ?",
            [$subscriptionId]
        );
        if (!$tenant) return;

        $this->db->execute(
            "UPDATE tenants SET subscription_status = 'past_due' WHERE id = ?",
            [$tenant->id]
        );

        error_log("[Billing] Invoice fehlgeschlagen: Tenant {$tenant->id}");
    }

    /**
     * Credits monatlich gutschreiben (pro Plan inkludiert)
     */
    private function creditMonthlyAllowance(int $tenantId, int $credits): void
    {
        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) {
            // Admin-User des Tenants finden
            $admin = $this->db->queryOne(
                "SELECT id FROM users WHERE tenant_id = ? AND role = 'admin' ORDER BY id LIMIT 1",
                [$tenantId]
            );
            if (!$admin) continue;

            $this->db->execute(
                "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used)
                 VALUES (?, ?, ?, 0, 0)
                 ON DUPLICATE KEY UPDATE balance = balance + ?",
                [$admin->id, $wa->id, $credits, $credits]
            );

            $currentBalance = $this->db->queryOne(
                "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
                [$admin->id, $wa->id]
            );

            $this->db->insert(
                "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
                 VALUES (?, ?, ?, 'plan_credits', ?, ?, NOW())",
                [
                    $admin->id, $wa->id, $credits,
                    "Monatliche Plan-Credits ({$credits})",
                    $currentBalance->balance ?? $credits
                ]
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    // DIGISTORE24 IPN WEBHOOK (Fallback)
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
            case 'subscription_payment':
                $this->handleDigistorePayment($data);
                break;
            case 'subscription_created':
            case 'subscription.created':
                $this->handleDigistoreSubscriptionCreated($data);
                break;
            case 'subscription_cancelled':
            case 'subscription.cancelled':
                $this->handleDigistoreSubscriptionCancelled($data);
                break;
            case 'refund':
                $this->handleDigistoreRefund($data);
                break;
        }

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
             VALUES (0, 'digistore24_ipn', 'order', 0, ?, ?, ?)",
            [json_encode(['order_id' => $orderId, 'event' => $event]), json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        Response::success(['message' => 'OK']);
    }

    private function handleDigistorePayment(array $data): void
    {
        $email = $data['email'] ?? '';
        $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';
        $amount = (float) ($data['billing_amount'] ?? 0);

        if (empty($email) || empty($productId)) return;

        $planInfo = $this->resolveProductPlan($productId);
        if (!$planInfo) {
            error_log("[Billing] Digistore: Unbekannte Product-ID '{$productId}'");
            return;
        }

        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ?", [$email]);
        if ($user) {
            $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
            if ($tenant) {
                $this->activatePlan($tenant->id, $planInfo, $orderId, $productId);
            }
        } else {
            $firstName = $data['address_first_name'] ?? '';
            $lastName = $data['address_last_name'] ?? '';
            $this->createCustomerFromPurchase($email, $firstName, $lastName, $planInfo, $orderId, $productId);
        }

        if (!empty($data['affiliate'])) {
            $this->trackAffiliateConversion($data['affiliate'], $orderId, $productId, $amount);
        }
    }

    private function handleDigistoreSubscriptionCreated(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ?", [$email]);
        if (!$user) return;
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
        if (!$tenant) return;

        $this->db->execute(
            "UPDATE tenants SET subscription_status = 'active', next_billing_date = DATE_ADD(NOW(), INTERVAL 30 DAY) WHERE id = ?",
            [$tenant->id]
        );
    }

    private function handleDigistoreSubscriptionCancelled(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ?", [$email]);
        if (!$user) return;
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
        if (!$tenant) return;

        $this->db->execute(
            "UPDATE tenants SET subscription_status = 'cancelled' WHERE id = ?",
            [$tenant->id]
        );
    }

    private function handleDigistoreRefund(array $data): void
    {
        $email = $data['email'] ?? '';
        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ?", [$email]);
        if (!$user) return;
        $tenant = $this->db->queryOne("SELECT * FROM tenants WHERE owner_user_id = ?", [$user->id]);
        if (!$tenant) return;

        $this->db->execute("UPDATE tenants SET status = 'suspended' WHERE id = ?", [$tenant->id]);
    }

    // ═══════════════════════════════════════════════════════════
    // PLAN INFO ENDPOINTS
    // ═══════════════════════════════════════════════════════════

    public function currentPlan(): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $webapp = $this->db->queryOne(
            "SELECT w.*, t.plan, t.plan_billing, t.member_limit, t.monthly_price_eur,
                    t.subscription_status, t.status AS tenant_status, t.next_billing_date,
                    t.stripe_subscription_id, t.contract_signed_at
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?",
            [$webappId]
        );

        if (!$webapp) { Response::error('WebApp nicht gefunden.', 404); return; }

        $features = $this->db->query(
            "SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?", [$webappId]
        );
        $featureMap = [];
        foreach ($features as $f) { $featureMap[$f->feature] = (bool) $f->enabled; }

        $memberCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'member'",
            [$webappId]
        );

        Response::success([
            'plan'                => $webapp->plan,
            'billing'             => $webapp->plan_billing,
            'member_limit'        => (int) $webapp->member_limit,
            'member_count'        => (int) ($memberCount->cnt ?? 0),
            'monthly_price'       => (float) $webapp->monthly_price_eur,
            'subscription_status' => $webapp->subscription_status ?? 'active',
            'next_billing_date'   => $webapp->next_billing_date,
            'has_stripe'          => !empty($webapp->stripe_subscription_id),
            'contract_signed'     => !empty($webapp->contract_signed_at),
            'features'            => $featureMap,
        ]);
    }

    public function availablePlans(): void
    {
        $plans = $this->db->query(
            "SELECT * FROM subscription_plans WHERE target_audience = 'b2b' AND active = 1 ORDER BY sort_order"
        );

        $result = [];
        foreach ($plans as $p) {
            $features = json_decode($p->features ?? '{}', true);
            $result[] = [
                'key'          => $p->plan_key,
                'name'         => $p->name,
                'monthly'      => (float) $p->price_monthly_eur,
                'yearly'       => (float) ($p->price_yearly_eur ?? 0),
                'member_limit' => (int) $p->member_limit,
                'credits'      => (int) $p->credits_included_monthly,
                'features'     => $features,
                'badge'        => $p->badge_text,
                'is_custom'    => (bool) $p->is_custom_pricing,
            ];
        }

        Response::success(['plans' => $result]);
    }

    // ═══════════════════════════════════════════════════════════
    // SUPERADMIN: REVENUE DASHBOARD
    // ═══════════════════════════════════════════════════════════

    public function revenue(): void
    {
        $planStats = $this->db->query(
            "SELECT plan, plan_billing, subscription_status, COUNT(*) as count, 
                    SUM(monthly_price_eur) as plan_mrr
             FROM tenants WHERE status = 'active'
             GROUP BY plan, plan_billing, subscription_status"
        );

        $mrr = 0;
        foreach ($planStats as $ps) {
            if ($ps->subscription_status === 'active') {
                if ($ps->plan_billing === 'yearly') {
                    $mrr += ($ps->plan_mrr ?? 0); // yearly wird als monatlich angezeigt
                } else {
                    $mrr += ($ps->plan_mrr ?? 0);
                }
            }
        }

        $totalRevenue = $this->db->queryOne(
            "SELECT SUM(monthly_price_eur) as total FROM tenants WHERE subscription_status = 'active'"
        );

        $newTenants30d = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM tenants WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        $churn30d = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM tenants WHERE subscription_status = 'cancelled' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );

        $payingCustomers = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM tenants WHERE subscription_status = 'active' AND monthly_price_eur > 0"
        );

        // Letzte Transaktionen (aus Audit-Log)
        $transactions = $this->db->query(
            "SELECT a.created_at, a.new_value, t.name as tenant_name, t.plan
             FROM audit_log a
             LEFT JOIN tenants t ON JSON_EXTRACT(a.new_value, '$.tenant_id') = t.id
             WHERE a.action LIKE 'stripe_%' OR a.action = 'digistore24_ipn'
             ORDER BY a.created_at DESC LIMIT 20"
        );

        Response::success([
            'mrr'               => (float) $mrr,
            'arr'               => (float) $mrr * 12,
            'total'             => (float) ($totalRevenue->total ?? 0),
            'paying_customers'  => (int) ($payingCustomers->cnt ?? 0),
            'plan_breakdown'    => $planStats,
            'new_tenants_30d'   => (int) ($newTenants30d->cnt ?? 0),
            'churn_30d'         => (int) ($churn30d->cnt ?? 0),
            'recent_transactions' => $transactions,
        ]);
    }

    public function manualActivate(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $tenantId = (int) ($data['tenant_id'] ?? 0);
        $plan = $data['plan'] ?? '';

        if (!$tenantId || !isset($this->b2bPlans[$plan])) {
            Response::error('tenant_id und gültiger Plan erforderlich.', 422);
            return;
        }

        $this->activatePlan($tenantId, ['plan' => $plan, 'billing' => 'monthly']);
        Response::success(['message' => "Tenant {$tenantId} auf {$plan} aktiviert."]);
    }

    // ═══════════════════════════════════════════════════════════
    // HILFSFUNKTIONEN
    // ═══════════════════════════════════════════════════════════

    private function createCustomerFromPurchase(string $email, string $firstName, string $lastName, array $planInfo, string $orderId, string $productId): void
    {
        $fullName = trim("{$firstName} {$lastName}") ?: 'Neuer Kunde';
        $slug = strtolower(preg_replace('/[^a-z0-9]/', '', $firstName . $lastName)) ?: 'webapp' . time();
        $plan = $planInfo['plan'];
        $planConfig = $this->b2bPlans[$plan] ?? $this->b2bPlans['starter'];

        $tenantId = $this->db->insert(
            "INSERT INTO tenants (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                    status, subscription_status, digistore_order_id, digistore_product_id)
             VALUES (?, ?, ?, ?, ?, ?, 'active', 'active', ?, ?)",
            [$fullName, $slug, $plan, $planInfo['billing'] ?? 'monthly',
             $planConfig['limit'], $planConfig['price'], $orderId, $productId]
        );

        $tempPassword = bin2hex(random_bytes(8));
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'admin', 'active', NOW())",
            [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
        );

        $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

        $webappId = $this->db->insert(
            "INSERT INTO webapps (tenant_id, name, subdomain, billing_plan, billing_type, billing_price, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')",
            [$tenantId, "{$firstName}'s Community", $slug, $plan, $planInfo['billing'] ?? 'monthly', $planConfig['price']]
        );

        $this->syncFeatureFlags($webappId, $plan);
        $this->creditMonthlyAllowance($tenantId, $planConfig['credits']);

        $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);

        error_log("[Billing] New customer: {$email}, Tenant: {$tenantId}, Plan: {$plan}");
    }

    private function activatePlan(int $tenantId, array $planInfo, string $orderId = '', string $productId = ''): void
    {
        $plan = $planInfo['plan'];
        $billing = $planInfo['billing'] ?? 'monthly';
        $planConfig = $this->b2bPlans[$plan] ?? $this->b2bPlans['starter'];

        $sets = ['plan = ?', 'plan_billing = ?', 'member_limit = ?', 'monthly_price_eur = ?',
                 'subscription_status = ?', 'status = ?', 'next_billing_date = DATE_ADD(NOW(), INTERVAL 30 DAY)'];
        $params = [$plan, $billing, $planConfig['limit'], $planConfig['price'], 'active', 'active'];

        if ($orderId) { $sets[] = 'digistore_order_id = ?'; $params[] = $orderId; }
        if ($productId) { $sets[] = 'digistore_product_id = ?'; $params[] = $productId; }

        $params[] = $tenantId;
        $this->db->execute("UPDATE tenants SET " . implode(', ', $sets) . " WHERE id = ?", $params);

        $webapps = $this->db->query("SELECT id FROM webapps WHERE tenant_id = ?", [$tenantId]);
        foreach ($webapps as $wa) {
            $this->syncFeatureFlags($wa->id, $plan);
            $this->db->execute(
                "UPDATE webapps SET billing_plan = ?, billing_type = ?, billing_price = ? WHERE id = ?",
                [$plan, $billing, $planConfig['price'], $wa->id]
            );
        }
    }

    private function syncFeatureFlags(int $webappId, string $plan): void
    {
        $features = $this->planFeatures[$plan] ?? $this->planFeatures['starter'];
        foreach ($features as $feature => $enabled) {
            $this->db->execute(
                "INSERT INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE enabled = ?",
                [$webappId, $feature, (int) $enabled, (int) $enabled]
            );
        }
    }

    private function resolveProductPlan(string $productId): ?array
    {
        $mapping = $this->db->queryOne(
            "SELECT * FROM digistore_product_mappings WHERE digistore_product_id = ? AND active = 1",
            [$productId]
        );
        if ($mapping) {
            return ['plan' => $mapping->plan, 'billing' => $mapping->billing_type ?? 'monthly'];
        }

        $settings = $this->db->query(
            "SELECT `key`, value FROM platform_settings WHERE `key` LIKE 'digistore_product_%'"
        );
        foreach ($settings as $s) {
            if ($s->value === $productId) {
                $parts = explode('_', str_replace('digistore_product_', '', $s->key));
                if (count($parts) >= 2) return ['plan' => $parts[0], 'billing' => $parts[1]];
            }
        }
        return null;
    }

    private function createDigistoreCheckout(string $plan, string $billing, array $data): void
    {
        $setting = $this->db->queryOne(
            "SELECT value FROM platform_settings WHERE `key` = ?",
            ["digistore_product_{$plan}_{$billing}"]
        );
        if ($setting) {
            $url = "https://www.digistore24.com/product/{$setting->value}";
            if (!empty($data['ref'])) $url .= "?voucher={$data['ref']}";
            Response::success(['provider' => 'digistore24', 'checkout_url' => $url, 'plan' => $plan, 'billing' => $billing]);
        } else {
            Response::error('Kein Checkout konfiguriert.', 422);
        }
    }

    private function trackAffiliateConversion(string $affiliateId, string $orderId, string $productId, float $amount): void
    {
        $affiliate = $this->db->queryOne(
            "SELECT * FROM affiliates WHERE (digistore_vendor_id = ? OR affiliate_code = ?) AND status = 'active'",
            [$affiliateId, $affiliateId]
        );
        if (!$affiliate) return;

        $commission = $amount * ($affiliate->commission_rate / 100);
        $this->db->insert(
            "INSERT INTO affiliate_conversions (affiliate_id, digistore_order_id, product_id, sale_amount, commission_amount, status)
             VALUES (?, ?, ?, ?, ?, 'pending')",
            [$affiliate->id, $orderId, $productId, $amount, $commission]
        );
        $this->db->execute(
            "UPDATE affiliates SET total_sales = total_sales + 1, total_earnings = total_earnings + ? WHERE id = ?",
            [$commission, $affiliate->id]
        );
    }

    // ═══════════════════════════════════════════════════════════
    // STRIPE & DIGISTORE HELPERS
    // ═══════════════════════════════════════════════════════════

    private function stripePost(string $endpoint, array $data, string $key): array
    {
        $ch = curl_init("https://api.stripe.com/v1{$endpoint}");
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ["Authorization: Bearer {$key}"],
            CURLOPT_TIMEOUT        => 30,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        return json_decode($body, true) ?? [];
    }

    private function verifyStripeSignature(string $payload, string $sigHeader, string $secret): bool
    {
        $elements = explode(',', $sigHeader);
        $timestamp = null;
        $signatures = [];

        foreach ($elements as $el) {
            $parts = explode('=', $el, 2);
            if (count($parts) !== 2) continue;
            if (trim($parts[0]) === 't') $timestamp = trim($parts[1]);
            if (trim($parts[0]) === 'v1') $signatures[] = trim($parts[1]);
        }

        if (!$timestamp || empty($signatures)) return false;

        // Toleranz: 5 Minuten
        if (abs(time() - (int) $timestamp) > 300) return false;

        $signedPayload = "{$timestamp}.{$payload}";
        $expected = hash_hmac('sha256', $signedPayload, $secret);

        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) return true;
        }
        return false;
    }

    private function verifyDigistoreSignature(array $data, string $ipnPassword): bool
    {
        if (empty($ipnPassword)) return true;

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);
        ksort($data);

        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}
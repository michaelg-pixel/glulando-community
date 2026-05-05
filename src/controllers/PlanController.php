<?php
/**
 * glulando.de — PlanController v2.3
 * Feature-Gating + Access-Settings + Feature-Toggles
 *
 * v2.3 05.05.2026: Conflict-Check in updateAccess — verhindert dass dieselbe
 *       DS24-Produkt-ID in zwei Communities des gleichen Admins (primary +
 *       additional via parent_tenant_id) gleichzeitig genutzt wird. Verhindert
 *       falschen IPN-Match bei Multi-Community-Setup.
 * FIX v2.1 03.03.2026: SIDEBAR_MAP korrigiert
 * FIX v2.2 03.03.2026: Alle 6 fehlenden Seiten erstellt → null durch echte Routen ersetzt
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Middleware\PlanGuard;

class PlanController
{
    private Database $db;

    private const PLANS = [
        'free'       => ['name' => 'Free',         'price_monthly' => 0,   'price_yearly' => 0,    'member_limit' => 50,     'credits_monthly' => 0,     'badge_color' => '#6B7280', 'description' => 'Kostenlos starten — ideal zum Testen'],
        'starter'    => ['name' => 'Starter',       'price_monthly' => 199, 'price_yearly' => 1990, 'member_limit' => 250,    'credits_monthly' => 500,   'badge_color' => '#3B82F6', 'description' => 'Community, Kurse, KI-Agent, Webinare, VSL, Booking'],
        'pro'        => ['name' => 'Professional',  'price_monthly' => 299, 'price_yearly' => 2990, 'member_limit' => 500,    'credits_monthly' => 1500,  'badge_color' => '#8B5CF6', 'description' => '+ ContentFlow, SmartCRM, Custom Domain, Voice Clone'],
        'business'   => ['name' => 'Business',      'price_monthly' => 399, 'price_yearly' => 3990, 'member_limit' => 750,    'credits_monthly' => 3000,  'badge_color' => '#F59E0B', 'description' => '+ Auto-Pilot, alle Features, Priority Support'],
        'enterprise' => ['name' => 'Enterprise',    'price_monthly' => 0,   'price_yearly' => 0,    'member_limit' => 999999, 'credits_monthly' => 10000, 'badge_color' => '#EF4444', 'description' => 'Alles + dedizierter Support + White-Label'],
    ];

    private const FEATURE_GROUPS = [
        'community' => ['label' => 'Community & Engagement', 'icon' => 'users',     'features' => ['community_feed', 'gamification', 'buddy_system']],
        'content'   => ['label' => 'Content & Kurse',        'icon' => 'book-open',  'features' => ['video_courses', 'webinars', 'vsl', 'landing_pages']],
        'ki'        => ['label' => 'KI & Automatisierung',   'icon' => 'cpu',        'features' => ['ki_coach', 'ai_agent', 'voice_clone', 'auto_pilot', 'contentflow']],
        'business'  => ['label' => 'Business Tools',         'icon' => 'briefcase',  'features' => ['smart_crm', 'smart_booking', 'email_automation', 'affiliate_system']],
        'advanced'  => ['label' => 'Erweitert',              'icon' => 'settings',   'features' => ['custom_domain', 'rag_knowledge', 'advanced_analytics', 'support_system', 'onboarding_flow', 'white_label']],
    ];

    // v2.2: Alle Features haben jetzt eine eigene Admin-Seite
    private const SIDEBAR_MAP = [
        'community_feed'     => '/feed',
        'gamification'       => '/admin/gamification',
        'buddy_system'       => '/admin/buddy-system',
        'video_courses'      => '/admin/courses',
        'webinars'           => '/admin/webinars',
        'vsl'                => '/admin/vsls',
        'landing_pages'      => '/admin/landing-pages',
        'ki_coach'           => '/admin/settings#ai',
        'ai_agent'           => '/admin/settings#ai',
        'voice_clone'        => '/admin/settings#ai',
        'auto_pilot'         => '/admin/auto-pilot',
        'contentflow'        => '/admin/content',
        'smart_crm'          => '/crm',
        'smart_booking'      => '/admin/booking',
        'email_automation'   => '/admin/settings#notifications',
        'affiliate_system'   => '/admin/affiliates',
        'custom_domain'      => '/admin/domains',
        'rag_knowledge'      => '/admin/rag',
        'advanced_analytics' => '/admin/analytics',
        'support_system'     => '/admin/support',
        'onboarding_flow'    => '/admin/onboarding',
        'white_label'        => '/admin/white-label',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // GET /admin/plan/current — Aktueller Plan + Nutzung
    // ═══════════════════════════════════════════════════════════
    public function current(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        $webapp = $this->db->queryOne(
            "SELECT w.billing_plan, w.member_limit, t.plan, t.stripe_customer_id, t.stripe_subscription_id, t.subscription_status, t.trial_ends_at
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?",
            [$webappId]
        );
        if (!$webapp) { Response::error('WebApp nicht gefunden.', 404); return; }

        $plan = $webapp->billing_plan ?: $webapp->plan ?: 'free';
        $pc = self::PLANS[$plan] ?? self::PLANS['free'];
        $mc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tenantId]);
        $credits = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);

        $features = PlanGuard::getAllFeatures($webappId);
        $enabled = 0; $total = 0;
        foreach ($features as $f) { $total++; if ($f['enabled']) $enabled++; }

        $planOrder = ['free', 'starter', 'pro', 'business', 'enterprise'];
        $currentIdx = array_search($plan, $planOrder);
        $upgrades = [];
        foreach ($planOrder as $idx => $pKey) {
            if ($idx > $currentIdx && $pKey !== 'enterprise') {
                $p = self::PLANS[$pKey];
                $upgrades[] = ['plan' => $pKey, 'name' => $p['name'], 'price_monthly' => $p['price_monthly'], 'price_yearly' => $p['price_yearly'], 'member_limit' => $p['member_limit'], 'credits' => $p['credits_monthly'], 'badge_color' => $p['badge_color'], 'description' => $p['description']];
            }
        }

        Response::success([
            'plan' => ['key' => $plan, 'name' => $pc['name'], 'price_monthly' => $pc['price_monthly'], 'badge_color' => $pc['badge_color'], 'description' => $pc['description'], 'member_limit' => $webapp->member_limit ?: $pc['member_limit'], 'credits_monthly' => $pc['credits_monthly']],
            'usage' => ['members' => (int)($mc->cnt ?? 0), 'member_limit' => (int)($webapp->member_limit ?: $pc['member_limit']), 'member_percent' => $pc['member_limit'] > 0 ? round(($mc->cnt ?? 0) / ($webapp->member_limit ?: $pc['member_limit']) * 100, 1) : 0, 'credits_balance' => (int)($credits->balance ?? 0), 'features_enabled' => $enabled, 'features_total' => $total],
            'subscription' => ['status' => $webapp->subscription_status ?? 'none', 'stripe_customer' => !empty($webapp->stripe_customer_id), 'trial_ends_at' => $webapp->trial_ends_at],
            'upgrades' => $upgrades,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // GET /admin/plan/features — Alle Features mit Status
    // ═══════════════════════════════════════════════════════════
    public function features(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $webapp = $this->db->queryOne("SELECT billing_plan FROM webapps WHERE id = ?", [$webappId]);
        $plan = $webapp->billing_plan ?? 'free';

        $allFeatures = PlanGuard::getAllFeatures($webappId);
        $featureMap = [];
        foreach ($allFeatures as $f) { $featureMap[$f['feature']] = $f; }

        $usageCounts = $this->getUsageCounts($webappId);

        $grouped = [];
        foreach (self::FEATURE_GROUPS as $groupKey => $group) {
            $items = [];
            foreach ($group['features'] as $fk) {
                $f = $featureMap[$fk] ?? null;
                if (!$f) continue;
                $item = ['feature' => $fk, 'name' => $f['name'], 'enabled' => $f['enabled'], 'overridden' => $f['overridden'], 'required_plan' => $f['required_plan'], 'limit' => $f['limit'], 'usage' => $usageCounts[$fk] ?? null, 'sidebar_route' => self::SIDEBAR_MAP[$fk] ?? null, 'locked' => !$f['enabled'], 'upgrade_plan' => !$f['enabled'] ? $f['required_plan'] : null];
                if ($f['limit'] !== null && isset($usageCounts[$fk])) {
                    $item['limit_reached'] = $usageCounts[$fk] >= (int)$f['limit'];
                    $item['limit_percent'] = $f['limit'] > 0 ? round($usageCounts[$fk] / (int)$f['limit'] * 100, 1) : 0;
                }
                $items[] = $item;
            }
            $grouped[] = ['key' => $groupKey, 'label' => $group['label'], 'icon' => $group['icon'], 'features' => $items];
        }

        Response::success(['plan' => $plan, 'plan_name' => self::PLANS[$plan]['name'] ?? ucfirst($plan), 'groups' => $grouped, 'plans' => self::PLANS]);
    }

    // ═══════════════════════════════════════════════════════════
    // PATCH /admin/plan/features/{feature} — Feature Toggle
    // ═══════════════════════════════════════════════════════════
    public function toggleFeature(string $feature): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $enabled = isset($data['enabled']) ? (int)(bool)$data['enabled'] : null;

        if ($enabled === null) { Response::error('enabled (true/false) erforderlich.', 422); return; }

        $exists = $this->db->queryOne("SELECT id FROM plan_feature_defaults WHERE feature = ? LIMIT 1", [$feature]);
        if (!$exists) { Response::error("Feature '{$feature}' nicht gefunden.", 404); return; }

        $this->db->query(
            "INSERT INTO feature_flags (webapp_id, feature, enabled) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)",
            [$webappId, $feature, $enabled]
        );

        Response::success(['feature' => $feature, 'enabled' => (bool)$enabled, 'message' => $enabled ? "'{$feature}' aktiviert." : "'{$feature}' deaktiviert."]);
    }

    // ═══════════════════════════════════════════════════════════
    // GET /admin/plan/access — Access-Settings laden
    // ═══════════════════════════════════════════════════════════
    public function getAccess(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $settings = $this->db->queryOne("SELECT * FROM webapp_access_settings WHERE webapp_id = ?", [$webappId]);

        if (!$settings) {
            $this->db->query(
                "INSERT INTO webapp_access_settings (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id",
                [$webappId]
            );
            $settings = $this->db->queryOne("SELECT * FROM webapp_access_settings WHERE webapp_id = ?", [$webappId]);
        }

        Response::success(['access' => [
            'registration_mode'           => $settings->registration_mode ?? 'open',
            'free_member_enabled'         => (bool)($settings->free_member_enabled ?? true),
            'free_member_chat_limit'      => (int)($settings->free_member_chat_limit ?? 5),
            'free_member_credits'         => (int)($settings->free_member_credits ?? 10),
            'public_webinar_pages'        => (bool)($settings->public_webinar_pages ?? true),
            'public_vsl_pages'            => (bool)($settings->public_vsl_pages ?? true),
            'public_landing_pages'        => (bool)($settings->public_landing_pages ?? true),
            'public_register_page'        => (bool)($settings->public_register_page ?? true),
            'member_paid_enabled'         => (bool)($settings->member_paid_enabled ?? false),
            'member_price_monthly'        => $settings->member_price_monthly ? (float)$settings->member_price_monthly : null,
            'member_premium_price_monthly' => $settings->member_premium_price_monthly ? (float)$settings->member_premium_price_monthly : null,
            'member_payment_provider'     => $settings->member_payment_provider,
            'member_digistore_product_id' => $settings->member_digistore_product_id,
            'member_stripe_price_id'      => $settings->member_stripe_price_id,
            'double_opt_in_required'      => (bool)($settings->double_opt_in_required ?? true),
        ]]);
    }

    // ═══════════════════════════════════════════════════════════
    // PATCH /admin/plan/access — Access-Settings speichern
    // v2.3: + Conflict-Check fuer DS24-Produkt-ID across Tenant-Tree
    // ═══════════════════════════════════════════════════════════
    public function updateAccess(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        // v2.3: Conflict-Check — Produkt-ID darf nicht in anderer Community des gleichen Admins existieren
        $dsId = trim((string)($data['member_digistore_product_id'] ?? ''));
        $paid = !empty($data['member_paid_enabled']);
        if ($paid && $dsId !== '') {
            $tenantId = (int)($GLOBALS['tenant_id'] ?? 0);
            $tenant = $this->db->queryOne(
                "SELECT IFNULL(parent_tenant_id, id) AS primary_id FROM tenants WHERE id = ?",
                [$tenantId]
            );
            if ($tenant) {
                $primaryId = (int)$tenant->primary_id;
                $conflict = $this->db->queryOne(
                    "SELECT w.subdomain, w.name FROM webapp_access_settings was
                     JOIN webapps w ON w.id = was.webapp_id
                     JOIN tenants t ON t.id = w.tenant_id
                     WHERE was.member_digistore_product_id = ?
                       AND was.webapp_id != ?
                       AND was.member_paid_enabled = 1
                       AND (t.id = ? OR t.parent_tenant_id = ?)
                     LIMIT 1",
                    [$dsId, $webappId, $primaryId, $primaryId]
                );
                if ($conflict) {
                    $sub = $conflict->subdomain ? ($conflict->subdomain . '.glulando.de') : 'einer anderen Community';
                    Response::error(
                        "Diese DS24-Produkt-ID wird bereits in deiner Community \"{$conflict->name}\" ({$sub}) verwendet. Lege fuer jede Community ein eigenes DS24-Produkt an.",
                        422
                    );
                    return;
                }
            }
        }

        $this->db->query(
            "INSERT INTO webapp_access_settings (webapp_id) VALUES (?) ON DUPLICATE KEY UPDATE webapp_id = webapp_id",
            [$webappId]
        );

        $allowed = [
            'registration_mode', 'free_member_enabled', 'free_member_chat_limit', 'free_member_credits',
            'public_webinar_pages', 'public_vsl_pages', 'public_landing_pages', 'public_register_page',
            'member_paid_enabled', 'member_price_monthly', 'member_premium_price_monthly',
            'member_payment_provider', 'member_digistore_product_id', 'member_stripe_price_id',
            'double_opt_in_required',
        ];

        $updates = []; $params = [];
        foreach ($data as $key => $value) {
            if (!in_array($key, $allowed)) continue;
            if ($key === 'registration_mode' && !in_array($value, ['open', 'invite_only', 'funnel_only', 'closed'])) continue;
            if ($key === 'member_payment_provider' && $value !== null && !in_array($value, ['stripe', 'digistore24'])) continue;
            if (in_array($key, ['free_member_enabled', 'public_webinar_pages', 'public_vsl_pages', 'public_landing_pages', 'public_register_page', 'member_paid_enabled', 'double_opt_in_required'])) {
                $value = (int)(bool)$value;
            }
            if (in_array($key, ['free_member_chat_limit', 'free_member_credits'])) {
                $value = max(0, (int)$value);
            }
            $updates[] = "`{$key}` = ?";
            $params[] = $value;
        }

        if (empty($updates)) { Response::error('Keine gueltigen Felder angegeben.', 422); return; }

        $params[] = $webappId;
        $this->db->query("UPDATE webapp_access_settings SET " . implode(', ', $updates) . " WHERE webapp_id = ?", $params);

        Response::success(['message' => 'Zugangs-Einstellungen gespeichert.', 'updated_fields' => count($updates)]);
    }

    // ═══════════════════════════════════════════════════════════
    // POST /admin/plan/check — Einzelfeature-Check
    // ═══════════════════════════════════════════════════════════
    public function check(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $feature = $data['feature'] ?? '';
        if (empty($feature)) { Response::error('Feature-Name erforderlich.', 422); return; }

        $result = PlanGuard::check($feature, $webappId);
        if ($result['allowed']) {
            Response::success(['allowed' => true, 'feature' => $feature, 'limit' => $result['limit'] ?? null]);
        } else {
            $rp = $result['required_plan'] ?? 'starter';
            $pc = self::PLANS[$rp] ?? self::PLANS['starter'];
            Response::success(['allowed' => false, 'feature' => $feature, 'current_plan' => $result['current_plan'] ?? 'free', 'required_plan' => $rp, 'upgrade' => ['plan' => $rp, 'name' => $pc['name'], 'price_monthly' => $pc['price_monthly'], 'badge_color' => $pc['badge_color']]]);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // GET /admin/plan/usage
    // ═══════════════════════════════════════════════════════════
    public function usage(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];
        $webapp = $this->db->queryOne("SELECT billing_plan, member_limit FROM webapps WHERE id = ?", [$webappId]);
        $plan = $webapp->billing_plan ?? 'free';
        $pc = self::PLANS[$plan] ?? self::PLANS['free'];
        $usageCounts = $this->getUsageCounts($webappId);
        $mc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role IN ('member','free')", [$tenantId]);

        $features = PlanGuard::getAllFeatures($webappId);
        $limited = [];
        foreach ($features as $f) {
            if ($f['limit'] !== null) {
                $usage = $usageCounts[$f['feature']] ?? 0;
                $limited[] = ['feature' => $f['feature'], 'name' => $f['name'], 'usage' => $usage, 'limit' => (int)$f['limit'], 'percent' => $f['limit'] > 0 ? round($usage / (int)$f['limit'] * 100, 1) : 0, 'reached' => $usage >= (int)$f['limit']];
            }
        }
        Response::success(['members' => ['current' => (int)($mc->cnt ?? 0), 'limit' => (int)($webapp->member_limit ?: $pc['member_limit'])], 'features' => $limited]);
    }

    private function getUsageCounts(int $webappId): array
    {
        $counts = [];
        $tables = ['video_courses' => "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?", 'webinars' => "SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?", 'vsl' => "SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?", 'landing_pages' => "SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id = ?", 'custom_domain' => "SELECT COUNT(*) as cnt FROM custom_domains WHERE webapp_id = ?"];
        foreach ($tables as $feature => $sql) {
            try { $r = $this->db->queryOne($sql, [$webappId]); $counts[$feature] = (int)($r->cnt ?? 0); } catch (\Exception $e) { $counts[$feature] = 0; }
        }
        return $counts;
    }
}

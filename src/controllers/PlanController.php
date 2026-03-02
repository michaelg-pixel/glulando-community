<?php
/**
 * glulando.de — PlanController
 * Feature-Gating Endpoints für Admin-Dashboard.
 *
 * Liefert dem Frontend alle Infos über:
 * - Aktueller Plan + Limits
 * - Welche Features freigeschaltet / gesperrt sind
 * - Nutzung vs. Limits pro Feature
 * - Upgrade-Optionen mit Preisen
 *
 * Nutzt PlanGuard::getAllFeatures() + PlanGuard::check() intern.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Middleware\PlanGuard;

class PlanController
{
    private Database $db;

    // Plan-Konfiguration (zentral, Single Source of Truth)
    private const PLANS = [
        'free' => [
            'name'           => 'Free',
            'price_monthly'  => 0,
            'price_yearly'   => 0,
            'member_limit'   => 50,
            'credits_monthly' => 0,
            'badge_color'    => '#6B7280',
            'description'    => 'Kostenlos starten — ideal zum Testen',
        ],
        'starter' => [
            'name'           => 'Starter',
            'price_monthly'  => 199,
            'price_yearly'   => 1990,
            'member_limit'   => 250,
            'credits_monthly' => 500,
            'badge_color'    => '#3B82F6',
            'description'    => 'Community, Kurse, KI-Agent, Webinare, VSL, Booking',
        ],
        'pro' => [
            'name'           => 'Professional',
            'price_monthly'  => 299,
            'price_yearly'   => 2990,
            'member_limit'   => 500,
            'credits_monthly' => 1500,
            'badge_color'    => '#8B5CF6',
            'description'    => '+ ContentFlow, SmartCRM, Custom Domain, Voice Clone',
        ],
        'business' => [
            'name'           => 'Business',
            'price_monthly'  => 399,
            'price_yearly'   => 3990,
            'member_limit'   => 750,
            'credits_monthly' => 3000,
            'badge_color'    => '#F59E0B',
            'description'    => '+ Auto-Pilot, alle Features, Priority Support',
        ],
        'enterprise' => [
            'name'           => 'Enterprise',
            'price_monthly'  => 0,
            'price_yearly'   => 0,
            'member_limit'   => 999999,
            'credits_monthly' => 10000,
            'badge_color'    => '#EF4444',
            'description'    => 'Alles + dedizierter Support + White-Label',
        ],
    ];

    // Feature-Gruppen für die UI
    private const FEATURE_GROUPS = [
        'community' => [
            'label' => 'Community & Engagement',
            'icon'  => 'users',
            'features' => ['community_feed', 'gamification', 'buddy_system'],
        ],
        'content' => [
            'label' => 'Content & Kurse',
            'icon'  => 'book-open',
            'features' => ['video_courses', 'webinars', 'vsl', 'landing_pages'],
        ],
        'ki' => [
            'label' => 'KI & Automatisierung',
            'icon'  => 'cpu',
            'features' => ['ki_coach', 'ai_agent', 'voice_clone', 'auto_pilot', 'contentflow'],
        ],
        'business' => [
            'label' => 'Business Tools',
            'icon'  => 'briefcase',
            'features' => ['smart_crm', 'smart_booking', 'email_automation', 'affiliate_system'],
        ],
        'advanced' => [
            'label' => 'Erweitert',
            'icon'  => 'settings',
            'features' => ['custom_domain', 'rag_knowledge', 'advanced_analytics', 'support_system', 'onboarding_flow', 'white_label'],
        ],
    ];

    // Sidebar-Mapping: Feature → Sidebar-Route
    private const SIDEBAR_MAP = [
        'community_feed'     => '/admin/feed',
        'video_courses'      => '/admin/courses',
        'webinars'           => '/admin/webinars',
        'vsl'                => '/admin/vsls',
        'landing_pages'      => '/admin/landing-pages',
        'ki_coach'           => '/admin/ai-settings',
        'ai_agent'           => '/admin/ai-settings',
        'voice_clone'        => '/admin/ai-settings',
        'contentflow'        => '/admin/contentflow',
        'smart_crm'          => '/admin/crm',
        'smart_booking'      => '/admin/booking',
        'email_automation'   => '/admin/email',
        'affiliate_system'   => '/admin/affiliates',
        'custom_domain'      => '/admin/domains',
        'rag_knowledge'      => '/admin/rag',
        'advanced_analytics' => '/admin/analytics',
        'support_system'     => '/admin/support',
        'auto_pilot'         => '/admin/autopilot',
        'buddy_system'       => '/admin/buddy',
        'gamification'       => '/admin/gamification',
        'onboarding_flow'    => '/admin/onboarding',
        'white_label'        => '/admin/whitelabel',
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/plan/current
     * Aktueller Plan mit Limits, Nutzung und Upgrade-Optionen.
     */
    public function current(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        $webapp = $this->db->queryOne(
            "SELECT w.billing_plan, w.member_limit, t.plan, t.monthly_price_eur,
                    t.stripe_customer_id, t.stripe_subscription_id, t.subscription_status, t.trial_ends_at
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ?",
            [$webappId]
        );

        if (!$webapp) {
            Response::error('WebApp nicht gefunden.', 404);
            return;
        }

        $plan = $webapp->billing_plan ?: $webapp->plan ?: 'free';
        $planConfig = self::PLANS[$plan] ?? self::PLANS['free'];

        // Aktuelle Member-Nutzung
        $memberCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role IN ('member','free')",
            [$tenantId]
        );

        // Credit-Balance
        $credits = $this->db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webappId]
        );

        // Feature-Statistiken
        $enabledCount = 0;
        $totalCount = 0;
        $features = PlanGuard::getAllFeatures($webappId);
        foreach ($features as $f) {
            $totalCount++;
            if ($f['enabled']) $enabledCount++;
        }

        // Upgrade-Optionen (nur höhere Pläne)
        $planOrder = ['free', 'starter', 'pro', 'business', 'enterprise'];
        $currentIdx = array_search($plan, $planOrder);
        $upgrades = [];
        foreach ($planOrder as $idx => $pKey) {
            if ($idx > $currentIdx && $pKey !== 'enterprise') {
                $p = self::PLANS[$pKey];
                $upgrades[] = [
                    'plan'          => $pKey,
                    'name'          => $p['name'],
                    'price_monthly' => $p['price_monthly'],
                    'price_yearly'  => $p['price_yearly'],
                    'member_limit'  => $p['member_limit'],
                    'credits'       => $p['credits_monthly'],
                    'badge_color'   => $p['badge_color'],
                    'description'   => $p['description'],
                ];
            }
        }

        Response::success([
            'plan' => [
                'key'              => $plan,
                'name'             => $planConfig['name'],
                'price_monthly'    => $planConfig['price_monthly'],
                'price_yearly'     => $planConfig['price_yearly'],
                'badge_color'      => $planConfig['badge_color'],
                'description'      => $planConfig['description'],
                'member_limit'     => $webapp->member_limit ?: $planConfig['member_limit'],
                'credits_monthly'  => $planConfig['credits_monthly'],
            ],
            'usage' => [
                'members'          => (int) ($memberCount->cnt ?? 0),
                'member_limit'     => (int) ($webapp->member_limit ?: $planConfig['member_limit']),
                'member_percent'   => $planConfig['member_limit'] > 0
                    ? round(($memberCount->cnt ?? 0) / ($webapp->member_limit ?: $planConfig['member_limit']) * 100, 1)
                    : 0,
                'credits_balance'  => (int) ($credits->balance ?? 0),
                'features_enabled' => $enabledCount,
                'features_total'   => $totalCount,
            ],
            'subscription' => [
                'status'           => $webapp->subscription_status ?? 'none',
                'stripe_customer'  => !empty($webapp->stripe_customer_id),
                'trial_ends_at'    => $webapp->trial_ends_at,
            ],
            'upgrades' => $upgrades,
        ]);
    }

    /**
     * GET /api/v1/admin/plan/features
     * Alle Features mit Status, gruppiert für die UI.
     */
    public function features(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webapp = $this->db->queryOne(
            "SELECT billing_plan FROM webapps WHERE id = ?",
            [$webappId]
        );
        $plan = $webapp->billing_plan ?? 'free';

        // Alle Features über PlanGuard laden
        $allFeatures = PlanGuard::getAllFeatures($webappId);
        $featureMap = [];
        foreach ($allFeatures as $f) {
            $featureMap[$f['feature']] = $f;
        }

        // Aktuelle Nutzung für limitierte Features
        $usageCounts = $this->getUsageCounts($webappId);

        // In Gruppen organisieren
        $grouped = [];
        foreach (self::FEATURE_GROUPS as $groupKey => $group) {
            $items = [];
            foreach ($group['features'] as $featureKey) {
                $f = $featureMap[$featureKey] ?? null;
                if (!$f) continue;

                $item = [
                    'feature'       => $featureKey,
                    'name'          => $f['name'],
                    'enabled'       => $f['enabled'],
                    'overridden'    => $f['overridden'],
                    'required_plan' => $f['required_plan'],
                    'limit'         => $f['limit'],
                    'usage'         => $usageCounts[$featureKey] ?? null,
                    'sidebar_route' => self::SIDEBAR_MAP[$featureKey] ?? null,
                    'locked'        => !$f['enabled'],
                    'upgrade_plan'  => !$f['enabled'] ? $f['required_plan'] : null,
                ];

                // Limit-Info
                if ($f['limit'] !== null && isset($usageCounts[$featureKey])) {
                    $item['limit_reached'] = $usageCounts[$featureKey] >= (int) $f['limit'];
                    $item['limit_percent'] = $f['limit'] > 0
                        ? round($usageCounts[$featureKey] / (int) $f['limit'] * 100, 1)
                        : 0;
                }

                $items[] = $item;

                // Aus Map entfernen (für ungroupierte Features)
                unset($featureMap[$featureKey]);
            }

            $grouped[] = [
                'key'      => $groupKey,
                'label'    => $group['label'],
                'icon'     => $group['icon'],
                'features' => $items,
            ];
        }

        Response::success([
            'plan'     => $plan,
            'plan_name' => self::PLANS[$plan]['name'] ?? ucfirst($plan),
            'groups'   => $grouped,
            'plans'    => self::PLANS,
        ]);
    }

    /**
     * POST /api/v1/admin/plan/check
     * Einzelfeature-Check. Body: { "feature": "voice_clone" }
     * Für Frontend-Gates: prüft ob Feature verfügbar + gibt Upgrade-Info.
     */
    public function check(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $feature = $data['feature'] ?? '';

        if (empty($feature)) {
            Response::error('Feature-Name erforderlich.', 422);
            return;
        }

        $result = PlanGuard::check($feature, $webappId);

        if ($result['allowed']) {
            Response::success([
                'allowed' => true,
                'feature' => $feature,
                'limit'   => $result['limit'] ?? null,
            ]);
        } else {
            $requiredPlan = $result['required_plan'] ?? 'starter';
            $planConfig = self::PLANS[$requiredPlan] ?? self::PLANS['starter'];

            Response::success([
                'allowed'        => false,
                'feature'        => $feature,
                'current_plan'   => $result['current_plan'] ?? 'free',
                'required_plan'  => $requiredPlan,
                'upgrade' => [
                    'plan'          => $requiredPlan,
                    'name'          => $planConfig['name'],
                    'price_monthly' => $planConfig['price_monthly'],
                    'badge_color'   => $planConfig['badge_color'],
                ],
            ]);
        }
    }

    /**
     * GET /api/v1/admin/plan/usage
     * Aktuelle Nutzung pro Feature vs. Limit.
     */
    public function usage(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $tenantId = $GLOBALS['tenant_id'];

        $webapp = $this->db->queryOne(
            "SELECT billing_plan, member_limit FROM webapps WHERE id = ?",
            [$webappId]
        );
        $plan = $webapp->billing_plan ?? 'free';
        $planConfig = self::PLANS[$plan] ?? self::PLANS['free'];

        $usageCounts = $this->getUsageCounts($webappId);
        $memberCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role IN ('member','free')",
            [$tenantId]
        );

        // Features mit Limits laden
        $features = PlanGuard::getAllFeatures($webappId);
        $limited = [];
        foreach ($features as $f) {
            if ($f['limit'] !== null) {
                $usage = $usageCounts[$f['feature']] ?? 0;
                $limited[] = [
                    'feature'  => $f['feature'],
                    'name'     => $f['name'],
                    'usage'    => $usage,
                    'limit'    => (int) $f['limit'],
                    'percent'  => $f['limit'] > 0 ? round($usage / (int) $f['limit'] * 100, 1) : 0,
                    'reached'  => $usage >= (int) $f['limit'],
                ];
            }
        }

        Response::success([
            'members' => [
                'current' => (int) ($memberCount->cnt ?? 0),
                'limit'   => (int) ($webapp->member_limit ?: $planConfig['member_limit']),
                'percent' => $planConfig['member_limit'] > 0
                    ? round(($memberCount->cnt ?? 0) / ($webapp->member_limit ?: $planConfig['member_limit']) * 100, 1)
                    : 0,
            ],
            'features' => $limited,
        ]);
    }

    // ─── Hilfsmethoden ───────────────────────────────────────

    private function getUsageCounts(int $webappId): array
    {
        $counts = [];

        $tables = [
            'video_courses' => "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?",
            'webinars'      => "SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?",
            'vsl'           => "SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?",
            'landing_pages' => "SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id = ?",
            'custom_domain' => "SELECT COUNT(*) as cnt FROM custom_domains WHERE webapp_id = ?",
        ];

        foreach ($tables as $feature => $sql) {
            try {
                $result = $this->db->queryOne($sql, [$webappId]);
                $counts[$feature] = (int) ($result->cnt ?? 0);
            } catch (\Exception $e) {
                $counts[$feature] = 0;
            }
        }

        return $counts;
    }
}

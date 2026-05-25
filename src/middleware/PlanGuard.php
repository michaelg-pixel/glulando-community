<?php
/**
 * glulando.de — PlanGuard Middleware v1.1
 * Kaskadierende Feature-Prüfung: SuperAdmin → Lifetime → Admin → Plan-Defaults
 *
 * Prüfreihenfolge:
 * 1. SuperAdmin → alles erlaubt
 * 2. Lifetime-Tenant (tenants.lifetime_upgrades=1) → alles erlaubt (v1.1)
 * 3. platform_settings → Feature global erlaubt?
 * 4. feature_flags (pro WebApp überschrieben?) → ja = nutzen
 * 5. plan_feature_defaults (Plan-basierter Default) → Fallback
 *
 * v1.1: Lifetime-Bypass in checkFeature(), check() und getAllFeatures().
 *       Synchron zu FeatureService v1.9: wer das DS24-Lifetime-Upgrade gekauft
 *       hat, bekommt jedes Feature freigeschaltet (auch erst spaeter gelaunchte
 *       wie video_courses), ohne einmaligen Sync. Haelt das plan-basierte
 *       System (PlanController/PlanCheck-Frontend) konsistent mit FeatureService.
 *
 * Verwendung in Routes:
 *   PlanGuard::feature('video_courses')
 *   PlanGuard::memberAccess()
 *   PlanGuard::publicPages('webinar')
 */

namespace Glulando\Middleware;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PlanGuard
{
    private string $feature;
    private string $checkType;
    private ?string $pageType;

    private function __construct(string $feature, string $checkType = 'feature', ?string $pageType = null)
    {
        $this->feature = $feature;
        $this->checkType = $checkType;
        $this->pageType = $pageType;
    }

    // ─── Factory Methods ─────────────────────────────────────────

    public static function feature(string $feature): self
    {
        return new self($feature, 'feature');
    }

    public static function memberAccess(): self
    {
        return new self('member_access', 'member_access');
    }

    public static function publicPages(string $pageType = 'any'): self
    {
        return new self('public_pages', 'public_pages', $pageType);
    }

    // ─── Lifetime-Helper (v1.1) ──────────────────────────────────

    /** @var array<int,bool> request-lokaler Cache je webappId */
    private static array $lifetimeCache = [];

    public static function tenantHasLifetime(Database $db, int $webappId): bool
    {
        if (array_key_exists($webappId, self::$lifetimeCache)) {
            return self::$lifetimeCache[$webappId];
        }
        $r = $db->queryOne(
            "SELECT t.lifetime_upgrades
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        return self::$lifetimeCache[$webappId] = ($r && (int)($r->lifetime_upgrades ?? 0) === 1);
    }

    // ─── Main Handler ────────────────────────────────────────────

    public function handle(array &$params): bool
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;

        if (!$webappId) {
            Response::json([
                'error' => 'no_webapp_context',
                'message' => 'Kein WebApp-Kontext verfügbar.'
            ], 400);
            return false;
        }

        $db = Database::getInstance();

        return match ($this->checkType) {
            'feature'       => $this->checkFeature($db, $webappId),
            'member_access' => $this->checkMemberAccess($db, $webappId),
            'public_pages'  => $this->checkPublicPages($db, $webappId),
            default         => true,
        };
    }

    // ─── Feature Check (Hauptlogik) ──────────────────────────────

    private function checkFeature(Database $db, int $webappId): bool
    {
        $webapp = $db->queryOne(
            "SELECT billing_plan, member_limit FROM webapps WHERE id = ?",
            [$webappId]
        );

        if (!$webapp) {
            Response::json(['error' => 'webapp_not_found'], 404);
            return false;
        }

        $plan = $webapp->billing_plan;

        // SuperAdmin hat immer Zugriff
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user && ($user->role ?? '') === 'superadmin') {
            return true;
        }

        // v1.1: Lifetime-Tenant → alles erlaubt (auch spaeter gelaunchte Features)
        if (self::tenantHasLifetime($db, $webappId)) {
            return true;
        }

        // platform_settings prüfen
        if (!$this->checkPlatformConfig($db, $plan)) {
            return false;
        }

        // Individuelle feature_flags (SuperAdmin-Override pro WebApp)
        $flag = $db->queryOne(
            "SELECT enabled, `limit` FROM feature_flags WHERE webapp_id = ? AND feature = ?",
            [$webappId, $this->feature]
        );

        // Fallback: plan_feature_defaults
        if (!$flag) {
            $flag = $db->queryOne(
                "SELECT enabled, `limit` FROM plan_feature_defaults WHERE plan = ? AND feature = ?",
                [$plan, $this->feature]
            );
        }

        if (!$flag || !$flag->enabled) {
            $requiredPlan = self::getRequiredPlan($this->feature);
            Response::json([
                'error' => 'feature_locked',
                'feature' => $this->feature,
                'current_plan' => $plan,
                'required_plan' => $requiredPlan,
                'upgrade_url' => '/admin/upgrade',
                'message' => $this->getLockedMessage($this->feature, $requiredPlan)
            ], 403);
            return false;
        }

        // Limit prüfen
        if ($flag->limit !== null && $this->isCountableFeature($this->feature)) {
            $count = $this->getCurrentCount($db, $webappId, $this->feature);
            if ($count >= $flag->limit) {
                Response::json([
                    'error' => 'limit_reached',
                    'feature' => $this->feature,
                    'current_count' => $count,
                    'limit' => (int) $flag->limit,
                    'current_plan' => $plan,
                    'upgrade_url' => '/admin/upgrade',
                    'message' => "Du hast das Maximum ({$flag->limit}) für dieses Feature in deinem Plan erreicht. Upgrade für unbegrenzt."
                ], 403);
                return false;
            }
        }

        return true;
    }

    // ─── Platform Config Check ───────────────────────────────────

    private function checkPlatformConfig(Database $db, string $plan): bool
    {
        if ($plan === 'free') {
            $freeEnabled = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'free_plan_enabled'"
            );
            if ($freeEnabled && $freeEnabled->value === 'false') {
                Response::json([
                    'error' => 'free_plan_disabled',
                    'message' => 'Der kostenlose Plan ist derzeit nicht verfügbar. Bitte upgrade deinen Plan.',
                    'upgrade_url' => '/admin/upgrade'
                ], 403);
                return false;
            }
        }

        return true;
    }

    // ─── Member Access Check ─────────────────────────────────────

    private function checkMemberAccess(Database $db, int $webappId): bool
    {
        $globalAllowed = $db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'admin_member_free_access_allowed'"
        );
        if ($globalAllowed && $globalAllowed->value === 'false') {
            Response::json([
                'error' => 'member_free_access_disabled',
                'message' => 'Kostenloser Member-Zugang wurde vom Plattform-Betreiber deaktiviert.',
                'disabled_by' => 'platform'
            ], 403);
            return false;
        }

        $access = $db->queryOne(
            "SELECT free_member_enabled, registration_mode FROM webapp_access_settings WHERE webapp_id = ?",
            [$webappId]
        );

        if ($access && !$access->free_member_enabled) {
            Response::json([
                'error' => 'member_free_access_disabled',
                'message' => 'Kostenloser Member-Zugang ist für diese Community deaktiviert.',
                'disabled_by' => 'admin'
            ], 403);
            return false;
        }

        return true;
    }

    // ─── Public Pages Check ──────────────────────────────────────

    private function checkPublicPages(Database $db, int $webappId): bool
    {
        $globalAllowed = $db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'public_pages_allowed'"
        );
        if ($globalAllowed && $globalAllowed->value === 'false') {
            Response::json([
                'error' => 'public_pages_disabled',
                'message' => 'Öffentliche Seiten wurden vom Plattform-Betreiber deaktiviert.',
                'disabled_by' => 'platform'
            ], 403);
            return false;
        }

        if ($this->pageType && $this->pageType !== 'any') {
            $access = $db->queryOne(
                "SELECT public_webinar_pages, public_vsl_pages, public_landing_pages, public_register_page
                 FROM webapp_access_settings WHERE webapp_id = ?",
                [$webappId]
            );

            if ($access) {
                $fieldMap = [
                    'webinar'  => 'public_webinar_pages',
                    'vsl'      => 'public_vsl_pages',
                    'landing'  => 'public_landing_pages',
                    'register' => 'public_register_page',
                ];

                $field = $fieldMap[$this->pageType] ?? null;
                if ($field && !$access->$field) {
                    Response::json([
                        'error' => 'page_type_disabled',
                        'page_type' => $this->pageType,
                        'message' => 'Dieser Seitentyp ist für diese Community deaktiviert.',
                        'disabled_by' => 'admin'
                    ], 403);
                    return false;
                }
            }
        }

        return true;
    }

    // ─── Hilfsmethoden ───────────────────────────────────────────

    private function isCountableFeature(string $feature): bool
    {
        return in_array($feature, [
            'video_courses', 'webinars', 'vsl', 'landing_pages', 'custom_domain'
        ]);
    }

    private function getCurrentCount(Database $db, int $webappId, string $feature): int
    {
        $queryMap = [
            'video_courses' => "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ?",
            'webinars'      => "SELECT COUNT(*) as cnt FROM webinars WHERE webapp_id = ?",
            'vsl'           => "SELECT COUNT(*) as cnt FROM vsls WHERE webapp_id = ?",
            'landing_pages' => "SELECT COUNT(*) as cnt FROM landing_pages WHERE webapp_id = ?",
            'custom_domain' => "SELECT COUNT(*) as cnt FROM custom_domains WHERE webapp_id = ?",
        ];

        $sql = $queryMap[$feature] ?? null;
        if (!$sql) return 0;

        $result = $db->queryOne($sql, [$webappId]);
        return (int) ($result->cnt ?? 0);
    }

    private static function getRequiredPlan(string $feature): string
    {
        $map = [
            'community_feed'     => 'free',
            'video_courses'      => 'free',
            'webinars'           => 'free',
            'vsl'                => 'free',
            'landing_pages'      => 'free',
            'ki_coach'           => 'free',
            'ai_agent'           => 'free',
            'onboarding_flow'    => 'free',
            'gamification'       => 'free',
            'email_automation'   => 'starter',
            'smart_booking'      => 'pro',
            'contentflow'        => 'pro',
            'smart_crm'          => 'pro',
            'custom_domain'      => 'pro',
            'voice_clone'        => 'pro',
            'rag_knowledge'      => 'pro',
            'support_system'     => 'pro',
            'buddy_system'       => 'pro',
            'affiliate_system'   => 'pro',
            'advanced_analytics' => 'pro',
            'auto_pilot'         => 'business',
            'white_label'        => 'business',
        ];

        return $map[$feature] ?? 'starter';
    }

    private function getLockedMessage(string $feature, string $requiredPlan): string
    {
        $planNames = [
            'free' => 'Free', 'starter' => 'Starter', 'pro' => 'Professional',
            'business' => 'Business', 'enterprise' => 'Enterprise',
        ];

        $featureNames = [
            'community_feed'     => 'Community Feed',
            'video_courses'      => 'Video-Kurse',
            'webinars'           => 'Webinare',
            'vsl'                => 'Video Sales Letters',
            'landing_pages'      => 'Landing Pages',
            'ki_coach'           => 'KI-Coach',
            'ai_agent'           => 'KI-Agent',
            'email_automation'   => 'Email-Automatisierung',
            'smart_booking'      => 'SmartBooking',
            'contentflow'        => 'ContentFlow',
            'smart_crm'          => 'SmartCRM',
            'custom_domain'      => 'Eigene Domain',
            'voice_clone'        => 'Voice Clone',
            'rag_knowledge'      => 'Wissensdatenbank',
            'support_system'     => 'Support-System',
            'buddy_system'       => 'Buddy-System',
            'affiliate_system'   => 'Affiliate-System',
            'advanced_analytics' => 'Erweiterte Analytics',
            'auto_pilot'         => 'Auto-Pilot Modus',
            'white_label'        => 'White-Label',
        ];

        $featureName = $featureNames[$feature] ?? $feature;
        $planName = $planNames[$requiredPlan] ?? ucfirst($requiredPlan);

        return "{$featureName} ist ab dem {$planName}-Plan verfügbar.";
    }

    // ─── Statische Hilfsmethoden (für Controller-Nutzung) ────────

    public static function check(string $feature, int $webappId): array
    {
        $db = Database::getInstance();

        $webapp = $db->queryOne(
            "SELECT billing_plan FROM webapps WHERE id = ?",
            [$webappId]
        );

        if (!$webapp) {
            return ['allowed' => false, 'error' => 'webapp_not_found'];
        }

        // SuperAdmin = immer erlaubt
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user && ($user->role ?? '') === 'superadmin') {
            return ['allowed' => true];
        }

        // v1.1: Lifetime-Tenant = immer erlaubt
        if (self::tenantHasLifetime($db, $webappId)) {
            return ['allowed' => true];
        }

        $flag = $db->queryOne(
            "SELECT enabled, `limit` FROM feature_flags WHERE webapp_id = ? AND feature = ?",
            [$webappId, $feature]
        );

        if (!$flag) {
            $flag = $db->queryOne(
                "SELECT enabled, `limit` FROM plan_feature_defaults WHERE plan = ? AND feature = ?",
                [$webapp->billing_plan, $feature]
            );
        }

        if (!$flag || !$flag->enabled) {
            return [
                'allowed' => false,
                'error' => 'feature_locked',
                'feature' => $feature,
                'current_plan' => $webapp->billing_plan,
                'required_plan' => self::getRequiredPlan($feature),
            ];
        }

        return ['allowed' => true, 'limit' => $flag->limit];
    }

    /**
     * Gibt alle Features mit Status für eine WebApp zurück
     * Für den /admin/plan/features Endpoint
     * v1.1: Lifetime-Tenants → alle Features enabled=true
     */
    public static function getAllFeatures(int $webappId): array
    {
        $db = Database::getInstance();

        $webapp = $db->queryOne(
            "SELECT billing_plan FROM webapps WHERE id = ?",
            [$webappId]
        );

        if (!$webapp) return [];

        $plan = $webapp->billing_plan;
        $hasLifetime = self::tenantHasLifetime($db, $webappId);

        $defaults = $db->query(
            "SELECT feature, enabled, `limit` FROM plan_feature_defaults WHERE plan = ?",
            [$plan]
        );

        $overrides = $db->query(
            "SELECT feature, enabled, `limit` FROM feature_flags WHERE webapp_id = ?",
            [$webappId]
        );

        $overrideMap = [];
        foreach ($overrides as $o) {
            $overrideMap[$o->feature] = $o;
        }

        $features = [];
        foreach ($defaults as $d) {
            $override = $overrideMap[$d->feature] ?? null;
            $enabled = $override ? (bool) $override->enabled : (bool) $d->enabled;
            if ($hasLifetime) $enabled = true; // v1.1
            $features[] = [
                'feature' => $d->feature,
                'enabled' => $enabled,
                'limit' => $hasLifetime ? null : ($override ? $override->limit : $d->limit),
                'overridden' => $override !== null,
                'required_plan' => self::getRequiredPlan($d->feature),
                'name' => self::getFeatureDisplayName($d->feature),
            ];
        }

        return $features;
    }

    private static function getFeatureDisplayName(string $feature): string
    {
        $names = [
            'community_feed'     => 'Community Feed',
            'video_courses'      => 'Video-Kurse',
            'webinars'           => 'Webinare',
            'vsl'                => 'Video Sales Letters',
            'landing_pages'      => 'Landing Pages',
            'ki_coach'           => 'KI-Coach',
            'ai_agent'           => 'KI-Agent',
            'onboarding_flow'    => 'Onboarding',
            'gamification'       => 'Gamification',
            'email_automation'   => 'Email-Automatisierung',
            'smart_booking'      => 'SmartBooking',
            'contentflow'        => 'ContentFlow',
            'smart_crm'          => 'SmartCRM',
            'custom_domain'      => 'Eigene Domain',
            'voice_clone'        => 'Voice Clone',
            'rag_knowledge'      => 'Wissensdatenbank',
            'support_system'     => 'Support-System',
            'buddy_system'       => 'Buddy-System',
            'affiliate_system'   => 'Affiliate-System',
            'advanced_analytics' => 'Erweiterte Analytics',
            'auto_pilot'         => 'Auto-Pilot',
            'white_label'        => 'White-Label',
        ];

        return $names[$feature] ?? $feature;
    }
}

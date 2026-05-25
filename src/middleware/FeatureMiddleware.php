<?php
/**
 * glulando.de — Feature Middleware v1.1
 *
 * Schuetzt Admin-API-Routes gegen URL-Hack. Prueft bei jedem Request,
 * ob die angesprochene Route zu einem gated Feature gehoert und ob
 * dieses Feature fuer den aktuellen Tenant freigeschaltet ist.
 *
 * v1.1: Zugriff wird jetzt ueber FeatureService::hasPurchased() geprueft
 *       statt direktem feature_flags-Lookup. Dadurch greifen alle Bypaesse
 *       zentral: SuperAdmin, "frei wenn nicht monetarisiert" (v1.7) und
 *       Lifetime-Tenants (v1.9, jedes non-meta Feature sobald live).
 *       Behebt: Lifetime-Kaeufer wurden bei neu gelaunchten Features
 *       trotz Anspruch per 403 gesperrt.
 *
 * Wirft 403 mit strukturierten Feature-Infos (feature_key, label, checkout_url),
 * damit das Frontend bei Bedarf ein Upgrade-Modal einblenden kann.
 *
 * SuperAdmin bypasst alles.
 * Nicht-gated Routes werden durchgelassen.
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Middleware;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class FeatureMiddleware
{
    /**
     * Route-Prefix → Feature-Key
     * Spiegelt das Mapping aus admin-feature-gate-sidebar.js
     * Basis: die API-Variante (Rest nach /api/v1)
     */
    private const ROUTE_MAP = [
        '/admin/funnels'          => 'funnel_builder',
        '/admin/funnel'           => 'funnel_builder',
        '/admin/landing-pages'    => 'page_builder',
        '/admin/landing-editor'   => 'page_builder',
        '/admin/lp-builder'       => 'page_builder',
        '/admin/vsls'             => 'vsl',
        '/admin/vsl'              => 'vsl',
        '/admin/webinars'         => 'webinars',
        '/admin/webinar'          => 'webinars',
        '/admin/booking'          => 'smart_booking',
        '/admin/coaching'         => 'coaching_1on1',
        '/admin/group-coaching'   => 'group_coaching',
        '/admin/analytics'        => 'analytics',
        '/admin/contentflow'      => 'contentflow',
        '/admin/content-calendar' => 'contentflow',
        '/admin/rag'              => 'rag_knowledge',
        '/admin/gamification'     => 'gamification',
        '/admin/push'             => 'push_notifications',
        '/admin/telephony'        => 'telephony',
        '/admin/autopilot'        => 'auto_pilot',
        '/admin/affiliate'        => 'affiliate_system',
        '/admin/launch-content'   => 'launch_content',
        '/admin/launch'           => 'launch_content',
        '/admin/coach-profile'    => 'premium_coach_profile',
        '/admin/coach-avatar'     => 'premium_coach_profile',
        '/admin/courses'          => 'video_courses',
        '/admin/course'           => 'video_courses',
    ];

    private Database $db;
    private FeatureService $features;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->features = new FeatureService();
    }

    public function handle(array &$params): bool
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) return true; // AuthMiddleware sollte schon 401 geworfen haben

        $role = $user->role ?? (is_array($user) ? ($user['role'] ?? '') : '');

        // SuperAdmin darf alles
        if ($role === 'superadmin') return true;

        $path       = $this->getNormalizedPath();
        $featureKey = $this->featureForPath($path);

        // Keine Sperre fuer diesen Pfad → durchlassen
        if (!$featureKey) return true;

        $tenantId = $this->resolveTenantId($user);
        if (!$tenantId) return true; // Kein Tenant, kein Check moeglich

        // v1.1: Zentraler Zugriffscheck (SuperAdmin/Free/Lifetime/Flags/Purchases)
        if ($this->features->hasPurchased($tenantId, $featureKey)) {
            return true;
        }

        // GESPERRT — strukturierte 403 mit Kauf-Info
        $this->respondLocked($featureKey);
        return false;
    }

    /**
     * REQUEST_URI normalisieren:
     *   /api/v1/admin/funnels/123?x=1 → /admin/funnels/123
     */
    private function getNormalizedPath(): string
    {
        $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
        if (str_starts_with($uri, '/api/v1')) {
            return substr($uri, 7);
        }
        return $uri;
    }

    /**
     * Longest-prefix-match gegen ROUTE_MAP.
     * Beispiel: '/admin/funnels/123' → 'funnel_builder'
     */
    private function featureForPath(string $path): ?string
    {
        $best = null;
        $bestLen = 0;
        foreach (self::ROUTE_MAP as $prefix => $feature) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                if (strlen($prefix) > $bestLen) {
                    $best  = $feature;
                    $bestLen = strlen($prefix);
                }
            }
        }
        return $best;
    }

    /**
     * Tenant-ID aus dem Request-Kontext holen:
     *  1. JWT-Payload (user.tid)
     *  2. Fallback: ueber webapp_id → tenant_id
     */
    private function resolveTenantId($user): int
    {
        $tid = $user->tid ?? (is_array($user) ? ($user['tid'] ?? 0) : 0);
        if ($tid) return (int)$tid;

        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId > 0) {
            $wa = $this->db->queryOne(
                "SELECT tenant_id FROM webapps WHERE id = ? LIMIT 1",
                [$webappId]
            );
            if ($wa) return (int)$wa->tenant_id;
        }
        return 0;
    }

    /**
     * 403-Response mit strukturierten Kauf-Infos.
     * Das Frontend kann response.errors auswerten und Upgrade-Modal zeigen.
     */
    private function respondLocked(string $featureKey): void
    {
        $feature = $this->db->queryOne(
            "SELECT label, icon, digistore_product_id, price_eur, category
             FROM platform_features WHERE feature_key = ?",
            [$featureKey]
        );

        $checkoutUrl = ($feature && $feature->digistore_product_id)
            ? "https://www.digistore24.com/product/{$feature->digistore_product_id}"
            : null;

        Response::error(
            'Dieses Feature ist für dich noch nicht freigeschaltet.',
            403,
            [
                'feature_locked' => true,
                'feature_key'    => $featureKey,
                'label'          => $feature->label ?? $featureKey,
                'icon'           => $feature->icon  ?? '🔒',
                'category'       => $feature->category ?? null,
                'price_eur'      => $feature && $feature->price_eur ? (float)$feature->price_eur : null,
                'checkout_url'   => $checkoutUrl,
            ]
        );
    }
}

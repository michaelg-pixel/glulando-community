<?php
/**
 * glulando.de - Feature Service v1.9
 *
 * v1.9: LIFETIME-LIVE-ZUGRIFF. Wer "lifetime_future_upgrades" (DS24 693091)
 *       gekauft hat (tenants.lifetime_upgrades=1), bekommt JEDES non-meta
 *       Feature automatisch freigeschaltet, sobald dessen available_from
 *       erreicht ist - live berechnet, ohne erneuten Sync/Cron:
 *         - hasPurchased(): Lifetime-Bypass (Gate/Routen-Guard).
 *         - getAdminFeatureView(): Lifetime-Features als enabled (kein Kaufbutton).
 *       Behebt: syncLifetimeForTenant() lief nur EINMAL beim Kauf und verpasste
 *       spaeter gelaunchte Features (z.B. course_templates_pack, courses).
 *       syncLifetimeForTenant() bleibt als Flag-Backfill erhalten (UI-Konsistenz).
 *
 * v1.8: hasPurchased() erweitert um drei Bypaesse (verhindert Geister-Paywalls):
 *         1) SuperAdmin-Tenant (id=1) hat Vollzugriff (Plattform-Eigentuemer).
 *         2) Feature ist isFreeForAll -> automatisch freigeschaltet.
 *         3) feature_flags.enabled=1 fuer eine Webapp des Tenants -> freigeschaltet.
 *       feature_purchases bleibt als Fallback (Audit/IPN-Pfad).
 *
 * v1.7: NEUE REGEL "frei wenn nicht monetarisiert".
 * v1.6: Platform-Feature-Kaufbuttons mit Affiliate-ID des Users angereichert.
 * v1.5: Zukunfts-Features mit Digistore-Link werden ausgeliefert.
 * v1.4: + Purchase-Hook fuer sales_agent.
 * v1.3: + backfillPastLaunches().
 * v1.2: + rolloutLaunch() aktiviert Features auch fuer SuperAdmin-Webapps.
 * v1.1: getAdminFeatureView - enabled Features auch pre-launch.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\DigistoreCheckoutHelper;

class FeatureService
{
    private Database $db;

    private const SUPERADMIN_TENANT_ID = 1;
    private const ROLLOUT_SOURCES = ['superadmin', 'digistore', 'lifetime'];
    private const ACTIVATION_HOOKS = [
        'sales_agent' => SalesAgentActivationService::class,
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getCatalog(bool $onlyAvailable = false): array
    {
        $where = $onlyAvailable ? "WHERE available_from IS NULL OR available_from <= CURDATE()" : "";
        return $this->db->query(
            "SELECT id, feature_key, label, icon, category, description,
                    is_core, is_meta, digistore_product_id, price_eur,
                    launch_cohort, available_from, sort_order
             FROM platform_features {$where} ORDER BY sort_order ASC"
        );
    }

    public function getFeature(string $key): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM platform_features WHERE feature_key = ? LIMIT 1",
            [$key]
        );
    }

    /**
     * v1.9: Hat der Tenant das Lifetime-Upgrade (zukuenftige Features) gekauft?
     */
    public function tenantHasLifetime(int $tenantId): bool
    {
        $r = $this->db->queryOne(
            "SELECT lifetime_upgrades FROM tenants WHERE id = ? LIMIT 1",
            [$tenantId]
        );
        return $r && (int)($r->lifetime_upgrades ?? 0) === 1;
    }

    /**
     * v1.7: "Frei verfuegbar"-Check fuer ein einzelnes Feature.
     */
    public function isFreeForAll(string $featureKey): bool
    {
        $f = $this->getFeature($featureKey);
        if (!$f) return false;
        return $this->isFreeForAllRow($f);
    }

    private function isFreeForAllRow(object $f): bool
    {
        $hasProduct = !empty($f->digistore_product_id);
        $hasPrice   = $f->price_eur !== null && (float)$f->price_eur > 0;
        $isMeta     = (int)($f->is_meta ?? 0) === 1;
        $availFrom  = !empty($f->available_from) ? substr((string)$f->available_from, 0, 10) : null;
        $isFuture   = $availFrom && $availFrom > date('Y-m-d');
        return !$hasProduct && !$hasPrice && !$isMeta && !$isFuture;
    }

    /**
     * v1.9: Greift Lifetime fuer dieses (geladene) Feature? non-meta + bereits live.
     */
    private function lifetimeCoversRow(object $f): bool
    {
        if ((int)($f->is_meta ?? 0) === 1) return false;
        $availFrom = !empty($f->available_from) ? substr((string)$f->available_from, 0, 10) : null;
        $isFuture  = $availFrom && $availFrom > date('Y-m-d');
        return !$isFuture;
    }

    public function getMatrixForWebapp(int $webappId, int $tenantId): array
    {
        return $this->db->query(
            "SELECT pf.feature_key, pf.label, pf.icon, pf.category, pf.description,
                    pf.is_core, pf.is_meta, pf.digistore_product_id, pf.price_eur,
                    pf.launch_cohort, pf.available_from, pf.sort_order,
                    COALESCE(ff.enabled, 0) AS enabled,
                    ff.source, ff.activated_at, ff.activated_by_user_id,
                    ff.digistore_order_id AS flag_order_id,
                    (SELECT COUNT(*) FROM feature_purchases fp
                     WHERE fp.tenant_id = ? AND fp.feature_key = pf.feature_key
                       AND fp.status = 'paid') AS purchase_count
             FROM platform_features pf
             LEFT JOIN feature_flags ff ON ff.webapp_id = ? AND ff.feature = pf.feature_key
             ORDER BY pf.sort_order ASC",
            [$tenantId, $webappId]
        );
    }

    /**
     * v1.9: Zugriffspruefung. Reihenfolge: SuperAdmin -> Free -> Lifetime ->
     *       feature_flags -> feature_purchases.
     */
    public function hasPurchased(int $tenantId, string $featureKey): bool
    {
        // 1) SuperAdmin-Tenant (Plattform-Eigentuemer) hat immer Zugriff
        if ($tenantId === self::SUPERADMIN_TENANT_ID) return true;

        // 2) Feature ist "frei wenn nicht monetarisiert" (v1.7-Regel)
        if ($this->isFreeForAll($featureKey)) return true;

        // 3) v1.9: Lifetime-Tenant -> jedes non-meta Feature, sobald es live ist
        if ($this->tenantHasLifetime($tenantId)) {
            $f = $this->getFeature($featureKey);
            if ($f && $this->lifetimeCoversRow($f)) return true;
        }

        // 4) feature_flags ist die kanonische Aktivierungs-Quelle
        $flagRow = $this->db->queryOne(
            "SELECT 1 AS ok FROM feature_flags ff
             JOIN webapps w ON w.id = ff.webapp_id
             WHERE w.tenant_id = ? AND ff.feature = ? AND ff.enabled = 1
             LIMIT 1",
            [$tenantId, $featureKey]
        );
        if ($flagRow) return true;

        // 5) Fallback: feature_purchases (Audit-Trail bei direktem IPN)
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM feature_purchases
             WHERE tenant_id = ? AND feature_key = ? AND status = 'paid'",
            [$tenantId, $featureKey]
        );
        return (int)($r->n ?? 0) > 0;
    }

    public function setFlag(int $webappId, string $featureKey, bool $enabled,
                            string $source = 'manual', int $actorUserId = 0,
                            ?string $orderId = null): void
    {
        $this->db->execute(
            "INSERT INTO feature_flags
                (webapp_id, feature, enabled, source, activated_at, activated_by_user_id, digistore_order_id)
             VALUES (?, ?, ?, ?, NOW(), ?, ?)
             ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                source = VALUES(source),
                activated_at = NOW(),
                activated_by_user_id = VALUES(activated_by_user_id),
                digistore_order_id = VALUES(digistore_order_id)",
            [$webappId, $featureKey, (int)$enabled, $source,
             $actorUserId ?: null, $orderId]
        );

        if ($enabled && isset(self::ACTIVATION_HOOKS[$featureKey])) {
            $this->runActivationHook($featureKey, $webappId, true);
        } elseif (!$enabled && isset(self::ACTIVATION_HOOKS[$featureKey])) {
            $this->runActivationHook($featureKey, $webappId, false);
        }
    }

    private function runActivationHook(string $featureKey, int $webappId, bool $activate): void
    {
        $serviceClass = self::ACTIVATION_HOOKS[$featureKey] ?? null;
        if (!$serviceClass || !class_exists($serviceClass)) return;

        try {
            $svc = new $serviceClass();
            if ($activate && method_exists($svc, 'activateFor')) {
                $svc->activateFor($webappId);
            } elseif (!$activate && method_exists($svc, 'deactivateFor')) {
                $svc->deactivateFor($webappId);
            }
        } catch (\Throwable $e) {
            error_log("[FeatureService] Activation-Hook failed for {$featureKey} on webapp {$webappId}: " . $e->getMessage());
        }
    }

    public function registerPurchase(int $webappId, int $tenantId, string $featureKey,
                                     string $orderId, ?string $productId,
                                     float $amountEur, array $rawPayload): array
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM feature_purchases WHERE digistore_order_id = ?",
            [$orderId]
        );
        if ($existing) {
            return ['status' => 'duplicate', 'order_id' => $orderId];
        }

        $this->db->insert(
            "INSERT INTO feature_purchases
                (webapp_id, tenant_id, feature_key, digistore_order_id, digistore_product_id,
                 amount_eur, status, purchased_at, raw_ipn_payload)
             VALUES (?, ?, ?, ?, ?, ?, 'paid', NOW(), ?)",
            [$webappId, $tenantId, $featureKey, $orderId, $productId, $amountEur,
             json_encode($rawPayload)]
        );

        if ($featureKey === 'lifetime_future_upgrades') {
            $this->grantLifetime($tenantId, $orderId);
            return ['status' => 'lifetime_granted', 'tenant_id' => $tenantId];
        }

        $this->setFlag($webappId, $featureKey, true, 'digistore', 0, $orderId);
        return ['status' => 'feature_granted', 'feature' => $featureKey];
    }

    public function grantLifetime(int $tenantId, string $orderId): void
    {
        $this->db->execute(
            "UPDATE tenants SET lifetime_upgrades = 1,
                lifetime_granted_at = NOW(), lifetime_order_id = ?
             WHERE id = ?",
            [$orderId, $tenantId]
        );
        $this->syncLifetimeForTenant($tenantId);
    }

    /**
     * Flag-Backfill fuer UI-Konsistenz. Live-Zugriff laeuft zusaetzlich ueber
     * hasPurchased()/getAdminFeatureView() (v1.9), unabhaengig von diesem Sync.
     */
    public function syncLifetimeForTenant(int $tenantId): int
    {
        $webapps = $this->db->query(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'",
            [$tenantId]
        );
        if (empty($webapps)) return 0;

        $features = $this->db->query(
            "SELECT feature_key FROM platform_features
             WHERE is_meta = 0
               AND (available_from IS NULL OR available_from <= CURDATE())"
        );

        $count = 0;
        foreach ($webapps as $w) {
            foreach ($features as $f) {
                $existing = $this->db->queryOne(
                    "SELECT enabled FROM feature_flags
                     WHERE webapp_id = ? AND feature = ?",
                    [$w->id, $f->feature_key]
                );
                if ($existing && (int)$existing->enabled === 1) continue;
                $this->setFlag((int)$w->id, $f->feature_key, true, 'lifetime', 0);
                $count++;
            }
        }
        return $count;
    }

    public function rolloutLaunch(string $cohort, int $actorUserId): array
    {
        $features = $this->db->query(
            "SELECT feature_key FROM platform_features
             WHERE launch_cohort = ? AND is_meta = 0",
            [$cohort]
        );
        if (empty($features)) {
            return ['cohort' => $cohort, 'error' => 'no_features_in_cohort'];
        }

        $stats = [
            'cohort' => $cohort, 'features' => count($features),
            'activated_buyers' => 0, 'activated_lifetime' => 0, 'activated_superadmin' => 0,
        ];

        foreach ($features as $f) {
            $buyers = $this->db->query(
                "SELECT DISTINCT fp.webapp_id, fp.tenant_id
                 FROM feature_purchases fp
                 WHERE fp.feature_key = ? AND fp.status = 'paid'",
                [$f->feature_key]
            );
            foreach ($buyers as $b) {
                $this->setFlag((int)$b->webapp_id, $f->feature_key, true, 'digistore', $actorUserId);
                $stats['activated_buyers']++;
            }
        }

        $lifetimers = $this->db->query(
            "SELECT t.id AS tenant_id, w.id AS webapp_id
             FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
             WHERE t.lifetime_upgrades = 1"
        );
        foreach ($lifetimers as $l) {
            foreach ($features as $f) {
                $this->setFlag((int)$l->webapp_id, $f->feature_key, true, 'lifetime', $actorUserId);
                $stats['activated_lifetime']++;
            }
        }

        $superadminWebapps = $this->db->query(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'",
            [self::SUPERADMIN_TENANT_ID]
        );
        foreach ($superadminWebapps as $sa) {
            foreach ($features as $f) {
                $this->setFlag((int)$sa->id, $f->feature_key, true, 'superadmin', $actorUserId);
                $stats['activated_superadmin']++;
            }
        }

        return $stats;
    }

    public function backfillPastLaunches(int $webappId, int $actorUserId = 0): array
    {
        $sources = self::ROLLOUT_SOURCES;
        $ph = implode(',', array_fill(0, count($sources), '?'));

        $rolledOutFeatures = $this->db->query(
            "SELECT DISTINCT pf.feature_key, pf.launch_cohort, pf.sort_order
             FROM platform_features pf
             WHERE pf.is_meta = 0
               AND pf.launch_cohort IS NOT NULL
               AND EXISTS (
                   SELECT 1 FROM feature_flags ff2
                   JOIN platform_features pf2 ON pf2.feature_key = ff2.feature
                   WHERE pf2.launch_cohort = pf.launch_cohort
                     AND ff2.enabled = 1
                     AND ff2.source IN ({$ph})
               )
             ORDER BY pf.sort_order ASC",
            $sources
        );

        $stats = ['webapp_id' => $webappId, 'cohorts' => [], 'total_features' => 0];
        if (empty($rolledOutFeatures)) return $stats;

        $byCohort = [];
        foreach ($rolledOutFeatures as $f) {
            $byCohort[$f->launch_cohort][] = $f->feature_key;
        }

        foreach ($byCohort as $cohort => $keys) {
            $activated = 0; $skipped = 0;
            foreach ($keys as $key) {
                $existing = $this->db->queryOne(
                    "SELECT enabled, source FROM feature_flags
                     WHERE webapp_id = ? AND feature = ?",
                    [$webappId, $key]
                );
                if ($existing && (int)$existing->enabled === 1) { $skipped++; continue; }
                $this->setFlag($webappId, $key, true, 'superadmin', $actorUserId);
                $activated++;
            }
            $stats['cohorts'][] = ['cohort' => $cohort, 'activated' => $activated, 'skipped' => $skipped];
            $stats['total_features'] += $activated;
        }

        return $stats;
    }

    /**
     * v1.9: Admin-Feature-View.
     *  - Frei verfuegbar / Lifetime-abgedeckt -> enabled=true (kein Kaufbutton).
     *  - Features mit Produkt-ID/Preis sind Upsells und bekommen Kaufbutton.
     *  - Zukunfts-Features ohne Produkt werden ausgeblendet.
     */
    public function getAdminFeatureView(int $webappId, int $tenantId, ?int $userId = null): array
    {
        $matrix      = $this->getMatrixForWebapp($webappId, $tenantId);
        $today       = date('Y-m-d');
        $hasLifetime = $this->tenantHasLifetime($tenantId);
        $out         = [];

        foreach ($matrix as $m) {
            $isEnabled     = (int)$m->enabled === 1;
            $isMeta        = (int)($m->is_meta ?? 0) === 1;
            $availFrom     = $m->available_from ? substr((string)$m->available_from, 0, 10) : null;
            $isFuture      = $availFrom && $availFrom > $today;
            $isPurchasable = !empty($m->digistore_product_id);
            $isFree        = $this->isFreeForAllRow($m);

            // v1.7: Frei verfuegbar → behandeln als aktiv
            if ($isFree) $isEnabled = true;

            // v1.9: Lifetime → jedes non-meta Feature aktiv, sobald live
            if ($hasLifetime && !$isMeta && !$isFuture) $isEnabled = true;

            // Zukunfts-Features ohne irgendwas zu tun: ausblenden
            if ($isFuture && !$isEnabled && !$isPurchasable) continue;

            $checkoutUrl = null;
            if (!$isEnabled && $isPurchasable) {
                $baseUrl = "https://www.digistore24.com/product/{$m->digistore_product_id}";
                $checkoutUrl = DigistoreCheckoutHelper::buildUrl(
                    $baseUrl,
                    $userId,
                    "feature_{$m->feature_key}"
                );
            }

            $out[] = [
                'key'                  => $m->feature_key,
                'label'                => $m->label,
                'icon'                 => $m->icon,
                'category'             => $m->category,
                'enabled'              => $isEnabled,
                'is_core'              => (int)$m->is_core === 1,
                'is_free'              => $isFree,
                'price_eur'            => $m->price_eur ? (float)$m->price_eur : null,
                'digistore_product_id' => $m->digistore_product_id,
                'checkout_url'         => $checkoutUrl,
                'available_from'       => $availFrom,
                'launch_cohort'        => $m->launch_cohort,
            ];
        }

        return $out;
    }
}

<?php
/**
 * glulando.de - Feature Service v1.6
 *
 * v1.6: getAdminFeatureView - Platform-Feature-Kaufbuttons werden jetzt mit
 *       Affiliate-ID des Users angereichert (users.referral_digistore_id).
 *       Partner bekommt automatisch 30% Provision auf JEDEN Platform-Feature-
 *       Kauf. ADMIN-Produkte (eigene Kurse etc.) sind davon unberuehrt.
 *
 * v1.5: FIX getAdminFeatureView - Zukunfts-Features mit Digistore-Link
 *       werden jetzt AUSGELIEFERT (inkl. price_eur + checkout_url), statt
 *       ausgefiltert. Vorher sah der User "Komm spaeter wieder" statt
 *       Kaufbutton, obwohl Preis + Produkt-ID konfiguriert waren.
 *       Nur wenn NICHTS zu kaufen ist (keine digistore_product_id) und
 *       das Feature noch nicht live ist, wird es weiterhin ausgeblendet.
 *
 * v1.4: + Purchase-Hook fuer sales_agent ruft SalesAgentActivationService
 *         auf (seeded 7 Tools + aktiviert Agent). Ebenso bei setFlag mit
 *         source=superadmin/lifetime wenn feature=sales_agent.
 * v1.3: + backfillPastLaunches() - Bugfixes:
 *         * Prueft jetzt "wurde tatsaechlich ausgerollt?" via feature_flags
 *           (source IN 'superadmin','digistore','lifetime') statt
 *           "available_from <= today" - korrekt auch bei frueh-Rollouts.
 *         * Ueberspringt Features die bereits mit source='digistore' oder
 *           'lifetime' aktiv sind (kein Audit-Trail zerstoeren).
 *
 * v1.2: + rolloutLaunch() aktiviert Features zusaetzlich fuer alle
 *         SuperAdmin-Webapps (tenant_id = 1). Damit bekommt Michael bei
 *         jedem Launch genau die Features des Cohorts fuer seine eigenen
 *         Communitys - nicht mehr, nicht weniger. Analog zu Kaeufern.
 *
 * v1.1: getAdminFeatureView - enabled Features werden auch pre-launch
 *       zurueckgegeben (z.B. Lifetime-User sieht seine geschenkten Features)
 *
 * Zentrale Business-Logik fuer Feature-Flags, Purchases und Lifetime-Sync.
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Helpers\DigistoreCheckoutHelper;

class FeatureService
{
    private Database $db;

    /** SuperAdmin-Tenant - dessen Webapps bekommen Features beim Rollout automatisch */
    private const SUPERADMIN_TENANT_ID = 1;

    /** Sources die einen Rollout signalisieren */
    private const ROLLOUT_SOURCES = ['superadmin', 'digistore', 'lifetime'];

    /** Features mit Aktivierungs-Seiteneffekten (Tools seeden, Agent-Config, ...) */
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

    public function hasPurchased(int $tenantId, string $featureKey): bool
    {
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

        // v1.4: Aktivierungs-Hook ausfuehren (seeded Tools, etc.)
        if ($enabled && isset(self::ACTIVATION_HOOKS[$featureKey])) {
            $this->runActivationHook($featureKey, $webappId, true);
        } elseif (!$enabled && isset(self::ACTIVATION_HOOKS[$featureKey])) {
            $this->runActivationHook($featureKey, $webappId, false);
        }
    }

    /**
     * v1.4: Ruft den Aktivierungs-Hook fuer ein Feature auf.
     * Fehler werden geloggt aber nicht propagiert (Purchase soll nicht
     * fehlschlagen nur weil Tool-Seeding crashed).
     */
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

        // setFlag triggert automatisch den ACTIVATION_HOOK falls vorhanden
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

    /**
     * Rollout eines Launch-Cohorts.
     * Aktiviert alle Features des Cohorts fuer:
     *  - alle Kaeufer (source='digistore')
     *  - alle Lifetime-Tenants (source='lifetime')
     *  - alle SuperAdmin-Webapps (tenant_id=1, source='superadmin') [v1.2]
     */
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
            'cohort'                => $cohort,
            'features'              => count($features),
            'activated_buyers'      => 0,
            'activated_lifetime'    => 0,
            'activated_superadmin'  => 0,
        ];

        // Kaeufer
        foreach ($features as $f) {
            $buyers = $this->db->query(
                "SELECT DISTINCT fp.webapp_id, fp.tenant_id
                 FROM feature_purchases fp
                 WHERE fp.feature_key = ? AND fp.status = 'paid'",
                [$f->feature_key]
            );
            foreach ($buyers as $b) {
                $this->setFlag((int)$b->webapp_id, $f->feature_key, true,
                              'digistore', $actorUserId);
                $stats['activated_buyers']++;
            }
        }

        // Lifetime-Tenants
        $lifetimers = $this->db->query(
            "SELECT t.id AS tenant_id, w.id AS webapp_id
             FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
             WHERE t.lifetime_upgrades = 1"
        );
        foreach ($lifetimers as $l) {
            foreach ($features as $f) {
                $this->setFlag((int)$l->webapp_id, $f->feature_key, true,
                              'lifetime', $actorUserId);
                $stats['activated_lifetime']++;
            }
        }

        // v1.2 - SuperAdmin-eigene Webapps (tenant_id = 1)
        $superadminWebapps = $this->db->query(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'",
            [self::SUPERADMIN_TENANT_ID]
        );
        foreach ($superadminWebapps as $sa) {
            foreach ($features as $f) {
                $this->setFlag((int)$sa->id, $f->feature_key, true,
                              'superadmin', $actorUserId);
                $stats['activated_superadmin']++;
            }
        }

        return $stats;
    }

    /**
     * v1.3 - Backfill: Holt fuer eine WebApp alle Features nach, deren
     * Cohort bereits ausgerollt wurde. "Ausgerollt" = es gibt mindestens
     * eine aktive feature_flags-Zeile mit source IN ('superadmin',
     * 'digistore', 'lifetime') fuer ein Feature dieses Cohorts.
     *
     * Bereits aktive Features (egal welche Source) werden uebersprungen -
     * kein Audit-Trail zerstoeren.
     *
     * Use-Case: Michael legt nachtraeglich eine neue eigene Community an.
     *
     * @return array {webapp_id, cohorts:[{cohort, activated, skipped}], total_features}
     */
    public function backfillPastLaunches(int $webappId, int $actorUserId = 0): array
    {
        // Platzhalter fuer IN-Clause
        $sources = self::ROLLOUT_SOURCES;
        $ph = implode(',', array_fill(0, count($sources), '?'));

        // Alle Features deren Cohort bereits ausgerollt wurde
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

        $stats = [
            'webapp_id'      => $webappId,
            'cohorts'        => [],
            'total_features' => 0,
        ];

        if (empty($rolledOutFeatures)) {
            return $stats;
        }

        // Pro Cohort gruppieren fuer Reporting
        $byCohort = [];
        foreach ($rolledOutFeatures as $f) {
            $byCohort[$f->launch_cohort][] = $f->feature_key;
        }

        foreach ($byCohort as $cohort => $keys) {
            $activated = 0;
            $skipped   = 0;
            foreach ($keys as $key) {
                // Schon aktiv? -> Audit-Trail respektieren, skip
                $existing = $this->db->queryOne(
                    "SELECT enabled, source FROM feature_flags
                     WHERE webapp_id = ? AND feature = ?",
                    [$webappId, $key]
                );
                if ($existing && (int)$existing->enabled === 1) {
                    $skipped++;
                    continue;
                }
                $this->setFlag($webappId, $key, true, 'superadmin', $actorUserId);
                $activated++;
            }
            $stats['cohorts'][] = [
                'cohort'    => $cohort,
                'activated' => $activated,
                'skipped'   => $skipped,
            ];
            $stats['total_features'] += $activated;
        }

        return $stats;
    }

    /**
     * v1.6: Liefert fuer einen Admin-User alle relevanten Features
     *  - Enabled Features IMMER (auch pre-launch)
     *  - Gesperrte Features:
     *      * wenn live (available_from <= heute) ODER
     *      * wenn kaufbar (digistore_product_id gesetzt) -> Kaufbutton anzeigen
     *      * sonst ausblenden (Zukunfts-Feature ohne Produkt = nichts zu tun)
     *  - price_eur + checkout_url werden fuer gesperrte kaufbare Features
     *    mitgegeben, damit das Upgrade-Modal den Kauf-CTA rendern kann.
     *  - v1.6: checkout_url wird via DigistoreCheckoutHelper mit
     *    referral_digistore_id des Users angereichert (Partner-Provision).
     */
    public function getAdminFeatureView(int $webappId, int $tenantId, ?int $userId = null): array
    {
        $matrix = $this->getMatrixForWebapp($webappId, $tenantId);
        $today  = date('Y-m-d');
        $out    = [];

        foreach ($matrix as $m) {
            $isEnabled   = (int)$m->enabled === 1;
            $availFrom   = $m->available_from ? substr((string)$m->available_from, 0, 10) : null;
            $isFuture    = $availFrom && $availFrom > $today;
            $isPurchasable = !empty($m->digistore_product_id);

            // v1.5: Nur ausblenden wenn wirklich nichts zu tun/zu kaufen ist
            if ($isFuture && !$isEnabled && !$isPurchasable) continue;

            // v1.6: Checkout-URL mit Affiliate-ID des Users anreichern.
            // Gilt AUSSCHLIESSLICH fuer Platform-Features (nicht fuer Admin-Produkte).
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

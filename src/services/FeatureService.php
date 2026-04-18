<?php
/**
 * glulando.de — Feature Service v1.1
 * v1.1: getAdminFeatureView - enabled Features werden auch pre-launch
 *       zurueckgegeben (z.B. Lifetime-User sieht seine geschenkten Features);
 *       nur gesperrte Zukunfts-Features werden gefiltert (kann eh niemand kaufen)
 *
 * Zentrale Business-Logik fuer Feature-Flags, Purchases und Lifetime-Sync.
 * Wird von PlatformFeatureController, FeatureLaunchController und Digistore-Webhook genutzt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FeatureService
{
    private Database $db;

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

        $stats = ['cohort' => $cohort, 'features' => count($features),
                  'activated_buyers' => 0, 'activated_lifetime' => 0];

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

        return $stats;
    }

    /**
     * v1.1: Liefert fuer einen Admin-User alle relevanten Features
     *  - Enabled Features IMMER (auch pre-launch, falls z.B. Lifetime aktiviert hat)
     *  - Gesperrte Features nur, wenn sie bereits oeffentlich verfuegbar sind
     *    (ansonsten gibt's nichts zu kaufen)
     * Zusaetzlich: Preis + checkout_url fuer gesperrte Features.
     */
    public function getAdminFeatureView(int $webappId, int $tenantId): array
    {
        $matrix = $this->getMatrixForWebapp($webappId, $tenantId);
        $today  = date('Y-m-d');
        $out    = [];

        foreach ($matrix as $m) {
            $isEnabled = (int)$m->enabled === 1;
            $availFrom = $m->available_from ? substr((string)$m->available_from, 0, 10) : null;
            $isFuture  = $availFrom && $availFrom > $today;

            // Gesperrte Zukunfts-Features ausblenden (kann eh niemand kaufen)
            if ($isFuture && !$isEnabled) continue;

            $out[] = [
                'key'                  => $m->feature_key,
                'label'                => $m->label,
                'icon'                 => $m->icon,
                'category'             => $m->category,
                'enabled'              => $isEnabled,
                'is_core'              => (int)$m->is_core === 1,
                'price_eur'            => $m->price_eur ? (float)$m->price_eur : null,
                'digistore_product_id' => $m->digistore_product_id,
                'checkout_url'         => (!$isEnabled && $m->digistore_product_id)
                    ? "https://www.digistore24.com/product/{$m->digistore_product_id}"
                    : null,
                'available_from'       => $availFrom,
                'launch_cohort'        => $m->launch_cohort,
            ];
        }

        return $out;
    }
}

<?php
/**
 * glulando.de - Upgrade Checkout Controller v1.1
 *
 * v1.1: FIX - JWT payload heisst 'tid' nicht 'tenant_id'. Alle Bestandskunden
 *       hatten sonst faelschlicherweise Neukundenpreis bekommen.
 *
 * Pruefversand fuer Launch-Angebote mit Bestandskunden-Preis.
 * Wird vom Community-Post-CTA aufgerufen oder direkt via URL.
 *
 * Endpoint:
 *   GET /api/v1/upgrade-checkout/{feature_key}
 *
 * Logik:
 *   1. Feature aus platform_features holen
 *   2. Eingelogten User + Tenant ermitteln (via JWT tid-Claim)
 *   3. Tenant hat irgendein paid feature_purchase? -> Bestandskunde
 *   4. Bestandskunde + upgrade-Produkt-ID vorhanden -> Upgrade-Checkout-URL
 *   5. Sonst regulaere Checkout-URL
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UpgradeCheckoutController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/upgrade-checkout/{feature_key}
     */
    public function checkout(array $params = []): void
    {
        $featureKey = (string)($params['feature_key'] ?? '');
        if ($featureKey === '') {
            Response::error('feature_key fehlt', 422);
            return;
        }

        $feature = $this->db->queryOne(
            "SELECT feature_key, label, icon,
                    digistore_product_id,
                    digistore_product_id_upgrade,
                    price_eur,
                    price_eur_upgrade
             FROM platform_features
             WHERE feature_key = ? LIMIT 1",
            [$featureKey]
        );

        if (!$feature) {
            Response::error('Feature nicht gefunden', 404);
            return;
        }

        // v1.1: Tenant-ID robust ermitteln
        $tenantId = $this->resolveTenantId();
        $isExistingCustomer = $this->hasAnyPaidPurchase($tenantId);

        $hasUpgradeProduct = !empty($feature->digistore_product_id_upgrade);
        $useUpgrade        = $isExistingCustomer && $hasUpgradeProduct;

        $productId = $useUpgrade
            ? $feature->digistore_product_id_upgrade
            : $feature->digistore_product_id;

        $price = $useUpgrade
            ? (float)($feature->price_eur_upgrade ?? 0)
            : (float)($feature->price_eur ?? 0);

        if (empty($productId)) {
            Response::error(
                $useUpgrade
                    ? 'Kein Upgrade-Produkt fuer dieses Feature konfiguriert'
                    : 'Kein Checkout-Produkt fuer dieses Feature konfiguriert',
                404
            );
            return;
        }

        $checkoutUrl = "https://www.digistore24.com/product/{$productId}";

        Response::success([
            'checkout_url'         => $checkoutUrl,
            'is_upgrade'           => $useUpgrade,
            'is_existing_customer' => $isExistingCustomer,
            'feature_key'          => $feature->feature_key,
            'feature_label'        => $feature->label,
            'feature_icon'         => $feature->icon,
            'price_eur'            => $price,
            'price_eur_regular'    => (float)($feature->price_eur ?? 0),
        ]);
    }

    /**
     * v1.1: JWT payload hat:
     *   - sub  (user_id)
     *   - tid  (tenant_id)  <- HIER
     *   - role
     *
     * Falls tid fehlt (alte Tokens), wird via DB-Lookup nachgeschlagen.
     */
    private function resolveTenantId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) return 0;

        // Primaer: JWT-Claim 'tid'
        $tid = (int)($user->tid ?? 0);
        if ($tid > 0) return $tid;

        // Fallback: DB-Lookup via sub (user_id)
        $userId = (int)($user->sub ?? $user->id ?? 0);
        if ($userId <= 0) return 0;

        $row = $this->db->queryOne(
            "SELECT tenant_id FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );
        return (int)($row->tenant_id ?? 0);
    }

    /**
     * Prueft ob der Tenant schon mindestens einen bezahlten Kauf hat.
     * Gilt nicht fuer SuperAdmin (tenant_id=1) - Michael ist kein Kunde.
     */
    private function hasAnyPaidPurchase(int $tenantId): bool
    {
        if ($tenantId <= 0 || $tenantId === 1) {
            return false;
        }
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS n
             FROM feature_purchases
             WHERE tenant_id = ? AND status = 'paid'
             LIMIT 1",
            [$tenantId]
        );
        return (int)($r->n ?? 0) > 0;
    }
}

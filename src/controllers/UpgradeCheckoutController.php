<?php
/**
 * glulando.de - Upgrade Checkout Controller v1.2
 *
 * v1.2: + Gruendungskunden-Status: purchases_count, member_since, total_savings
 *         werden mit zurueckgegeben, damit der /upgrade-Screen Bestandskunden
 *         ihren kumulativen Vorteil sichtbar machen kann.
 *
 * v1.1: FIX - JWT payload heisst 'tid' nicht 'tenant_id'.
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

        $tenantId = $this->resolveTenantId();
        $customerInfo = $this->getCustomerInfo($tenantId);
        $isExistingCustomer = $customerInfo['purchases_count'] > 0;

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
            // v1.2: Gruendungskunden-Status
            'purchases_count'      => $customerInfo['purchases_count'],
            'member_since'         => $customerInfo['member_since'],
            'total_savings_eur'    => $customerInfo['total_savings_eur'],
        ]);
    }

    /**
     * JWT payload: sub (user_id), tid (tenant_id), role.
     * Fallback: DB-Lookup via sub wenn tid fehlt.
     */
    private function resolveTenantId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) return 0;

        $tid = (int)($user->tid ?? 0);
        if ($tid > 0) return $tid;

        $userId = (int)($user->sub ?? $user->id ?? 0);
        if ($userId <= 0) return 0;

        $row = $this->db->queryOne(
            "SELECT tenant_id FROM users WHERE id = ? LIMIT 1",
            [$userId]
        );
        return (int)($row->tenant_id ?? 0);
    }

    /**
     * v1.2: Holt Kundenstatus fuer Tenant.
     *  - purchases_count:   Anzahl bezahlter Feature-Kaeufe
     *  - member_since:      Datum des ersten Kaufs (NULL wenn keine)
     *  - total_savings_eur: Kumulative Ersparnis aus Upgrade-Kaeufen
     *    (price_eur - amount_eur pro Kauf, wo upgrade stattfand)
     *
     * SuperAdmin (tenant_id=1) wird explizit ausgeschlossen.
     */
    private function getCustomerInfo(int $tenantId): array
    {
        $empty = [
            'purchases_count'   => 0,
            'member_since'      => null,
            'total_savings_eur' => 0.0,
        ];

        if ($tenantId <= 0 || $tenantId === 1) {
            return $empty;
        }

        $stats = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt,
                    MIN(purchased_at) AS first_purchase
             FROM feature_purchases
             WHERE tenant_id = ? AND status = 'paid'",
            [$tenantId]
        );
        $count = (int)($stats->cnt ?? 0);
        if ($count === 0) return $empty;

        // Savings berechnen: fuer jeden Kauf bei dem digistore_product_id_upgrade
        // verwendet wurde, Differenz price_eur - amount_eur summieren.
        $savingsRow = $this->db->queryOne(
            "SELECT COALESCE(SUM(GREATEST(0, pf.price_eur - fp.amount_eur)), 0) AS savings
             FROM feature_purchases fp
             JOIN platform_features pf
               ON pf.digistore_product_id_upgrade = fp.digistore_product_id
             WHERE fp.tenant_id = ? AND fp.status = 'paid'",
            [$tenantId]
        );

        return [
            'purchases_count'   => $count,
            'member_since'      => $stats->first_purchase
                ? substr((string)$stats->first_purchase, 0, 10)
                : null,
            'total_savings_eur' => (float)($savingsRow->savings ?? 0),
        ];
    }
}

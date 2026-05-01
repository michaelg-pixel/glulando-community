<?php
/**
 * glulando.de - AffiliateSalesRecorder v1.0 (Lite)
 *
 * Schreibt DS24-IPN-Events in die affiliate_sales-Tabelle.
 * Aufruf erfolgt aus BillingController::digistore24Webhook().
 *
 * Tenant-Aufloesung: Affiliate-Code aus DS24 IPN -> affiliates.digistore_vendor_id -> webapp_id
 * Member-Aufloesung: Buyer-Email -> users (im selben Tenant)
 * Idempotency: UNIQUE (ds24_order_id, ds24_billing_type) - INSERT IGNORE
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateSalesRecorder
{
    /**
     * Dispatcher: routet DS24-Events in die richtige Methode.
     * Returns true wenn ein Eintrag geschrieben/aktualisiert wurde.
     */
    public static function dispatch(string $event, array $data): bool
    {
        try {
            switch ($event) {
                case 'payment':
                case 'subscription_payment':
                case 'rebill':
                    return self::recordPayment($event, $data);
                case 'refund':
                    return self::markStatus($data, 'refunded');
                case 'chargeback':
                    return self::markStatus($data, 'chargeback');
                case 'subscription_cancelled':
                case 'subscription.cancelled':
                    // Nur informativ - aktive Subs werden nicht zurueckgenommen
                    return false;
            }
        } catch (\Throwable $e) {
            error_log('[AffiliateSalesRecorder] Fehler: ' . $e->getMessage());
        }
        return false;
    }

    /** Eintrag fuer payment/subscription_payment/rebill */
    private static function recordPayment(string $event, array $data): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;

        $db = Database::getInstance();
        if (!self::tableExists($db)) return false;

        $affiliate = self::resolveAffiliate($db, $data);
        if (!$affiliate) {
            // Kein Affiliate-Match - nicht unser Sale
            return false;
        }

        $webappId = (int)$affiliate->webapp_id;
        if ($webappId <= 0) return false;

        $userId = self::resolveMember($db, $affiliate, (string)($data['email'] ?? ''));

        // Billing-Type Mapping
        $billingType = ($event === 'rebill' || $event === 'subscription_payment') ? 'subscription' : 'single';

        $saleAmount = (float)($data['amount_brutto'] ?? $data['billing_amount'] ?? 0);
        $commissionAmount = (float)($data['affiliate_commission'] ?? 0);
        if ($commissionAmount <= 0 && !empty($affiliate->commission_rate)) {
            $commissionAmount = round($saleAmount * ((float)$affiliate->commission_rate / 100), 2);
        }

        $productId = (string)($data['product_id'] ?? '');
        $productName = (string)($data['product_name'] ?? $data['product_name_intern'] ?? '');
        $currency = (string)($data['currency'] ?? 'EUR');
        $buyerEmail = (string)($data['email'] ?? '');
        $buyerFirst = (string)($data['address_first_name'] ?? $data['first_name'] ?? '');
        $buyerLast  = (string)($data['address_last_name'] ?? $data['last_name'] ?? '');

        // Status: payment + rebill werden direkt 'approved' (DS24 garantiert Provision nach Widerrufsfrist)
        // Refunds werden separat ueber markStatus('refunded') behandelt
        $status = 'approved';

        $rawPayload = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        $db->execute(
            "INSERT IGNORE INTO affiliate_sales
             (webapp_id, user_id, ds24_order_id, ds24_billing_type, product_id, product_name,
              sale_amount, commission_amount, currency, buyer_email, buyer_first_name, buyer_last_name,
              status, raw_payload)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $webappId, $userId, $orderId, $billingType, $productId, $productName ?: null,
                $saleAmount, $commissionAmount, $currency,
                $buyerEmail ?: null, $buyerFirst ?: null, $buyerLast ?: null,
                $status, $rawPayload
            ]
        );

        error_log("[AffiliateSalesRecorder] Sale erfasst: order={$orderId}, webapp={$webappId}, user=" . ($userId ?? 'NULL') . ", commission={$commissionAmount}");
        return true;
    }

    /** Status-Update fuer existierenden Sale (refund, chargeback) */
    private static function markStatus(array $data, string $newStatus): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;
        $db = Database::getInstance();
        if (!self::tableExists($db)) return false;

        $count = $db->execute(
            "UPDATE affiliate_sales SET status = ? WHERE ds24_order_id = ?",
            [$newStatus, $orderId]
        );
        if ($count > 0) {
            error_log("[AffiliateSalesRecorder] Status-Update: order={$orderId} -> {$newStatus}");
            return true;
        }
        return false;
    }

    /**
     * Affiliate aus DS24-Daten aufloesen.
     * Sucht in folgenden Reihenfolge:
     *   1. data['affiliate'] -> affiliates.digistore_vendor_id
     *   2. data['affiliate'] -> affiliates.promo_code
     */
    private static function resolveAffiliate(Database $db, array $data): ?object
    {
        $code = (string)($data['affiliate'] ?? '');
        if ($code === '') return null;

        $aff = $db->queryOne(
            "SELECT id, user_id, webapp_id, digistore_vendor_id, promo_code, commission_rate
             FROM affiliates
             WHERE (digistore_vendor_id = ? OR promo_code = ?) AND status = 'active'
             LIMIT 1",
            [$code, $code]
        );
        return $aff ?: null;
    }

    /**
     * Member-Auflosung: Buyer-Email -> users im Tenant des Affiliate-Webapps.
     * Falls kein Member-Match, wird user_id NULL zurueckgegeben (Sale wird trotzdem erfasst).
     */
    private static function resolveMember(Database $db, object $affiliate, string $email): ?int
    {
        $email = strtolower(trim($email));
        if ($email === '' || (int)$affiliate->webapp_id <= 0) return null;

        $tenant = $db->queryOne(
            "SELECT tenant_id FROM webapps WHERE id = ? LIMIT 1",
            [(int)$affiliate->webapp_id]
        );
        if (!$tenant) return null;

        $user = $db->queryOne(
            "SELECT id FROM users WHERE email = ? AND tenant_id = ? AND role IN ('member','free') LIMIT 1",
            [$email, (int)$tenant->tenant_id]
        );
        return $user ? (int)$user->id : null;
    }

    private static function tableExists(Database $db): bool
    {
        $r = $db->queryOne(
            "SELECT COUNT(*) AS c FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'affiliate_sales'"
        );
        return $r && (int)$r->c > 0;
    }
}

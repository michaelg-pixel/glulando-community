<?php
/**
 * glulando.de — Pending Plan Purchase Helper v1.1
 *
 * v1.1 04.05.2026: sendPendingActivation()-Aufruf ENTFERNT.
 *       Nach DS24-Kauf wird KEINE "Kauf bestaetigt"-Mail mehr versendet.
 *       Der Kunde bekommt nur noch die DS24-Bestellbestaetigung (von DS24
 *       selbst) + nach Setup die "Zugang aktiviert"-Mail aus dem
 *       PendingFeaturePurchaseResolver.
 *
 * Wird vom BillingController::handleDigistorePayment fuer Plan-Kaeufe genutzt
 * (Pro Lifetime, Starter/Pro/Business/Enterprise Subscription), wenn:
 *   (a) der Kaeufer noch keinen Account hat, oder
 *   (b) der Kaeufer existiert nur als Free-Member ohne eigenen Tenant.
 *
 * Statt direkt einen Account anzulegen, wird ein feature_purchases-Eintrag
 * mit feature_key='plan_<plan>_<billing>' und status='pending_signup' erstellt.
 * DS24 leitet den Kaeufer ueber die Thank-You-URL direkt zur Setup-Seite weiter,
 * die Pending-Mail ist daher unnoetig (und wuerde nur Inbox-Clutter erzeugen).
 *
 * Sobald er sich auf der Signup-Seite registriert (AuthController::signupAdmin),
 * loest PendingFeaturePurchaseResolver::resolveForEmail() den Pending-Eintrag
 * ein und upgraded den frisch angelegten Tenant auf den gekauften Plan.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PendingPlanPurchaseHelper
{
    public static function logPending(
        string $email,
        string $productId,
        string $orderId,
        float $amount,
        array $rawData,
        string $plan,
        string $billing
    ): void {
        $email = strtolower(trim($email));
        if ($email === '' || $plan === '' || $orderId === '') return;

        $db = Database::getInstance();
        $billing    = $billing !== '' ? $billing : 'monthly';
        $featureKey = 'plan_' . $plan . '_' . $billing;

        // De-Dup: existiert schon ein Eintrag fuer diese Order + Feature?
        $exists = $db->queryOne(
            "SELECT id FROM feature_purchases
             WHERE digistore_order_id = ? AND feature_key = ? LIMIT 1",
            [$orderId, $featureKey]
        );
        if ($exists) {
            error_log("[PendingPlan] Duplikat ignoriert: Order {$orderId} (Feature {$featureKey})");
            return;
        }

        try {
            $db->insert(
                "INSERT INTO feature_purchases
                 (webapp_id, tenant_id, feature_key, digistore_order_id, digistore_product_id,
                  amount_eur, status, purchased_at, raw_ipn_payload, pending_email)
                 VALUES (0, 0, ?, ?, ?, ?, 'pending_signup', NOW(), ?, ?)",
                [$featureKey, $orderId, $productId, $amount, json_encode($rawData), $email]
            );
            error_log("[PendingPlan] Pending angelegt: {$email} -> {$featureKey} (Order {$orderId})");
            // v1.1: KEINE Pending-Mail mehr. Erst nach Account-Setup geht
            //       die "Zugang aktiviert"-Mail raus (PendingFeaturePurchaseResolver).
        } catch (\Throwable $e) {
            error_log('[PendingPlan] Fehler: ' . $e->getMessage());
        }
    }
}

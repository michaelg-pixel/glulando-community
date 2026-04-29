<?php
/**
 * glulando.de — Pending Plan Purchase Helper v1.0
 *
 * Wird vom BillingController::handleDigistorePayment fuer Plan-Kaeufe genutzt
 * (Pro Lifetime, Starter/Pro/Business/Enterprise Subscription), wenn:
 *   (a) der Kaeufer noch keinen Account hat, oder
 *   (b) der Kaeufer existiert nur als Free-Member ohne eigenen Tenant.
 *
 * Statt direkt einen Account anzulegen, wird ein feature_purchases-Eintrag
 * mit feature_key='plan_<plan>_<billing>' und status='pending_signup' erstellt,
 * und der Kaeufer bekommt eine Setup-Link-Mail mit Link zur /admin/signup-Seite
 * (vorausgefuellt mit seiner E-Mail).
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

            // Setup-Link-Mail (re-uses PlatformPurchaseMailService::sendPendingActivation).
            // Das Mail-Template ist §356 Abs.5 BGB konform und enthaelt Bestellnummer,
            // Betrag, Email + Link zur /admin/signup-Seite mit vorausgefuellter Email.
            $fakeFeature = (object)[
                'feature_key' => $featureKey,
                'label'       => self::planLabel($plan, $billing),
                'icon'        => self::planIcon($plan),
            ];
            (new PlatformPurchaseMailService())
                ->sendPendingActivation($email, $fakeFeature, $orderId, $amount);
        } catch (\Throwable $e) {
            error_log('[PendingPlan] Fehler: ' . $e->getMessage());
        }
    }

    private static function planLabel(string $plan, string $billing): string
    {
        $names = [
            'starter'    => 'Starter',
            'pro'        => 'Pro',
            'business'   => 'Business',
            'enterprise' => 'Enterprise',
        ];
        $billings = [
            'monthly'  => 'Monatsplan',
            'yearly'   => 'Jahresplan',
            'lifetime' => 'Lifetime',
        ];
        $name = $names[$plan] ?? ucfirst($plan);
        $bill = $billings[$billing] ?? '';
        return trim("Glulando {$name} {$bill}");
    }

    private static function planIcon(string $plan): string
    {
        return match ($plan) {
            'enterprise' => "\u{1F451}",
            'business'   => "\u{1F48E}",
            'pro'        => "\u{1F680}",
            default      => "\u{2B50}",
        };
    }
}

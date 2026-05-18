<?php
/**
 * glulando.de - Platform Digistore24 Webhook v2.0
 *
 * v2.0: FIX amount_eur war immer 0 in feature_purchases.
 *       DS24 sendet im IPN-Payload NICHT 'amount', sondern 'amount_netto'
 *       (Preis ohne MwSt) und 'amount_brutto' (mit MwSt). Beide Felder
 *       jetzt mit Fallback-Kette ausgewertet, sodass der Netto-Umsatz
 *       korrekt in feature_purchases.amount_eur landet.
 *       Backfill der bestehenden Eintraege bereits per SQL erfolgt.
 *
 * v1.9: handleRefund - Spezialbehandlung fuer feature_key='lifetime_future_upgrades':
 *       Setzt tenants.lifetime_upgrades=0 und laesst ALLE feature_flags mit
 *       source='lifetime' fuer den Tenant in der Grace-Period (+7 Tage) ablaufen.
 *
 * v1.8: handleRefund ruft RefundDisputeService::disputePlatformRefund
 *       fuer automatische §356 Abs. 5 BGB Einspruchs-Mail an Michael
 *       (TO) + Digistore24-Support (BCC) bei jedem Refund-IPN.
 *
 * v1.7: HTML-Mail-Logik nach PlatformPurchaseMailService ausgelagert.
 * v1.6: handlePayment akzeptiert auch role='superadmin'. Email strtolower.
 * v1.5: handlePayment - User-Lookup via tenants.owner_user_id.
 * v1.4: §356 BGB rechtssichere HTML-Bestaetigungsmail.
 * v1.3: + Erkennt auch digistore_product_id_upgrade bei Feature-Lookup.
 * v1.2: + handleDelegated() als oeffentliche Methode fuer Option A.
 * v1.1: IPN-Passphrase aus webapp_api_configs statt .env
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\PlatformPurchaseMailService;
use Glulando\Services\RefundDisputeService;
use Glulando\Services\EncryptionService;

class PlatformDigistoreController
{
    private Database $db;
    private FeatureService $svc;
    private PlatformPurchaseMailService $mailer;

    public function __construct()
    {
        $this->db     = Database::getInstance();
        $this->svc    = new FeatureService();
        $this->mailer = new PlatformPurchaseMailService();
    }

    public function webhook(array $params = []): void
    {
        $data = $_POST;
        if (!$this->verifyIpn($data)) {
            error_log('[PlatformDS24] Ungueltige IPN-Signatur');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }
        $result = $this->processEvent($data);
        Response::success($result + ['message' => 'OK']);
    }

    public function handleDelegated(array $data): array
    {
        return $this->processEvent($data);
    }

    public function isPlatformFeatureProduct(string $productId): bool
    {
        if (!$productId) return false;
        $row = $this->db->queryOne(
            "SELECT 1 AS x FROM platform_features
             WHERE digistore_product_id = ? OR digistore_product_id_upgrade = ? LIMIT 1",
            [$productId, $productId]
        );
        return !!$row;
    }

    /**
     * v2.0: Zentrale Extraktion des Netto-Umsatzes aus DS24-IPN-Payload.
     * DS24 sendet 'amount_netto' (ohne MwSt) und 'amount_brutto' (mit MwSt).
     * Wir speichern Netto, weil das der Produktpreis ist.
     */
    private function extractAmount(array $data): float
    {
        $candidates = ['amount_netto', 'amount_brutto', 'billing_amount', 'amount'];
        foreach ($candidates as $key) {
            if (isset($data[$key]) && $data[$key] !== '' && $data[$key] !== null) {
                $val = (float)$data[$key];
                if ($val > 0) return $val;
            }
        }
        return 0.0;
    }

    // ═══════════════════════════════════════════════════
    // INTERNAL EVENT DISPATCH
    // ═══════════════════════════════════════════════════

    private function processEvent(array $data): array
    {
        $event     = $data['event']      ?? '';
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');

        if ($email !== '') $data['email'] = $email;

        error_log("[PlatformDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        $dedupKey = "{$event}:{$orderId}:{$productId}";
        if ($orderId) {
            $dup = $this->db->queryOne(
                "SELECT id FROM audit_log WHERE action = 'platform_ds24_ipn' AND old_value = ?",
                [$dedupKey]
            );
            if ($dup) return ['status' => 'duplicate', 'order_id' => $orderId];
        }

        $result = match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($data),
            'refund'                          => $this->handleRefund($data),
            default                           => ['status' => 'ignored', 'reason' => "event_{$event}"],
        };

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
             VALUES (0, 'platform_ds24_ipn', 'feature_purchase', 0, ?, ?, ?)",
            [$dedupKey, json_encode([
                'event' => $event, 'product_id' => $productId, 'email' => $email, 'result' => $result
            ]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        return $result;
    }

    private function handlePayment(array $data): array
    {
        $email     = strtolower(trim($data['email']     ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        // v2.0: amount_netto/amount_brutto statt nicht-existierendem 'amount'
        $amount    = $this->extractAmount($data);

        if (!$email || !$productId) return ['status' => 'invalid', 'reason' => 'missing_email_or_product'];

        $feature = $this->db->queryOne(
            "SELECT feature_key, label, icon, digistore_product_id, digistore_product_id_upgrade
             FROM platform_features
             WHERE digistore_product_id = ? OR digistore_product_id_upgrade = ? LIMIT 1",
            [$productId, $productId]
        );
        if (!$feature) {
            error_log("[PlatformDS24] Unbekanntes Produkt: {$productId}");
            return ['status' => 'unknown_product', 'product_id' => $productId];
        }

        $isUpgrade = ((string)$feature->digistore_product_id_upgrade === $productId);

        $user = $this->db->queryOne(
            "SELECT u.id, u.tenant_id, u.email, u.first_name, u.last_name, u.active_webapp_id, u.role
             FROM users u
             JOIN tenants t ON t.id = u.tenant_id AND t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin', 'superadmin')
             LIMIT 1",
            [$email]
        );

        if (!$user) {
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data, $feature);
            return ['status' => 'pending_admin_signup', 'email' => $email];
        }

        $webappId = (int)($user->active_webapp_id ?? 0);
        if (!$webappId) {
            $wa = $this->db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                [$user->tenant_id]
            );
            $webappId = $wa ? (int)$wa->id : 0;
        }
        if (!$webappId) {
            error_log("[PlatformDS24] Keine WebApp fuer Admin-User {$user->id}");
            return ['status' => 'no_webapp', 'user_id' => $user->id];
        }

        try {
            $res = $this->svc->registerPurchase(
                $webappId, (int)$user->tenant_id, $feature->feature_key,
                $orderId, $productId, $amount, $data
            );

            error_log("[PlatformDS24] " . ($isUpgrade ? 'UPGRADE' : 'REGULAR') . " Feature '{$feature->feature_key}' fuer User {$user->id} / Webapp {$webappId} aktiviert (Order: {$orderId}, Amount: {$amount}\u{20AC})");

            $this->mailer->sendActivationConfirmed($user, $feature, $orderId, $amount);

            return [
                'status'        => 'granted',
                'feature'       => $feature->feature_key,
                'purchase_type' => $isUpgrade ? 'upgrade' : 'regular',
                'user_id'       => (int)$user->id,
                'webapp_id'     => $webappId,
                'amount_eur'    => $amount,
                'service'       => $res,
            ];
        } catch (\Throwable $e) {
            error_log("[PlatformDS24] registerPurchase Fehler: " . $e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }

    private function handleRefund(array $data): array
    {
        $orderId = (string)($data['order_id'] ?? '');
        if (!$orderId) return ['status' => 'invalid', 'reason' => 'no_order_id'];

        $purchase = $this->db->queryOne(
            "SELECT id, webapp_id, tenant_id, feature_key
             FROM feature_purchases WHERE digistore_order_id = ? AND status = 'paid' LIMIT 1",
            [$orderId]
        );
        if (!$purchase) {
            error_log("[PlatformDS24] Refund fuer unbekannte Order: {$orderId}");
            return ['status' => 'unknown_order', 'order_id' => $orderId];
        }

        $graceEnd = date('Y-m-d H:i:s', strtotime('+7 days'));
        $this->db->execute(
            "UPDATE feature_purchases SET status = 'refunded', refunded_at = NOW(), grace_until = ? WHERE id = ?",
            [$graceEnd, $purchase->id]
        );
        $this->db->execute(
            "UPDATE feature_flags SET expires_at = ? WHERE webapp_id = ? AND feature = ?",
            [$graceEnd, $purchase->webapp_id, $purchase->feature_key]
        );

        error_log("[PlatformDS24] Refund: Feature '{$purchase->feature_key}' bei Webapp {$purchase->webapp_id} laeuft ab am {$graceEnd}");

        // v1.9: Lifetime-Refund - alle feature_flags mit source='lifetime' ablaufen lassen
        if ($purchase->feature_key === 'lifetime_future_upgrades' && (int)$purchase->tenant_id > 0) {
            $this->db->execute(
                "UPDATE tenants SET lifetime_upgrades = 0 WHERE id = ?",
                [(int)$purchase->tenant_id]
            );
            $webapps = $this->db->query(
                "SELECT id FROM webapps WHERE tenant_id = ?",
                [(int)$purchase->tenant_id]
            );
            $expired = 0;
            foreach ($webapps as $wa) {
                $r = $this->db->execute(
                    "UPDATE feature_flags SET expires_at = ?
                     WHERE webapp_id = ? AND source = 'lifetime'
                       AND (expires_at IS NULL OR expires_at > ?)",
                    [$graceEnd, (int)$wa->id, $graceEnd]
                );
                $expired += is_numeric($r) ? (int)$r : 0;
            }
            error_log("[PlatformDS24] Lifetime-Refund: Tenant {$purchase->tenant_id} - lifetime_upgrades=0, source='lifetime' Flags ({$expired}) laufen ab am {$graceEnd}");
        }

        // v1.8: Auto-Dispute mit allen Beweisen
        try {
            (new RefundDisputeService())->disputePlatformRefund($orderId);
        } catch (\Throwable $e) {
            error_log('[PlatformDS24] Auto-Dispute Fehler: ' . $e->getMessage());
        }

        return ['status' => 'refunded_with_grace', 'feature' => $purchase->feature_key, 'expires_at' => $graceEnd];
    }

    private function logPendingPurchase(string $email, string $productId, string $orderId, float $amount, array $raw, object $feature): void
    {
        try {
            $this->db->insert(
                "INSERT INTO feature_purchases
                    (webapp_id, tenant_id, feature_key, digistore_order_id, digistore_product_id,
                     amount_eur, status, purchased_at, raw_ipn_payload, pending_email)
                 VALUES (0, 0, ?, ?, ?, ?, 'pending_signup', NOW(), ?, ?)",
                [$feature->feature_key, $orderId, $productId, $amount, json_encode($raw), $email]
            );
            error_log("[PlatformDS24] Pending-Purchase angelegt fuer {$email} (Feature: {$feature->feature_key}, Amount: {$amount}\u{20AC})");

            $this->mailer->sendPendingActivation($email, $feature, $orderId, $amount);
        } catch (\Throwable $e) {
            error_log('[PlatformDS24] Pending-Log/Mail Fehler: ' . $e->getMessage());
        }
    }

    private function verifyIpn(array $data): bool
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) {
            error_log('[PlatformDS24] Kein webapp_id im Context');
            return false;
        }

        $ipnPassword = '';
        try {
            $row = $this->db->queryOne(
                "SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?",
                [$webappId]
            );
            if ($row && !empty($row->digistore_ipn_password)) {
                $decrypted = EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
                if (!empty($decrypted)) $ipnPassword = $decrypted;
            }
        } catch (\Throwable $e) {
            error_log('[PlatformDS24] IPN-Lookup Fehler: ' . $e->getMessage());
        }

        if (empty($ipnPassword)) {
            error_log("[PlatformDS24] WARN: Kein IPN-Passwort fuer webapp_id={$webappId}.");
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        if (empty($shaSign)) return false;

        unset($data['sha_sign']);
        ksort($data);

        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}

<?php
/**
 * glulando.de - Platform Digistore24 Webhook v1.7
 *
 * v1.7: HTML-Mail-Logik nach PlatformPurchaseMailService ausgelagert.
 *       + Pending-Mail wird jetzt direkt nach IPN-Eingang gesendet
 *         ("Kauf erhalten, Account einrichten") - bisher fehlte das.
 *       + Upsell-Mail (sofortige Aktivierung bei bestehendem Admin)
 *         nutzt jetzt MailService::sendActivationConfirmed (§356).
 *       Bisherige private sendConfirmationMail entfernt (Logik im Service).
 *
 * v1.6: Bugfixes nach Bug-Check:
 *       (A) handlePayment akzeptiert jetzt auch role='superadmin' als Owner-User.
 *       (B) Email wird durchgaengig strtolower-normalisiert.
 *
 * v1.5: handlePayment - User-Lookup via tenants.owner_user_id (Upsell vs.
 *       pending_signup-Trennung).
 *
 * v1.4: §356 BGB rechtssichere HTML-Bestaetigungsmail (jetzt im Service).
 * v1.3: + Erkennt auch digistore_product_id_upgrade bei Feature-Lookup.
 * v1.2: + handleDelegated() als oeffentliche Methode fuer Option A.
 * v1.1: IPN-Passphrase aus webapp_api_configs statt .env
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\PlatformPurchaseMailService;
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

    // ═══════════════════════════════════════════════════
    // INTERNAL EVENT DISPATCH
    // ═══════════════════════════════════════════════════

    private function processEvent(array $data): array
    {
        $event     = $data['event']      ?? '';
        // v1.6 (B): durchgaengig lowercase, sonst Mismatch zu signupAdmin pending_email lookup
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');

        // v1.6 (B): normalisierte Email zurueck in $data, damit nachgelagerte Methoden konsistent sind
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
        // v1.6 (B): lowercase als Doppelsicherung falls handlePayment direkt aufgerufen wird
        $email     = strtolower(trim($data['email']     ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        $amount    = (float)($data['amount']      ?? 0);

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

        // v1.5 + v1.6 (A): Suche bestehenden Admin-User (oder Superadmin) der eine eigene
        // Community besitzt (Upsell-Fall). Bestandsmember ohne eigene Admin-Community
        // gehen zu pending_signup.
        $user = $this->db->queryOne(
            "SELECT u.id, u.tenant_id, u.email, u.first_name, u.last_name, u.active_webapp_id, u.role
             FROM users u
             JOIN tenants t ON t.id = u.tenant_id AND t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin', 'superadmin')
             LIMIT 1",
            [$email]
        );

        if (!$user) {
            // v1.7: Pending-Logging UND Pending-Mail ("Kauf erhalten, Account einrichten")
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data, $feature);
            return ['status' => 'pending_admin_signup', 'email' => $email];
        }

        // Upsell-Flow: User hat eigene Admin-Webapp -> Feature dort aktivieren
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

            error_log("[PlatformDS24] " . ($isUpgrade ? 'UPGRADE' : 'REGULAR') . " Feature '{$feature->feature_key}' fuer User {$user->id} / Webapp {$webappId} aktiviert (Order: {$orderId})");

            // v1.7: §356-konforme Aktivierungs-Mail via Service
            $this->mailer->sendActivationConfirmed($user, $feature, $orderId, $amount);

            return [
                'status'        => 'granted',
                'feature'       => $feature->feature_key,
                'purchase_type' => $isUpgrade ? 'upgrade' : 'regular',
                'user_id'       => (int)$user->id,
                'webapp_id'     => $webappId,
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
        return ['status' => 'refunded_with_grace', 'feature' => $purchase->feature_key, 'expires_at' => $graceEnd];
    }

    /**
     * v1.7: Signatur erweitert um $feature-Object (statt nur featureKey-String),
     * damit die Pending-Mail den vollen Feature-Kontext (label, icon) hat.
     */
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
            error_log("[PlatformDS24] Pending-Purchase angelegt fuer {$email} (Feature: {$feature->feature_key})");

            // v1.7: Pending-Mail "Kauf erhalten, Account einrichten" (kein §356, da Ausfuehrung wartet)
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

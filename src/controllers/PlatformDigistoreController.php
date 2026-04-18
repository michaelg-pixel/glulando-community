<?php
/**
 * glulando.de — Platform Digistore24 Webhook v1.2
 *
 * v1.2: + handleDelegated() als oeffentliche Methode fuer Option A
 *         (globale IPN-URL). Der MemberDigistoreController pruft ob das
 *         Produkt ein Platform-Feature ist und delegiert den Call hier hin.
 *       Nun auch benutzbar als:
 *         - Direkt-Webhook:  POST /api/webhooks/digistore24/features
 *         - Delegiert:        MemberDigistoreController ruft handleDelegated()
 *
 * v1.1: IPN-Passphrase aus webapp_api_configs statt .env
 *
 * Dedizierter Webhook fuer PLATTFORM-Feature-Kaeufe (Ebene 1).
 *
 * Flow:
 *  1. Digistore ruft Webhook bei Kauf auf
 *  2. IPN-Signatur pruefen (oder delegiert: bereits vom Member-Controller geprueft)
 *  3. Produkt-ID → Feature-Key via platform_features
 *  4. Kaeufer via email → User → Tenant → WebApp
 *  5. FeatureService::registerPurchase() → Feature beim Kaeufer freigeschaltet
 *  6. Bestaetigungs-Mail
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\MailService;
use Glulando\Services\EncryptionService;

class PlatformDigistoreController
{
    private Database $db;
    private FeatureService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new FeatureService();
    }

    /**
     * Direkter Webhook-Einstieg (fuer separate IPN-URL-Konfiguration).
     * Prueft Signatur und verarbeitet dann Event.
     */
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

    /**
     * v1.2: Delegations-Einstieg fuer MemberDigistoreController (Option A).
     * Die Signatur wurde bereits dort geprueft. Wir verarbeiten das Event
     * und schreiben unseren eigenen Audit-Log-Eintrag.
     *
     * Der Aufrufer macht danach Response::success() — wir selbst senden keine.
     *
     * @return array Verarbeitungs-Ergebnis (status, feature, user_id, etc.)
     */
    public function handleDelegated(array $data): array
    {
        return $this->processEvent($data);
    }

    /**
     * Schneller Check: Ist das uebergebene Produkt-ID ein Platform-Feature?
     * Wird vom MemberDigistoreController genutzt um zu entscheiden, ob
     * der Call an uns delegiert werden soll.
     */
    public function isPlatformFeatureProduct(string $productId): bool
    {
        if (!$productId) return false;
        $row = $this->db->queryOne(
            "SELECT 1 AS x FROM platform_features WHERE digistore_product_id = ? LIMIT 1",
            [$productId]
        );
        return !!$row;
    }

    // ═══════════════════════════════════════════════════
    // INTERNAL EVENT DISPATCH
    // ═══════════════════════════════════════════════════

    private function processEvent(array $data): array
    {
        $event     = $data['event']      ?? '';
        $email     = trim($data['email'] ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');

        error_log("[PlatformDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        // Dedup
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

        // Audit-Log
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
             VALUES (0, 'platform_ds24_ipn', 'feature_purchase', 0, ?, ?, ?)",
            [$dedupKey, json_encode([
                'event' => $event, 'product_id' => $productId, 'email' => $email,
                'result' => $result
            ]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        return $result;
    }

    private function handlePayment(array $data): array
    {
        $email     = trim($data['email']     ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');
        $amount    = (float)($data['amount']      ?? 0);

        if (!$email || !$productId) {
            return ['status' => 'invalid', 'reason' => 'missing_email_or_product'];
        }

        $feature = $this->db->queryOne(
            "SELECT feature_key, label, icon FROM platform_features WHERE digistore_product_id = ? LIMIT 1",
            [$productId]
        );
        if (!$feature) {
            error_log("[PlatformDS24] Unbekanntes Produkt: {$productId}");
            return ['status' => 'unknown_product', 'product_id' => $productId];
        }

        $user = $this->db->queryOne(
            "SELECT id, tenant_id, email, first_name, last_name, active_webapp_id, role
             FROM users WHERE email = ? LIMIT 1",
            [$email]
        );

        if (!$user) {
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data, $feature->feature_key);
            return ['status' => 'pending_user_signup', 'email' => $email];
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
            error_log("[PlatformDS24] Keine WebApp fuer User {$user->id}");
            return ['status' => 'no_webapp', 'user_id' => $user->id];
        }

        try {
            $res = $this->svc->registerPurchase(
                $webappId,
                (int)$user->tenant_id,
                $feature->feature_key,
                $orderId,
                $productId,
                $amount,
                $data
            );

            error_log("[PlatformDS24] ✓ Feature '{$feature->feature_key}' fuer User {$user->id} / Webapp {$webappId} aktiviert (Order: {$orderId})");

            $this->sendConfirmationMail($user, $feature, $orderId, $amount);

            return [
                'status'    => 'granted',
                'feature'   => $feature->feature_key,
                'user_id'   => (int)$user->id,
                'webapp_id' => $webappId,
                'service'   => $res,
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

        return [
            'status'     => 'refunded_with_grace',
            'feature'    => $purchase->feature_key,
            'expires_at' => $graceEnd,
        ];
    }

    private function logPendingPurchase(string $email, string $productId, string $orderId, float $amount, array $raw, string $featureKey): void
    {
        try {
            $this->db->insert(
                "INSERT INTO feature_purchases
                    (webapp_id, tenant_id, feature_key, digistore_order_id, digistore_product_id,
                     amount_eur, status, purchased_at, raw_ipn_payload, pending_email)
                 VALUES (0, 0, ?, ?, ?, ?, 'pending_signup', NOW(), ?, ?)",
                [$featureKey, $orderId, $productId, $amount, json_encode($raw), $email]
            );
            error_log("[PlatformDS24] Pending-Purchase angelegt fuer {$email} (Feature: {$featureKey})");
        } catch (\Throwable $e) {
            error_log('[PlatformDS24] Pending-Log Fehler: ' . $e->getMessage());
        }
    }

    private function sendConfirmationMail(object $user, object $feature, string $orderId, float $amount): void
    {
        try {
            $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Hallo';
            $subject = "🎉 {$feature->label} wurde für dich freigeschaltet";
            $body = "Hallo {$name},\n\n"
                  . "deine Zahlung ist eingegangen und dein neues Feature ist ab sofort aktiv:\n\n"
                  . "   {$feature->icon}  {$feature->label}\n\n"
                  . "Bestellnummer: {$orderId}\n"
                  . "Betrag: " . number_format($amount, 2, ',', '.') . " €\n\n"
                  . "Logge dich jetzt in dein Admin-Dashboard ein und starte direkt durch.\n\n"
                  . "Bei Fragen melde dich beim Support.\n\n"
                  . "Beste Grüße\n"
                  . "Dein Glulando-Team";
            (new MailService())->send($user->email, $subject, $body);
        } catch (\Throwable $e) {
            error_log('[PlatformDS24] Mail-Fehler: ' . $e->getMessage());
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
            if ($value !== '') {
                $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
            }
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}

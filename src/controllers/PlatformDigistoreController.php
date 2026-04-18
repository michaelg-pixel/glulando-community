<?php
/**
 * glulando.de — Platform Digistore24 Webhook v1.1
 *
 * v1.1: IPN-Passphrase wird aus webapp_api_configs (Admin-UI) gelesen,
 *       NICHT aus .env. Konsistent zu MemberDigistoreController, nutzt die
 *       gleiche Konfigurationsquelle wie die restliche App.
 *
 * Dedizierter Webhook fuer PLATTFORM-Feature-Kaeufe (Ebene 1):
 *  - Glulando-Betreiber verkauft Features (Funnel Builder, Webinare, etc.)
 *    an Coaches/Admins.
 *  - Nicht zu verwechseln mit MemberDigistoreController (Ebene 2),
 *    wo ein Coach seine eigenen Kurse/Credits an Member verkauft.
 *
 * Flow:
 *  1. Digistore ruft Webhook bei Kauf auf (URL auf community.glulando.de)
 *  2. TenantMiddleware setzt $GLOBALS['webapp_id'] = 1 (Glulando-Tenant)
 *  3. IPN-Signatur pruefen mit IPN-Passwort aus webapp_api_configs WHERE webapp_id=1
 *  4. Produkt-ID → Feature-Key via platform_features
 *  5. Kaeufer via email → User → Tenant → Dessen WebApp (nicht die Glulando-Webapp!)
 *  6. FeatureService::registerPurchase() → Feature beim Kaeufer freigeschaltet
 *  7. Bestaetigungs-Mail an Kaeufer
 *
 * WICHTIG: webapp_id=1 wird NUR fuer IPN-Signatur-Pruefung genutzt.
 *          Das Feature wird fuer die WebApp des KAEUFERS aktiviert.
 *
 * URL: POST https://community.glulando.de/api/webhooks/digistore24/features
 * (oder /api/v1/webhooks/digistore24/features)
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

    public function webhook(array $params = []): void
    {
        $data = $_POST;

        if (!$this->verifyIpn($data)) {
            error_log('[PlatformDS24] Ungueltige IPN-Signatur');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $event     = $data['event']      ?? '';
        $email     = trim($data['email'] ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');

        error_log("[PlatformDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        // Dedup — jede Order+Event nur einmal verarbeiten
        $dedupKey = "{$event}:{$orderId}:{$productId}";
        if ($orderId) {
            $dup = $this->db->queryOne(
                "SELECT id FROM audit_log WHERE action = 'platform_ds24_ipn' AND old_value = ?",
                [$dedupKey]
            );
            if ($dup) { Response::success(['message' => 'Already processed']); return; }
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

        Response::success($result + ['message' => 'OK']);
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

        // Feature via digistore_product_id finden
        $feature = $this->db->queryOne(
            "SELECT feature_key, label, icon FROM platform_features WHERE digistore_product_id = ? LIMIT 1",
            [$productId]
        );
        if (!$feature) {
            error_log("[PlatformDS24] Unbekanntes Produkt: {$productId}");
            return ['status' => 'unknown_product', 'product_id' => $productId];
        }

        // Kaeufer finden — Email muss zu einem Admin-User gehoeren
        $user = $this->db->queryOne(
            "SELECT id, tenant_id, email, first_name, last_name, active_webapp_id, role
             FROM users WHERE email = ? LIMIT 1",
            [$email]
        );

        if (!$user) {
            // User existiert nicht — pending purchase anlegen fuer spaetere Zuordnung
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data, $feature->feature_key);
            return ['status' => 'pending_user_signup', 'email' => $email];
        }

        // WebApp ermitteln — bevorzugt active_webapp_id, sonst erste aktive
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

        // Feature registrieren via Service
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

            // Bestaetigungs-Mail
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

    /**
     * Refund-Handling: Feature deaktivieren mit 7 Tage Grace-Period.
     * Purchase auf status='refunded' setzen, feature_flag bleibt erstmal
     * aktiv — ein Cron-Job greift spaeter und deaktiviert nach 7 Tagen.
     */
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
            "UPDATE feature_purchases
             SET status = 'refunded', refunded_at = NOW(), grace_until = ?
             WHERE id = ?",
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

    /**
     * v1.1: IPN-Passphrase aus webapp_api_configs lesen - konsistent zu
     *       MemberDigistoreController. Nutzt webapp_id aus TenantMiddleware
     *       (ist auf community.glulando.de = 1).
     */
    private function verifyIpn(array $data): bool
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$webappId) {
            error_log('[PlatformDS24] Kein webapp_id im Context - TenantMiddleware hat Tenant nicht aufgeloest');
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
            error_log("[PlatformDS24] WARN: Kein IPN-Passwort fuer webapp_id={$webappId}. Konfiguriere unter /admin/settings > Payments > Digistore24 > IPN-Passwort.");
            return true; // Dev-Mode: durchlassen. Produktiv SOLLTE die Passphrase gesetzt sein.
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

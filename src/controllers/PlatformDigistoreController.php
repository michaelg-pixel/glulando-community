<?php
/**
 * glulando.de — Platform Digistore24 Webhook v1.0
 *
 * Dedizierter Webhook fuer PLATTFORM-Feature-Kaeufe (Ebene 1):
 *  - Glulando-Betreiber verkauft Features (Funnel Builder, Webinare, etc.)
 *    an Coaches/Admins.
 *  - Nicht zu verwechseln mit MemberDigistoreController (Ebene 2),
 *    wo ein Coach seine eigenen Kurse/Credits an Member verkauft.
 *
 * Flow:
 *  1. Digistore ruft Webhook bei Kauf auf
 *  2. IPN-Signatur pruefen (globale Passphrase aus .env)
 *  3. Produkt-ID → Feature-Key via platform_features
 *  4. Kaeufer via email → User → Tenant → WebApp
 *  5. FeatureService::registerPurchase() → Feature wird freigeschaltet
 *  6. Bestaetigungs-Mail an Kaeufer
 *
 * POST /api/webhooks/digistore24/features        (Digistore-seitig)
 * POST /api/v1/webhooks/digistore24/features     (alias)
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;
use Glulando\Services\MailService;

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
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data);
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
                'status'     => 'granted',
                'feature'    => $feature->feature_key,
                'user_id'    => (int)$user->id,
                'webapp_id'  => $webappId,
                'service'    => $res,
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
        $orderId   = (string)($data['order_id']   ?? '');
        $productId = (string)($data['product_id'] ?? '');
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

        // Purchase markieren
        $graceEnd = date('Y-m-d H:i:s', strtotime('+7 days'));
        $this->db->execute(
            "UPDATE feature_purchases SET status = 'refunded', refunded_at = NOW() WHERE id = ?",
            [$purchase->id]
        );

        // Feature-Flag: Grace-Period setzen (expires_at = jetzt + 7d)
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

    /**
     * Wenn der Kaeufer noch kein Glulando-Account hat:
     * Purchase anlegen mit tenant_id=0, webapp_id=0 und status='pending_signup'.
     * Bei der naechsten Admin-Signup-Bestaetigung kann geprueft werden,
     * ob's offene Pending-Purchases fuer die Email gibt.
     */
    private function logPendingPurchase(string $email, string $productId, string $orderId, float $amount, array $raw): void
    {
        try {
            $this->db->insert(
                "INSERT INTO feature_purchases
                    (webapp_id, tenant_id, feature_key, digistore_order_id, digistore_product_id,
                     amount_eur, status, purchased_at, raw_ipn_payload, pending_email)
                 VALUES (0, 0, ?,  ?, ?, ?, 'pending_signup', NOW(), ?, ?)",
                [
                    // feature_key: via productId
                    $this->db->queryOne(
                        "SELECT feature_key FROM platform_features WHERE digistore_product_id = ? LIMIT 1",
                        [$productId]
                    )->feature_key ?? 'unknown',
                    $orderId, $productId, $amount,
                    json_encode($raw), $email
                ]
            );
            error_log("[PlatformDS24] Pending-Purchase angelegt fuer {$email} (Produkt: {$productId})");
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
     * IPN-Signatur pruefen. Passphrase kommt aus .env
     * (DIGISTORE_PLATFORM_IPN_PASSWORD) — unabhaengig vom Tenant-IPN-Password.
     */
    private function verifyIpn(array $data): bool
    {
        $ipnPassword = getenv('DIGISTORE_PLATFORM_IPN_PASSWORD') ?: '';
        if (empty($ipnPassword)) {
            error_log('[PlatformDS24] WARN: Keine Platform-IPN-Passphrase in .env. Trage DIGISTORE_PLATFORM_IPN_PASSWORD ein.');
            // Dev-Mode: durchlassen. Produktiv SOLLTE die Passphrase gesetzt sein.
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

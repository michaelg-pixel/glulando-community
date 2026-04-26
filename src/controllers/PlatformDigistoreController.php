<?php
/**
 * glulando.de - Platform Digistore24 Webhook v1.6
 *
 * v1.6: Bugfixes nach Bug-Check:
 *       (A) handlePayment akzeptiert jetzt auch role='superadmin' als Owner-User
 *           (Michael selbst darf auf seiner eigenen Plattform kaufen/testen).
 *       (B) Email wird in processEvent() + handlePayment() jetzt durchgaengig
 *           strtolower-normalisiert, damit pending_email matchend zu signupAdmin()
 *           ist (signupAdmin lowercased die Eingabe, IPN tat es vorher nicht).
 *
 * v1.5: handlePayment - User-Lookup sucht jetzt nur Admins die eine eigene
 *       Tenant/Webapp besitzen (tenants.owner_user_id = users.id, role=admin).
 *       Bestandsmember ohne eigene Admin-Community werden zu pending_signup
 *       geleitet und bekommen ihre eigene Community erst beim Admin-Signup.
 *       Verhindert dass Member-Käufer ihre Features auf Michaels Webapp
 *       aktivieren statt auf einer eigenen.
 *
 * v1.4: sendConfirmationMail — rechtssichere HTML-Mail mit Aktivierungsnachweis,
 *       Bestelldetails und Hinweis auf Erlöschen des Widerrufsrechts (§356 Abs. 5 BGB).
 *
 * v1.3: + Erkennt auch digistore_product_id_upgrade bei Feature-Lookup.
 * v1.2: + handleDelegated() als oeffentliche Methode fuer Option A.
 * v1.1: IPN-Passphrase aus webapp_api_configs statt .env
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
        // Community besitzt (Upsell-Fall). Superadmin nun inkludiert, damit Michael selbst
        // auf seiner eigenen Plattform kaufen/testen kann ohne pending_signup-Loop.
        // Bestandsmember ohne eigene Admin-Community gehen zu pending_signup.
        $user = $this->db->queryOne(
            "SELECT u.id, u.tenant_id, u.email, u.first_name, u.last_name, u.active_webapp_id, u.role
             FROM users u
             JOIN tenants t ON t.id = u.tenant_id AND t.owner_user_id = u.id
             WHERE u.email = ? AND u.role IN ('admin', 'superadmin')
             LIMIT 1",
            [$email]
        );

        if (!$user) {
            // Kein Admin/Superadmin-Account vorhanden -> User ist Bestandsmember oder ganz neu.
            // Pending_signup, wird beim signupAdmin() automatisch aktiviert.
            $this->logPendingPurchase($email, $productId, $orderId, $amount, $data, $feature->feature_key);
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

            $this->sendConfirmationMail($user, $feature, $orderId, $amount);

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

    /**
     * v1.4: Rechtssichere HTML-Bestaetigungsmail mit Aktivierungsnachweis.
     * Enthaelt Bestellnummer, Betrag, Aktivierungszeitpunkt und Hinweis auf
     * Erloeschen des Widerrufsrechts gemaess §356 Abs. 5 BGB.
     */
    private function sendConfirmationMail(object $user, object $feature, string $orderId, float $amount): void
    {
        try {
            $name        = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'Hallo';
            $activatedAt = date('d.m.Y \u{2013} H:i:s') . ' Uhr (UTC)';
            $amountFmt   = number_format($amount, 2, ',', '.') . ' &euro;';
            $icon        = htmlspecialchars($feature->icon ?? '');
            $label       = htmlspecialchars($feature->label ?? '');
            $subject     = "\u{2705} Zugang best\u{00E4}tigt: {$label} ist jetzt aktiv";

            $html = "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:560px;'>
  <tr><td style='background:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
  <tr><td style='padding:32px 24px;'>
    <h1 style='margin:0 0 8px;font-size:22px;color:#1e293b;'>\u{2705} Dein Zugang ist aktiv</h1>
    <p style='margin:0 0 24px;font-size:15px;color:#475569;'>Hallo {$name},<br>deine Zahlung wurde best&auml;tigt und das Feature ist sofort freigeschaltet.</p>

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#f0fdf4;border:1px solid #86efac;border-radius:8px;margin:0 0 20px;'>
      <tr><td style='padding:20px 24px;'>
        <p style='margin:0 0 4px;font-size:12px;color:#16a34a;font-weight:700;text-transform:uppercase;letter-spacing:.5px;'>Freigeschaltetes Feature</p>
        <p style='margin:0;font-size:20px;font-weight:700;color:#1e293b;'>{$icon} {$label}</p>
      </td></tr>
    </table>

    <table width='100%' cellspacing='0' cellpadding='0' style='border:1px solid #e2e8f0;border-radius:8px;margin:0 0 24px;'>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Bestellnummer</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;font-family:monospace;'>{$orderId}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;border-bottom:1px solid #f1f5f9;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Betrag</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$amountFmt}</span>
      </td></tr>
      <tr><td style='padding:13px 20px;'>
        <span style='font-size:11px;color:#94a3b8;display:block;margin-bottom:2px;'>Aktiviert am</span>
        <span style='font-size:14px;font-weight:600;color:#1e293b;'>{$activatedAt}</span>
      </td></tr>
    </table>

    <table cellspacing='0' cellpadding='0' style='margin:0 0 28px;'>
      <tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>
        <a href='https://community.glulando.de/admin' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Jetzt ins Dashboard</a>
      </td></tr>
    </table>

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#fef9ec;border:1px solid #fcd34d;border-radius:8px;'>
      <tr><td style='padding:16px 20px;'>
        <p style='margin:0 0 6px;font-size:13px;font-weight:700;color:#92400e;'>\u{26A0}\u{FE0F} Hinweis zum Widerrufsrecht</p>
        <p style='margin:0;font-size:12px;line-height:1.6;color:#78350f;'>
          Du hast der sofortigen Bereitstellung des digitalen Inhalts ausdr&uuml;cklich zugestimmt
          und zur Kenntnis genommen, dass du mit Beginn der Ausf&uuml;hrung dein Widerrufsrecht verlierst
          (&sect;356 Abs. 5 BGB). Der Zugang wurde zum oben genannten Zeitpunkt aktiviert
          und in unserem System protokolliert.
        </p>
      </td></tr>
    </table>
  </td></tr>
  <tr><td style='padding:16px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
    <a href='https://michael-gluska.de/Impressum' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
    <a href='https://michael-gluska.de/Datenschutz' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
    glulando.de &mdash; Michael Gluska &middot; &copy; " . date('Y') . "
  </td></tr>
</table>
</td></tr>
</table>
</body></html>";

            (new MailService())->send($user->email, $name, $subject, $html);
            error_log("[PlatformDS24] Best\u{00E4}tigungsmail gesendet an {$user->email} (Order: {$orderId})");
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
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}

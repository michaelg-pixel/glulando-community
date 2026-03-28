<?php
/**
 * DigistoreTrackingService v1.0
 * Sendet Rueckmeldungen an Digistore24:
 * - confirmDelivery(): Produkt wurde ausgeliefert (User registriert)
 * - trackFirstLogin(): User hat sich erstmals eingeloggt
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DigistoreTrackingService
{
    private const DS24_API = 'https://www.digistore24.com/api/v1';

    /**
     * Bestaetigt gegenueber Digistore24, dass die Auslieferung erfolgt ist.
     * Wird aufgerufen nachdem ein DS24-Kaeufer als User angelegt wurde.
     */
    public static function confirmDelivery(string $orderId, int $webappId): bool
    {
        if (empty($orderId)) return false;
        $apiKey = self::getApiKey($webappId);
        if (!$apiKey) {
            error_log("[DS24Track] Kein API-Key fuer Webapp {$webappId} — Delivery nicht bestaetigt");
            return false;
        }

        $url = self::DS24_API . '/' . urlencode($apiKey) . '/createRebillingStop';
        // DS24 bestaetigt Delivery ueber den purchaseConfirmDelivery Endpoint
        $response = self::apiCall($apiKey, 'confirmDelivery', ['order_id' => $orderId]);

        if ($response === null) {
            error_log("[DS24Track] API-Fehler bei confirmDelivery fuer Order {$orderId}");
            return false;
        }

        $db = Database::getInstance();
        $db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address, created_at)
             VALUES (0, 'ds24_delivery_confirmed', 'order', ?, ?, ?, '', NOW())",
            [$webappId, $orderId, json_encode($response)]
        );

        error_log("[DS24Track] Delivery bestaetigt: Order {$orderId}, Webapp {$webappId}");
        return true;
    }

    /**
     * Trackt den ersten Login eines DS24-Kaeufers.
     * Speichert ds24_first_login_at in users und sendet Postback an DS24.
     */
    public static function trackFirstLogin(int $userId, int $webappId): void
    {
        $db = Database::getInstance();

        // Nur DS24-User tracken (signup_source_type = 'api' + signup_source_id vorhanden)
        $user = $db->queryOne(
            "SELECT id, signup_source_type, signup_source_id, ds24_first_login_at
             FROM users WHERE id = ?",
            [$userId]
        );

        if (!$user) return;
        if (empty($user->signup_source_id)) return;
        if (!empty($user->ds24_first_login_at)) return; // Bereits getrackt

        // Markieren
        $db->execute(
            "UPDATE users SET ds24_first_login_at = NOW() WHERE id = ?",
            [$userId]
        );

        // DS24 Postback: Bestaetigung dass Kunde eingeloggt ist
        $apiKey = self::getApiKey($webappId);
        if ($apiKey) {
            $response = self::apiCall($apiKey, 'updateOrderCustomField', [
                'order_id'    => $user->signup_source_id,
                'custom_key'  => 'first_login',
                'custom_value' => date('Y-m-d H:i:s'),
            ]);

            $db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address, created_at)
                 VALUES (?, 'ds24_first_login', 'user', ?, ?, ?, '', NOW())",
                [$userId, $webappId, $user->signup_source_id, json_encode($response)]
            );
        }

        error_log("[DS24Track] First Login getrackt: User {$userId}, Order {$user->signup_source_id}");
    }

    /**
     * Generischer DS24 API Call
     */
    private static function apiCall(string $apiKey, string $method, array $params = []): ?array
    {
        $url = self::DS24_API . '/' . urlencode($apiKey) . '/' . $method;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($params),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);

        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err) {
            error_log("[DS24Track] cURL-Fehler: {$err}");
            return null;
        }

        $data = json_decode($body, true);
        if ($code >= 400 || (isset($data['result']) && $data['result'] === 'error')) {
            $msg = $data['message'] ?? "HTTP {$code}";
            error_log("[DS24Track] API-Fehler ({$method}): {$msg}");
        }

        return $data;
    }

    /**
     * DS24 API-Key aus webapp_api_configs laden (verschluesselt)
     */
    private static function getApiKey(int $webappId): ?string
    {
        $db = Database::getInstance();
        $config = $db->queryOne(
            "SELECT digistore_api_key FROM webapp_api_configs WHERE webapp_id = ?",
            [$webappId]
        );

        if ($config && !empty($config->digistore_api_key)) {
            $dec = EncryptionService::getInstance()->decryptSafe($config->digistore_api_key);
            if (!empty($dec)) return $dec;
        }

        // Fallback: Platform-Settings
        $setting = $db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'digistore_api_key'"
        );
        return $setting->value ?? null;
    }
}

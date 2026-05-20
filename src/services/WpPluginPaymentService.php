<?php
/**
 * glulando.de — WP-Plugin Payment Service v1.1 (20.05.2026)
 *
 * v1.1 Bugfix (BUG #8): Wenn Plugin-Match gefunden ist, gibt activateFromDs24
 * IMMER true zurueck — auch wenn die Lizenz-Erstellung scheitert. Verhindert,
 * dass andere Payment-Handler (Founders/Plan/Addon) versuchen, denselben Kauf
 * nochmal zu verarbeiten. Fehler werden geloggt, NICHT escaliert.
 *
 * IPN-Delegate fuer WordPress-Plugin-Kaeufe via DS24.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginPaymentService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * @return bool true wenn product_id zu einem WP-Plugin gehoert (mit oder
     *              ohne erfolgreiche Lizenz-Erstellung). false nur wenn KEIN
     *              WP-Plugin gemeint war.
     */
    public function activateFromDs24(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        $orderId   = (string)($data['order_id'] ?? '');

        if ($productId === '') return false;

        // WP-Plugin zur Produkt-ID finden
        $plugin = $this->db->queryOne(
            "SELECT id, slug, name FROM wp_plugins
             WHERE ds24_product_id = ? AND status IN ('active','beta')
             LIMIT 1",
            [$productId]
        );

        if (!$plugin) return false; // Kein WP-Plugin → andere Handler probieren lassen

        // Ab hier: WP-Plugin-Kauf identifiziert — IMMER true zurueck

        if ($email === '') {
            error_log("[WpPluginPayment] Plugin '{$plugin->slug}' gefunden aber Email fehlt (Order {$orderId})");
            return true;
        }

        try {
            $svc = new WpPluginLicenseService();
            $result = $svc->createLicense((int)$plugin->id, $email, $orderId, $data);

            if ($result['success']) {
                error_log("[WpPluginPayment] DS24 → WP-Plugin '{$plugin->slug}' aktiviert (Order {$orderId}, License {$result['license_key']})");
            } else {
                error_log("[WpPluginPayment] Lizenz-Erstellung fehlgeschlagen fuer Plugin '{$plugin->slug}' (Order {$orderId}): " . ($result['error'] ?? 'unknown'));
            }
        } catch (\Throwable $e) {
            error_log("[WpPluginPayment] Exception bei Lizenz-Erstellung: " . $e->getMessage());
        }

        return true;
    }

    /**
     * Refund-Handler: Markiert Lizenz als refunded.
     */
    public function cancelFromDs24Refund(array $data): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;

        try {
            $svc = new WpPluginLicenseService();
            return $svc->refundByOrderId($orderId);
        } catch (\Throwable $e) {
            error_log("[WpPluginPayment] Refund-Fehler: " . $e->getMessage());
            return false;
        }
    }
}

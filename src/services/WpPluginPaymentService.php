<?php
/**
 * glulando.de — WP-Plugin Payment Service v1.0 (20.05.2026)
 *
 * IPN-Delegate fuer WordPress-Plugin-Kaeufe via DS24.
 * Pattern: identisch zu SpacePaymentService / CoursePaymentService.
 *
 * Wird vom BillingController::handleDigistorePayment aufgerufen:
 *   - activateFromDs24($data) → erkennt WP-Plugin-Produkt-IDs, erstellt Lizenz,
 *     versendet Mail. Gibt true zurueck wenn verarbeitet.
 *   - cancelFromDs24Refund($data) → markiert Lizenz als refunded.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginPaymentService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Verarbeitet einen DS24-Kauf-IPN.
     * @return bool true wenn WP-Plugin erkannt und Lizenz erstellt.
     */
    public function activateFromDs24(array $data): bool
    {
        $productId = trim((string)($data['product_id'] ?? ''));
        $email     = strtolower(trim((string)($data['email'] ?? '')));
        $orderId   = (string)($data['order_id'] ?? '');

        if ($productId === '' || $email === '') return false;

        // WP-Plugin zur Produkt-ID finden
        $plugin = $this->db->queryOne(
            "SELECT id, slug, name FROM wp_plugins
             WHERE ds24_product_id = ? AND status IN ('active','beta')
             LIMIT 1",
            [$productId]
        );

        if (!$plugin) return false; // Kein WP-Plugin → andere Handler probieren lassen

        // Lizenz erstellen + Mail senden
        $svc = new WpPluginLicenseService();
        $result = $svc->createLicense((int)$plugin->id, $email, $orderId, $data);

        if (!$result['success']) {
            error_log("[WpPluginPayment] Lizenz-Erstellung fehlgeschlagen: " . ($result['error'] ?? 'unknown'));
            return false;
        }

        error_log("[WpPluginPayment] DS24 → WP-Plugin '{$plugin->slug}' aktiviert (Order {$orderId}, License {$result['license_key']})");
        return true;
    }

    /**
     * Refund-Handler: Markiert Lizenz als refunded.
     * @return bool true wenn refunded.
     */
    public function cancelFromDs24Refund(array $data): bool
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return false;

        $svc = new WpPluginLicenseService();
        return $svc->refundByOrderId($orderId);
    }
}

<?php
/**
 * glulando.de — WP-Plugin Payment Service v1.2.1 (06.08.2026)
 *
 * v1.2.1 (06.08.2026): Bundle-Guard — eine Verlaengerung greift nur, wenn
 *   ALLE im Bundle enthaltenen Plugins bereits lizenziert sind. Sonst
 *   regulaerer Kauf, damit fehlende Item-Lizenzen tatsaechlich entstehen.
 *
 * v1.2 (06.08.2026): Jahreslizenz-Modell.
 *   - Vor jedem Lizenz-Create wird geprueft, ob der Kaeufer fuer dieses
 *     Plugin (bzw. bei Bundles fuer dessen Items) schon eine Lizenz hat.
 *     Wenn ja: VERLAENGERUNG um 12 Monate + Reaktivierung des BESTEHENDEN
 *     Keys — kein neuer Key, kein neuer Download noetig.
 *   - Neu angelegte Lizenzen bekommen garantiert eine 12-Monats-Laufzeit
 *     (ensureTermByOrder deckt Einzel- und Bundle-Kauf ab).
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
    /** Laufzeit einer Lizenz in Monaten — identisch zu WpPluginRenewalService. */
    private const TERM_MONTHS = 12;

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
            "SELECT id, slug, name, is_bundle, bundled_plugin_ids FROM wp_plugins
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

        // v1.2: Erst Verlaengerung versuchen — nur wenn keine bestehende
        // Lizenz gefunden wird, entsteht ein neuer Key.
        try {
            if ($this->tryRenew($plugin, $email, $orderId)) return true;
        } catch (\Throwable $e) {
            error_log('[WpPluginPayment] Renewal-Fehler: ' . $e->getMessage());
            // Fail-silent: weiter mit normalem Lizenz-Create
        }

        try {
            $svc = new WpPluginLicenseService();
            $result = $svc->createLicense((int)$plugin->id, $email, $orderId, $data);

            if (!empty($result['success'])) {
                $this->ensureTermByOrder($orderId);
                $keyInfo = $result['license_key'] ?? implode(',', $result['license_keys'] ?? []);
                error_log("[WpPluginPayment] DS24 → WP-Plugin '{$plugin->slug}' aktiviert (Order {$orderId}, License {$keyInfo})");
            } else {
                error_log("[WpPluginPayment] Lizenz-Erstellung fehlgeschlagen fuer Plugin '{$plugin->slug}' (Order {$orderId}): " . ($result['error'] ?? 'unknown'));
            }
        } catch (\Throwable $e) {
            error_log("[WpPluginPayment] Exception bei Lizenz-Erstellung: " . $e->getMessage());
        }

        return true;
    }

    /**
     * v1.2: Verlaengert bestehende Lizenz(en) des Kaeufers.
     * Bundles: Verlaengerung nur, wenn der Kaeufer ALLE enthaltenen Plugins
     * schon besitzt — sonst regulaerer Kauf, damit fehlende Item-Lizenzen
     * angelegt werden.
     *
     * @return bool true wenn mindestens eine Lizenz verlaengert wurde.
     */
    private function tryRenew(object $plugin, string $email, string $orderId): bool
    {
        $targetIds = [(int)$plugin->id];

        if ((int)($plugin->is_bundle ?? 0) === 1) {
            $decoded = json_decode((string)($plugin->bundled_plugin_ids ?? ''), true);
            if (!is_array($decoded) || empty($decoded)) return false;
            $targetIds = array_values(array_unique(array_filter(array_map('intval', $decoded))));
            if (empty($targetIds)) return false;
        }

        $svc = new WpPluginRenewalService();

        // Vollstaendigkeits-Check: fehlt auch nur eine Lizenz -> kein Renewal
        foreach ($targetIds as $pid) {
            if (!$svc->findRenewable($pid, $email)) return false;
        }

        $renewedKeys = [];
        foreach ($targetIds as $pid) {
            $res = $svc->renew($pid, $email, $orderId);
            if (!empty($res['renewed'])) {
                $renewedKeys[] = (string)($res['license_key'] ?? '');
            }
        }

        if (empty($renewedKeys)) return false;

        error_log("[WpPluginPayment] Verlaengerung '{$plugin->slug}' fuer {$email} (Order {$orderId}): "
                  . implode(', ', $renewedKeys));
        return true;
    }

    /**
     * v1.2: Garantiert 12 Monate Laufzeit fuer alle Lizenzen dieser Order.
     * Deckt Einzelkauf (ds24_order_id = X) und Bundle (X-b1, X-b2, ...) ab.
     * Trials bleiben unberuehrt.
     */
    private function ensureTermByOrder(string $orderId): void
    {
        $orderId = trim($orderId);
        if ($orderId === '') return;

        $term = self::TERM_MONTHS;

        try {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET expires_at = DATE_ADD(COALESCE(purchased_at, NOW()), INTERVAL {$term} MONTH)
                  WHERE (ds24_order_id = ? OR ds24_order_id LIKE ?)
                    AND expires_at IS NULL
                    AND (plan IS NULL OR plan <> 'trial')",
                [$orderId, $orderId . '-b%']
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginPayment] ensureTermByOrder-Fehler: ' . $e->getMessage());
        }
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

<?php
/**
 * glulando.de — FridgeScanSalesController v1.0 (19.07.2026)
 *
 * Kauf-Logik fuer den Kuehlschrank-Check: 3 Scans gesamt gratis, danach
 * eigenes DS24-Produkt = unbegrenzt. Getrennt vom FridgeScanController,
 * damit beide Dateien klein bleiben.
 *
 *   POST /api/v1/fridge-scan/checkout  -> {checkout_url}
 *   static hasPurchased(userId, wid)   -> bool  (vom FridgeScanController genutzt)
 *   static activateFromIpn($data)      -> bool  (Dispatch aus SpaceDigistoreController)
 *   static refundFromIpn($data)        -> void
 *
 * DS24-custom-Format: fridge-user-{uid}-webapp-{wid}
 * Config in platform_settings: fridge_scan_ds24_product, fridge_scan_price_eur
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FridgeScanSalesController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Liest platform_settings-Wert (leerer String, falls fehlt). */
    public static function setting(string $key): string
    {
        $row = Database::getInstance()->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]
        );
        return $row ? (string)$row->value : '';
    }

    public static function productId(): string { return trim(self::setting('fridge_scan_ds24_product')); }
    public static function priceEur(): float   { return (float)(self::setting('fridge_scan_price_eur') ?: '0'); }

    /** Hat der Member unbegrenzten Zugang gekauft? */
    public static function hasPurchased(int $userId, int $wid): bool
    {
        if ($userId <= 0) return false;
        $row = Database::getInstance()->queryOne(
            "SELECT id FROM fridge_scan_purchases
             WHERE user_id = ? AND webapp_id = ? AND status = 'active' LIMIT 1",
            [$userId, $wid]
        );
        return (bool)$row;
    }

    /** POST /api/v1/fridge-scan/checkout — DS24-URL (Pattern aus ToolSalesController). */
    public function checkout(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $wid    = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)$user->sub;

        $product = self::productId();
        if ($product === '') { Response::error('Kauf ist gerade nicht verfuegbar.', 503); return; }

        if (self::hasPurchased($userId, $wid)) {
            Response::error('Du hast bereits unbegrenzten Zugang.', 409); return;
        }

        $u = $this->db->queryOne(
            "SELECT email, first_name, last_name, name FROM users WHERE id = ?", [$userId]
        );
        $body = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

        $query = [
            'email'      => $u->email ?? '',
            'first_name' => $u->first_name ?? ($u->name ?? ''),
            'last_name'  => $u->last_name ?? '',
            'custom'     => "fridge-user-{$userId}-webapp-{$wid}",
        ];
        $aff = trim((string)($body['ref'] ?? ''));
        if ($aff !== '') $query['affiliate'] = $aff;

        $url = 'https://www.digistore24.com/product/' . urlencode($product) . '/?' . http_build_query($query);
        Response::success(['provider' => 'digistore24', 'checkout_url' => $url]);
    }

    /** IPN-Aktivierung: custom = fridge-user-{uid}-webapp-{wid}. Fallback: product_id + email. */
    public static function activateFromIpn(array $data): bool
    {
        $db      = Database::getInstance();
        $custom  = (string)($data['custom'] ?? '');
        $email   = strtolower(trim((string)($data['email'] ?? $data['buyer_email'] ?? '')));
        $orderId = (string)($data['order_id'] ?? '');
        $amount  = isset($data['amount']) ? (float)$data['amount'] : null;

        $userId = null; $webappId = 0;
        if (preg_match('/^fridge-user-(\d+)-webapp-(\d+)$/', $custom, $m)) {
            $userId = (int)$m[1]; $webappId = (int)$m[2];
        } else {
            // Fallback: product_id muss zum konfigurierten Fridge-Produkt passen
            $product = self::productId();
            if ($product === '' || (string)($data['product_id'] ?? '') !== $product) return false;
            if ($email !== '') {
                $u = $db->queryOne("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1", [$email]);
                if ($u) { $userId = (int)$u->id; }
            }
        }
        if (!$userId) return false;

        $db->execute(
            "INSERT INTO fridge_scan_purchases (webapp_id, user_id, email, order_id, amount_eur, status)
             VALUES (?, ?, ?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
            [$webappId, $userId, $email ?: null, $orderId ?: null, $amount]
        );
        return true;
    }

    /** IPN Refund/Chargeback (Order-ID-basiert). */
    public static function refundFromIpn(array $data): void
    {
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return;
        Database::getInstance()->execute(
            "UPDATE fridge_scan_purchases SET status = 'refunded' WHERE order_id = ?", [$orderId]
        );
    }
}

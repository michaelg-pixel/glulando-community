<?php
/**
 * glulando.de — FridgeScanSalesController v1.2 (27.07.2026)
 *
 * Kauf-Logik fuer den Kuehlschrank-Check: 3 Scans gesamt gratis, danach
 * eigenes DS24-Produkt = Lifetime mit 1 Scan/Tag. Getrennt vom
 * FridgeScanController, damit beide Dateien klein bleiben.
 *
 *   POST /api/v1/fridge-scan/checkout  -> {checkout_url}
 *   static hasPurchased(userId, wid)   -> bool  (vom FridgeScanController genutzt)
 *   static activateFromIpn($data)      -> bool  (Dispatch aus Space- ODER
 *                                                MemberDigistoreController)
 *   static refundFromIpn($data)        -> void
 *
 * v1.2 27.07.2026: hasPurchased() erkennt zusaetzlich einen laufenden
 *   Programm-Zugang (users.paid_access_until in der Zukunft + Stufe
 *   member/premium). Teilnehmerinnen der 12-/24-Wochen-Programme haben die
 *   App damit ohne Einzelkauf frei, solange ihr Zugang laeuft — und
 *   verlieren sie automatisch, sobald er ablaeuft. Ein separater Einzelkauf
 *   bleibt davon unberuehrt und gilt weiterhin dauerhaft.
 *   Nebeneffekt (gewollt): checkout() antwortet Programm-Teilnehmerinnen mit
 *   409 "Du hast bereits Zugang" — sie sollen nichts doppelt kaufen.
 *
 * v1.1 FIXES (Live-Test 23.07.2026 mit 100%-Gutschein):
 *   1) webapp_id blieb im Email-Fallback auf 0 stehen, waehrend
 *      hasPurchased() gegen webapp_id=1 prueft -> Kauf wurde geschrieben,
 *      der Zugang aber nie erkannt. Jetzt: webapp_id wird aus der
 *      Community-Mitgliedschaft des Users aufgeloest (Fallback 1).
 *   2) Der Email-Fallback traf bei mehreren Tenants ggf. den falschen
 *      User-Datensatz. Jetzt: bevorzugt der User mit Community-Membership.
 *   3) isFridgeProduct() ergaenzt, damit der Member-Webhook den Kauf
 *      erkennen kann, ohne die Fridge-Logik zu kennen.
 *
 * DS24-custom-Format: fridge-user-{uid}-webapp-{wid}
 * Config in platform_settings: fridge_scan_ds24_product, fridge_scan_price_eur
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class FridgeScanSalesController
{
    /** Fallback-Webapp, wenn der Kauf keinem Tenant zugeordnet werden kann. */
    private const DEFAULT_WEBAPP_ID = 1;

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

    /**
     * v1.1: Gehoert dieses DS24-Produkt zum Kuehlschrank-Check?
     * Vom MemberDigistoreController genutzt, um den Kauf zu dispatchen,
     * ohne die Fridge-Interna zu kennen.
     */
    public static function isFridgeProduct(string $productId): bool
    {
        $configured = self::productId();
        return $configured !== '' && $productId !== '' && $productId === $configured;
    }

    /**
     * Hat der Member Zugang?
     * a) Einzelkauf (Lifetime) ODER
     * b) v1.2: laufender Programm-Zugang (paid_access_until in der Zukunft).
     */
    public static function hasPurchased(int $userId, int $wid): bool
    {
        if ($userId <= 0) return false;
        $db = Database::getInstance();

        $row = $db->queryOne(
            "SELECT id FROM fridge_scan_purchases
             WHERE user_id = ? AND webapp_id = ? AND status = 'active' LIMIT 1",
            [$userId, $wid]
        );
        if ($row) return true;

        // v1.2: Programm-Zugang. Laeuft er ab, faellt die Kundin automatisch
        // auf die Gratis-Regel zurueck — ohne weiteren Eingriff.
        $prog = $db->queryOne(
            "SELECT id FROM users
             WHERE id = ?
               AND paid_access_until IS NOT NULL
               AND paid_access_until > NOW()
               AND access_level IN ('member','premium')
             LIMIT 1",
            [$userId]
        );
        return (bool)$prog;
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
            Response::error('Du hast bereits Zugang.', 409); return;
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

    /**
     * v1.1: Loest die Webapp eines Users ueber seine Community-Mitgliedschaft
     * auf. Ohne das blieb webapp_id im Email-Fallback auf 0 -> hasPurchased()
     * (prueft webapp_id=1) fand den Kauf nie.
     */
    private static function resolveWebappId(int $userId): int
    {
        if ($userId <= 0) return self::DEFAULT_WEBAPP_ID;
        $row = Database::getInstance()->queryOne(
            "SELECT webapp_id FROM user_community_memberships
             WHERE user_id = ? ORDER BY (webapp_id = 1) DESC, id ASC LIMIT 1",
            [$userId]
        );
        return $row ? (int)$row->webapp_id : self::DEFAULT_WEBAPP_ID;
    }

    /**
     * IPN-Aktivierung. Primaer ueber custom = fridge-user-{uid}-webapp-{wid},
     * Fallback ueber product_id + Kaeufer-Email (z.B. bei 100%-Gutschein-
     * Bestellungen oder wenn DS24 das custom-Feld nicht zurueckspielt).
     * Rueckgabe: true, wenn der Kauf zugeordnet und geschrieben wurde.
     */
    public static function activateFromIpn(array $data): bool
    {
        $db      = Database::getInstance();
        $custom  = (string)($data['custom'] ?? '');
        $email   = strtolower(trim((string)($data['email'] ?? $data['buyer_email'] ?? '')));
        $orderId = (string)($data['order_id'] ?? '');
        $amount  = isset($data['amount']) ? (float)$data['amount'] : null;

        $userId = null; $webappId = 0;

        if (preg_match('/^fridge-user-(\d+)-webapp-(\d+)$/', $custom, $m)) {
            $userId   = (int)$m[1];
            $webappId = (int)$m[2];
        } else {
            // Fallback: product_id muss zum konfigurierten Fridge-Produkt passen.
            if (!self::isFridgeProduct((string)($data['product_id'] ?? ''))) return false;
            if ($email !== '') {
                // v1.1: Bevorzugt den User, der tatsaechlich Community-Mitglied ist
                // (verhindert Treffer auf tenant-lokale Dubletten).
                $u = $db->queryOne(
                    "SELECT u.id FROM users u
                     LEFT JOIN user_community_memberships m ON m.user_id = u.id
                     WHERE LOWER(u.email) = ?
                     ORDER BY (m.webapp_id IS NOT NULL) DESC, u.id ASC LIMIT 1",
                    [$email]
                );
                if ($u) { $userId = (int)$u->id; }
            }
        }

        if (!$userId) {
            error_log('[FridgeDS24] Kauf nicht zuordenbar — order=' . ($orderId ?: '-')
                . ' email=' . ($email ?: '-') . ' custom=' . ($custom ?: '-'));
            return false;
        }

        // v1.1: webapp_id niemals auf 0 lassen — sonst findet hasPurchased()
        // den Kauf nicht (prueft gegen die aktive Community, i.d.R. 1).
        if ($webappId <= 0) {
            $webappId = self::resolveWebappId($userId);
        }

        $db->execute(
            "INSERT INTO fridge_scan_purchases (webapp_id, user_id, email, order_id, amount_eur, status)
             VALUES (?, ?, ?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
            [$webappId, $userId, $email ?: null, $orderId ?: null, $amount]
        );

        error_log("[FridgeDS24] Zugang aktiviert: user={$userId} webapp={$webappId} order=" . ($orderId ?: '-'));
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

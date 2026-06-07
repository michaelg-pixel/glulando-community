<?php
/**
 * glulando.de — Ds24VendorLinkTagger v1.0
 *
 * Zweck: Wenn ein eingeloggter Member einen Kauf-Link zu einem EIGENEN
 * DS24-Produkt (Vendor = wir) anklickt, wird die DS24-Affiliate-ID seines
 * WERBERS in den redir-Link gesetzt. So bekommt der Werber 10% Provision auf
 * Kaeufe der von ihm geworbenen Member — ausgezahlt von DS24, nicht von uns.
 *
 * Werber-Quelle: users.referred_by_affiliate_id -> affiliates.digistore_vendor_id
 * (interner /ref/-Empfehlungslink, "Member wirbt Member").
 *
 * Eigenes Produkt = die Produkt-ID im redir-Link steht in unserer Liste eigener
 * Produkt-IDs (platform_settings.ds24_own_product_ids, kommagetrennt).
 * WICHTIG: Erkennung NUR ueber Produkt-ID, NICHT ueber das Vendor-Kuerzel —
 * dasselbe Kuerzel (z.B. fmd2039) bewerben wir auch bei FREMDprodukten, bei
 * denen WIR der Affiliate sind. Dort darf NIE umgeschrieben werden, sonst
 * verschenken wir unsere eigene Provision.
 *
 * DS24-Linkformat:  https://www.digistore24.com/redir/{produktId}/{affiliate}/...
 * Ersetzt wird ausschliesslich das {affiliate}-Pfadsegment.
 *
 * Sicherheitsregeln (alle muessen zutreffen, sonst Original-Link unveraendert):
 *   1. clickerUserId > 0 und Werber vorhanden
 *   2. Werber hat eine nicht-leere, gueltige digistore_vendor_id
 *   3. Es ist ein digistore24.com/redir/-Link
 *   4. Die Produkt-ID steht in ds24_own_product_ids (= eigenes Produkt)
 *   5. Werber-ID != Klicker (kein Selbst-Referral)
 *
 * Best-effort: keine Exception verlaesst tag(); im Zweifel Original-URL.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class Ds24VendorLinkTagger
{
    /** Erlaubtes Format einer DS24-Affiliate-ID (Pfadsegment). */
    private const ID_REGEX = '/^[a-z0-9_\-]{3,100}$/i';

    /**
     * Setzt die Werber-Affiliate-ID in einen eigenen DS24-redir-Link.
     *
     * @param string   $promoUrl       Original affiliate_promo_url
     * @param int|null $clickerUserId  Eingeloggter Member (Klicker)
     * @param int      $webappId       Webapp-Kontext (fuer Werber-Lookup)
     * @return string                  Modifizierter oder unveraenderter Link
     */
    public static function tag(string $promoUrl, ?int $clickerUserId, int $webappId): string
    {
        try {
            if ($promoUrl === '' || !$clickerUserId || $clickerUserId <= 0) {
                return $promoUrl;
            }

            // Nur DS24-redir-Links bearbeiten.
            if (!preg_match(
                '#^(https?://(?:www\.)?digistore24\.com/redir/)([^/]+)/([^/]+)(/.*)?$#i',
                $promoUrl,
                $m
            )) {
                return $promoUrl;
            }
            $prefix      = $m[1];          // https://www.digistore24.com/redir/
            $productSeg  = $m[2];          // Produkt-ID
            $affSeg      = $m[3];          // aktuelles Affiliate-Kuerzel
            $rest        = $m[4] ?? '';    // optionaler Rest inkl. fuehrendem /

            $db = Database::getInstance();

            // Regel 4: nur EIGENE Produkte — Produkt-ID muss in unserer Liste stehen.
            if (!self::isOwnProduct($db, $productSeg)) {
                return $promoUrl;
            }

            // Werber des Klickers ermitteln.
            $werber = $db->queryOne(
                "SELECT a.user_id AS werber_user_id, a.digistore_vendor_id AS vendor_id
                   FROM users u
                   JOIN affiliates a ON a.id = u.referred_by_affiliate_id
                  WHERE u.id = ?
                    AND a.webapp_id = ?
                    AND a.status = 'active'
                  LIMIT 1",
                [$clickerUserId, $webappId]
            );
            if (!$werber) {
                return $promoUrl;
            }

            $vendorId = trim((string)($werber->vendor_id ?? ''));
            if ($vendorId === '' || !preg_match(self::ID_REGEX, $vendorId)) {
                return $promoUrl; // Werber ohne (gueltigen) DS24-Namen -> nur Punkte
            }

            // Regel 5: kein Selbst-Referral.
            if ((int)$werber->werber_user_id === (int)$clickerUserId) {
                return $promoUrl;
            }

            // Bereits korrekt? Dann unveraendert (idempotent).
            if (strcasecmp($vendorId, $affSeg) === 0) {
                return $promoUrl;
            }

            return $prefix . $productSeg . '/' . $vendorId . $rest;
        } catch (\Throwable $e) {
            error_log('[Ds24VendorLinkTagger] ' . $e->getMessage());
            return $promoUrl;
        }
    }

    /**
     * Prueft ob die Produkt-ID zu unseren eigenen DS24-Produkten gehoert.
     * Quelle: platform_settings.ds24_own_product_ids (kommagetrennt, z.B.
     * "685858,690165,690166"). Leer/unkonfiguriert -> false (Tagger inaktiv).
     */
    private static function isOwnProduct(Database $db, string $productId): bool
    {
        try {
            $productId = trim($productId);
            if ($productId === '') {
                return false;
            }
            $row = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'ds24_own_product_ids' LIMIT 1"
            );
            $raw = $row ? trim((string)$row->value) : '';
            if ($raw === '') {
                return false;
            }
            foreach (explode(',', $raw) as $id) {
                if (trim($id) !== '' && trim($id) === $productId) {
                    return true;
                }
            }
            return false;
        } catch (\Throwable $e) {
            return false;
        }
    }
}

<?php
/**
 * glulando.de — Ds24VendorLinkTagger v1.1
 *
 * v1.1 15.08.2026: MANDANTENFAEHIG. Bis v1.0 galt ausschliesslich die globale
 *   Liste platform_settings.ds24_own_product_ids — also NUR die Produkte der
 *   Plattform. Ein Community-Admin mit eigenen DS24-Produkten hatte davon
 *   nichts: bei seinen Produkten wurde der Werber nie eingesetzt, seine
 *   Mitglieder konnten also gar keine Provision verdienen.
 *   Jetzt wird zuerst die TENANT-Liste geprueft
 *   (referral_settings.ds24_product_ids der jeweiligen Webapp) und erst
 *   danach die Plattform-Liste als Rueckfall. Beide Listen sind
 *   kommagetrennt. Bestehendes Verhalten bleibt unveraendert, solange ein
 *   Tenant nichts eingetragen hat.
 *
 * Zweck: Wenn ein eingeloggter Member einen Kauf-Link zu einem EIGENEN
 * DS24-Produkt anklickt, wird die DS24-Affiliate-ID seines WERBERS in den
 * redir-Link gesetzt. Die Provision zahlt DS24 direkt an den Werber, nicht wir.
 *
 * Werber-Quelle: users.referred_by_affiliate_id -> affiliates.digistore_vendor_id
 * (interner /ref/-Empfehlungslink, "Member wirbt Member").
 *
 * "Eigenes Produkt" = die Produkt-ID im redir-Link steht in der Tenant- ODER
 * der Plattform-Liste. Erkennung NUR ueber die Produkt-ID, NICHT ueber das
 * Vendor-Kuerzel — dasselbe Kuerzel bewerben wir auch bei FREMDprodukten, bei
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
 *   4. Die Produkt-ID steht in der Tenant- oder Plattform-Liste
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
     * @param int      $webappId       Webapp-Kontext (Tenant-Liste + Werber-Lookup)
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

            // Regel 4: nur EIGENE Produkte — Tenant-Liste zuerst, dann Plattform.
            if (!self::isOwnProduct($db, $productSeg, $webappId)) {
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
     * Gehoert die Produkt-ID zu den eigenen DS24-Produkten?
     *
     * v1.1: Zwei Quellen, in dieser Reihenfolge:
     *   1. referral_settings.ds24_product_ids der Webapp (Produkte des Admins)
     *   2. platform_settings.ds24_own_product_ids (Plattform-Produkte)
     * Beide kommagetrennt. Beide leer -> false (Tagger inaktiv).
     */
    private static function isOwnProduct(Database $db, string $productId, int $webappId): bool
    {
        $productId = trim($productId);
        if ($productId === '') return false;

        // 1) Tenant-Liste
        if ($webappId > 0) {
            try {
                $row = $db->queryOne(
                    "SELECT ds24_product_ids FROM referral_settings WHERE webapp_id = ? LIMIT 1",
                    [$webappId]
                );
                if ($row && self::listContains((string)($row->ds24_product_ids ?? ''), $productId)) {
                    return true;
                }
            } catch (\Throwable $e) {
                error_log('[Ds24VendorLinkTagger] Tenant-Liste: ' . $e->getMessage());
            }
        }

        // 2) Plattform-Liste (Rueckfall)
        try {
            $row = $db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'ds24_own_product_ids' LIMIT 1"
            );
            return $row ? self::listContains((string)$row->value, $productId) : false;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Kommagetrennte Liste auf exakten Treffer pruefen. */
    private static function listContains(string $raw, string $productId): bool
    {
        $raw = trim($raw);
        if ($raw === '') return false;
        foreach (explode(',', $raw) as $id) {
            $id = trim($id);
            if ($id !== '' && $id === $productId) return true;
        }
        return false;
    }
}

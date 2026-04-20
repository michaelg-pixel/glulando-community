<?php
/**
 * glulando.de — Digistore Checkout URL Helper v1.0
 *
 * Zentraler Helper zum Anhaengen der Affiliate-ID an alle Digistore-Checkout-Links.
 * Liest die im users-Tabelle permanent verankerte referral_digistore_id und
 * fuegt sie als ?affiliate= Parameter an die Checkout-URL an.
 *
 * Usage:
 *   $url = DigistoreCheckoutHelper::buildUrl($originalCheckoutUrl, $userId);
 *   $url = DigistoreCheckoutHelper::buildUrl($originalCheckoutUrl, $userId, $orderCustomData);
 *
 * Das 'custom' Feld kann verwendet werden, um zusaetzliche Tracking-Daten
 * an den IPN-Webhook durchzureichen (z.B. course_id, booking_id, etc.).
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;

class DigistoreCheckoutHelper
{
    /**
     * Haengt Partner-Affiliate-ID + optionalen Custom-Parameter an eine
     * Digistore-Checkout-URL an. Arbeitet idempotent — vorhandene Parameter
     * werden nicht ueberschrieben, falls sie schon gesetzt sind.
     *
     * @param string   $checkoutUrl Original-Digistore-URL (z.B. aus courses.digistore_checkout_url)
     * @param int|null $userId      User-ID (fuer referral-Lookup)
     * @param string   $custom      Optional: custom-Parameter (z.B. "course_42")
     * @return string  Angereicherte URL
     */
    public static function buildUrl(string $checkoutUrl, ?int $userId = null, string $custom = ''): string
    {
        $checkoutUrl = trim($checkoutUrl);
        if ($checkoutUrl === '') {
            return '';
        }

        // Nur Digistore-URLs anreichern — andere (Stripe etc.) unveraendert zurueckgeben
        if (!self::isDigistoreUrl($checkoutUrl)) {
            return $checkoutUrl;
        }

        $params = [];

        // Partner-ID ermitteln
        $affiliateId = self::resolveAffiliateId($userId);
        if ($affiliateId && !self::urlHasParam($checkoutUrl, 'affiliate')) {
            $params['affiliate'] = $affiliateId;
        }

        // Custom-Parameter (z.B. "course_42") durchreichen
        if ($custom !== '' && !self::urlHasParam($checkoutUrl, 'custom')) {
            $params['custom'] = $custom;
        }

        if (empty($params)) {
            return $checkoutUrl;
        }

        $separator = str_contains($checkoutUrl, '?') ? '&' : '?';
        return $checkoutUrl . $separator . http_build_query($params);
    }

    /**
     * Ermittelt die Affiliate-ID fuer einen User.
     * Reihenfolge: Explizit uebergebene ID > users.referral_digistore_id.
     */
    public static function resolveAffiliateId(?int $userId): ?string
    {
        if (!$userId) {
            return null;
        }

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT referral_digistore_id FROM users WHERE id = ? LIMIT 1",
                [$userId]
            );
            $dsid = $row->referral_digistore_id ?? null;
            if ($dsid && is_string($dsid) && trim($dsid) !== '') {
                return trim($dsid);
            }
        } catch (\Throwable $e) {
            error_log('[DigistoreCheckout] Lookup failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Prueft ob URL eine Digistore-Checkout-URL ist.
     */
    public static function isDigistoreUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) {
            return false;
        }
        $host = strtolower($host);
        return str_contains($host, 'digistore24.com') || str_contains($host, 'ds24.com');
    }

    /**
     * Prueft ob URL einen bestimmten Query-Parameter bereits gesetzt hat.
     */
    private static function urlHasParam(string $url, string $param): bool
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (!$query) {
            return false;
        }
        parse_str($query, $parts);
        return isset($parts[$param]) && $parts[$param] !== '';
    }

    /**
     * Matched einen neuen Digistore-Kauf (ohne ?affiliate=-Param) nachtraeglich
     * einem Partner zu, wenn die E-Mail einem User mit referral_digistore_id
     * entspricht. Gibt die digistore_id zurueck oder null.
     *
     * Wird vom IPN-Webhook aufgerufen, falls der Kauf OHNE Affiliate-Param kam.
     * Reine Logging/Audit-Funktion — die eigentliche Provisions-Auszahlung
     * passiert bei Digistore24, nicht bei uns.
     */
    public static function matchByEmail(string $email): ?string
    {
        $email = strtolower(trim($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT referral_digistore_id FROM users WHERE LOWER(email) = ? AND referral_digistore_id IS NOT NULL LIMIT 1",
                [$email]
            );
            return $row->referral_digistore_id ?? null;
        } catch (\Throwable $e) {
            error_log('[DigistoreCheckout] matchByEmail failed: ' . $e->getMessage());
            return null;
        }
    }
}

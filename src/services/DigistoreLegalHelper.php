<?php
/**
 * DigistoreLegalHelper v1.0
 * Rechtliche Pflichtangaben fuer Digistore24-Verkaufsseiten:
 * - Dankeseite: Abbuchungsvermerk
 * - Preisangaben: inkl./zzgl. MwSt
 * - Checkout: Widerrufsrecht + AGB
 * - Fernabsatzrecht-konform (DACH-Markt)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DigistoreLegalHelper
{
    /**
     * Preis formatieren MIT MwSt-Angabe
     * B2C Standard: inkl. MwSt (digitale Produkte = 19% in DE)
     */
    public static function formatPrice(string|float $price, bool $inclVat = true, string $currency = "\u{20ac}"): string
    {
        $p = number_format((float)$price, 2, ',', '.');
        $vat = $inclVat ? 'inkl. MwSt.' : 'zzgl. MwSt.';
        return "{$p} {$currency} {$vat}";
    }

    /**
     * Nettopreis → Bruttopreis (19% MwSt fuer digitale Produkte in DE)
     */
    public static function netToGross(float $netPrice, float $vatRate = 19.0): float
    {
        return round($netPrice * (1 + $vatRate / 100), 2);
    }

    /**
     * Bruttopreis → Nettopreis
     */
    public static function grossToNet(float $grossPrice, float $vatRate = 19.0): float
    {
        return round($grossPrice / (1 + $vatRate / 100), 2);
    }

    /**
     * Digistore24 Abbuchungsvermerk (Pflicht auf Dankeseite)
     */
    public static function getPaymentNotice(): string
    {
        return 'Die Abbuchung erfolgt durch die Digistore24 GmbH, Hildesheim.';
    }

    /**
     * Vollstaendiger Dankeseiten-Block (HTML) fuer Digistore24-Kaeufe
     */
    public static function getThankYouLegalBlock(): string
    {
        return '<div style="margin-top:24px;padding:16px;background:#f8fafc;border-radius:12px;border:1px solid #e2e8f0;font-size:13px;color:#64748b;text-align:center">'
            . '<p style="margin:0 0 8px"><strong>Zahlungsabwicklung</strong></p>'
            . '<p style="margin:0">' . self::getPaymentNotice() . '</p>'
            . '<p style="margin:8px 0 0;font-size:12px">Du erh&auml;ltst eine Rechnung per E-Mail von Digistore24. '
            . 'Bei Fragen zur Zahlung wende dich an den <a href="https://www.digistore24.com/contact" target="_blank" style="color:#6366f1">Digistore24 Support</a>.</p>'
            . '</div>';
    }

    /**
     * Preisbox-Zusatz fuer Verkaufsseiten
     */
    public static function getPriceDisclaimer(string $price, bool $inclVat = true): string
    {
        $formatted = self::formatPrice($price, $inclVat);
        return "Einmalzahlung: {$formatted}. Sichere Zahlung via Digistore24.";
    }

    /**
     * Checkout-Rechtshinweise
     */
    public static function getCheckoutLegalBlock(string $price, bool $inclVat = true): string
    {
        $formatted = self::formatPrice($price, $inclVat);
        return '<div style="margin-top:16px;padding:14px;background:#fffbeb;border-radius:10px;border:1px solid #fde68a;font-size:12px;color:#92400e">'
            . '<p style="margin:0 0 6px"><strong>Rechtliche Hinweise:</strong></p>'
            . '<ul style="margin:0;padding-left:18px;line-height:1.6">'
            . "<li>Gesamtpreis: {$formatted}</li>"
            . '<li>Zahlungsabwicklung durch Digistore24 GmbH, Hildesheim</li>'
            . '<li>14 Tage Widerrufsrecht gem. Fernabsatzgesetz</li>'
            . '<li>Digitales Produkt: Sofortige Auslieferung nach Zahlungseingang</li>'
            . '</ul>'
            . '</div>';
    }

    /**
     * Widerrufsrecht-Kurztext fuer Checkout/Bestellbutton
     */
    public static function getRefundPolicy(): string
    {
        return '14 Tage Geld-zur&uuml;ck-Garantie. Kein Risiko.';
    }

    /**
     * Pruefen ob Digistore24 fuer eine WebApp konfiguriert ist
     */
    public static function isConfigured(int $wid): bool
    {
        $db = Database::getInstance();

        // Webapp-Level
        $config = $db->queryOne(
            "SELECT digistore_api_key FROM webapp_api_configs WHERE webapp_id = ?", [$wid]
        );
        if (!empty($config->digistore_api_key ?? '')) return true;

        // Digistore-Settings
        $ds = $db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'digistore_vendor_id'", [$wid]
        );
        if (!empty($ds->setting_value ?? '')) return true;

        // Platform-Level
        $platform = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'digistore_api_key'");
        return !empty($platform->value ?? '');
    }

    /**
     * MwSt-Modus fuer eine WebApp bestimmen
     * B2C = inkl. MwSt (Standard fuer Coaches/Online-Kurse)
     * B2B = zzgl. MwSt (muss Admin explizit einstellen)
     */
    public static function isInclVat(int $wid): bool
    {
        $db = Database::getInstance();
        $setting = $db->queryOne(
            "SELECT setting_value FROM webapp_settings WHERE webapp_id = ? AND setting_key = 'price_display_mode'", [$wid]
        );
        // Default: inkl. MwSt (B2C, was 99% der Glulando-Admins sind)
        return ($setting->setting_value ?? 'incl') !== 'excl';
    }
}

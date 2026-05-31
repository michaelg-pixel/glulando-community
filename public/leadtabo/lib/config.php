<?php
/**
 * Leadtabo — Config
 * Path: public/leadtabo/lib/config.php
 *
 * Eigenständige Leadtabo-Konstanten. Nutzt die Glulando-.env transparent
 * mit (DB-Credentials, STRIPE_*, MAILJET_*). Leadtabo-spezifische Werte
 * (Preise, Nischen, Founder-Cohort) leben hier.
 *
 * Lade-Pattern in Endpoints:
 *     require __DIR__ . '/lib/config.php';
 *     $cfg = Leadtabo\Config::all();
 *
 * Version: 1.0
 */

namespace Leadtabo;

if (!class_exists('Leadtabo\\Config')) {

final class Config
{
    public const PRODUCT_NAME      = 'Leadtabo';
    public const PARENT_BRAND      = 'Glulando';
    public const APP_URL           = 'https://glulando.de/leadtabo';
    public const SUPPORT_EMAIL     = 'support@glulando.de';
    public const FROM_EMAIL        = 'noreply@glulando.de';
    public const FROM_NAME         = 'Leadtabo';

    // ── Pricing (Cent-Beträge, immer in EUR) ────────────────────────
    public const PRICE_MONTHLY_CENT = 29900;   // 299 €/Monat regulär
    public const PRICE_YEARLY_CENT  = 299000;  // 2.990 €/Jahr (≈17 % Rabatt)
    public const PRICE_FOUNDER_CENT = 19900;   // 199 €/Monat Frühvogel
    public const FOUNDER_MONTHS     = 24;      // 24 Monate Preisgarantie

    // ── Frühvogel-Cohort ────────────────────────────────────────────
    public const FOUNDER_SLOTS_TOTAL = 50;

    // ── DOI / Sicherheit ────────────────────────────────────────────
    public const DOI_TOKEN_TTL_HOURS = 48;
    public const RATELIMIT_SIGNUPS_PER_IP_PER_HOUR = 5;

    // ── 31 aktive Nischen (Single Source of Truth) ──────────────────
    // Frontend (index.php) und Backend (register.php) lesen identisch.
    public const NICHES = [
        'makler'              => 'Immobilienmakler',
        'hausverwaltung'      => 'Hausverwaltung',
        'bautraeger'          => 'Bauträger',
        'architekt'           => 'Architekt',
        'innenarchitekt'      => 'Innenarchitekt',
        'solar'               => 'Solaranbieter',
        'elektriker'          => 'Elektriker',
        'sanitaer'            => 'Sanitär & Klempner',
        'heizungsbauer'       => 'Heizungsbauer',
        'dachdecker'          => 'Dachdecker',
        'maler'               => 'Maler & Lackierer',
        'galabau'             => 'Garten- & Landschaftsbau',
        'schreiner'           => 'Schreiner & Tischler',
        'ernaehrung'          => 'Ernährungsberater',
        'personaltrainer'     => 'Personal Trainer',
        'kosmetik'            => 'Kosmetikstudio (Premium)',
        'steuerberater'       => 'Steuerberater',
        'business_coach'      => 'Business-Coach',
        'lifecoach'           => 'Lifecoach',
        'unternehmensberater' => 'Unternehmensberater',
        'webdesigner'         => 'Webdesigner / Webagentur',
        'marketing_agentur'   => 'Marketing-Agentur',
        'seo_agentur'         => 'SEO-Agentur',
        'fotograf'            => 'Fotograf',
        'videoproduktion'     => 'Videoproduktion',
        'kfz_werkstatt'       => 'KFZ-Werkstatt',
        'autohaus'            => 'Autohaus / Händler',
        'hochzeitslocation'   => 'Hochzeitslocation',
        'hochzeitsplaner'     => 'Hochzeitsplaner',
        'eventagentur'        => 'Eventagentur',
        'catering'            => 'Catering',
        'fitness_yoga'        => 'Fitnessstudio / Yogastudio',
        'sprachschule'        => 'Sprachschule (B2B)',
        'nachhilfe'           => 'Nachhilfe / Lerncoach',
    ];

    /**
     * Validiert ob ein Nischen-Slug existiert. `__other` ist erlaubt
     * (Free-Text-Eingabe im Form, separate Spalte niche_other).
     */
    public static function isValidNiche(string $key): bool
    {
        return $key === '__other' || array_key_exists($key, self::NICHES);
    }

    /**
     * Liefert das Nischen-Label oder null.
     */
    public static function nicheLabel(string $key): ?string
    {
        return self::NICHES[$key] ?? null;
    }

    /**
     * Zentrales Config-Array für Templates/API-Responses.
     */
    public static function all(): array
    {
        return [
            'product'         => self::PRODUCT_NAME,
            'app_url'         => self::APP_URL,
            'support_email'   => self::SUPPORT_EMAIL,
            'price_monthly'   => self::PRICE_MONTHLY_CENT,
            'price_yearly'    => self::PRICE_YEARLY_CENT,
            'price_founder'   => self::PRICE_FOUNDER_CENT,
            'founder_months'  => self::FOUNDER_MONTHS,
            'founder_total'   => self::FOUNDER_SLOTS_TOTAL,
            'niches'          => self::NICHES,
        ];
    }

    /**
     * Hilfsmethode: Cent → "299,00 €"
     */
    public static function formatPrice(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }
}

} // class_exists guard

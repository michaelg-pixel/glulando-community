<?php
/**
 * FunnelPageTemplates v1.1
 * v1.1: FIX — korrekte Builder-Struktur: sections[].columns[].elements[]
 * Fertige Marketing-Seiten pro Step-Typ.
 */

namespace Glulando\Services;

class FunnelPageTemplates
{
    public static function generate(string $stepType, string $niche = '', string $title = '', string $price = '297'): string
    {
        $n = $niche ?: 'dein Business';
        $sections = match ($stepType) {
            'optin'     => self::optin($n, $title),
            'salespage' => self::salespage($n, $title, $price),
            'thankyou'  => self::thankyou($n, $title),
            'checkout'  => self::checkout($n, $price),
            'vsl'       => self::vsl($n, $title),
            'upsell'    => self::upsell($n),
            'downsell'  => self::downsell($n),
            default     => self::generic($title ?: $stepType),
        };

        return json_encode([
            'globalStyles' => [
                'maxWidth' => '960px',
                'font' => 'system',
                'bgColor' => '#ffffff',
                'textColor' => '#1e293b',
            ],
            'sections' => $sections,
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Wraps elements into a proper Builder section */
    private static function sec(array $elements, string $bg = '#ffffff', string $padding = '48px 0'): array
    {
        return [
            'id' => 's_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 6),
            'bg' => $bg,
            'padding' => $padding,
            'columns' => [[
                'id' => 'c_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 6),
                'width' => '1',
                'elements' => $elements,
            ]],
        ];
    }

    private static function optin(string $n, string $title): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Kostenlos: Dein {$n} Erfolgsguide", 'tag' => 'h1', 'html' => ''], ['fontSize' => '36px', 'fontWeight' => '800', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b\">Entdecke die Strategien, die bereits hunderten Kunden geholfen haben. Hol dir jetzt den kostenlosen Guide.</p>"]),
                self::el('spacer', ['height' => '16px']),
                self::el('image', ['src' => '', 'alt' => 'Lead Magnet Vorschau', 'borderRadius' => '16px']),
            ]),
            self::sec([
                self::el('list', ['items' => [
                    "Sofort umsetzbare Tipps f\u00fcr {$n}",
                    'Schritt-f\u00fcr-Schritt Anleitung',
                    'Bonus: Checkliste zum Ausdrucken',
                    '100% kostenlos \u2014 kein Risiko',
                ], 'icon' => "\u2713"]),
                self::el('spacer', ['height' => '20px']),
                self::el('button', ['text' => 'Jetzt kostenlos herunterladen', 'url' => '#optin', 'subtext' => 'Kein Spam. Jederzeit abmelden.'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ]),
            self::sec([
                self::el('testimonial', ['quote' => "Der Guide hat mir geholfen, endlich Klarheit zu bekommen. Absolute Empfehlung!", 'author' => 'Lisa M.', 'role' => 'Kundin', 'rating' => 5]),
            ], '#f8fafc'),
            self::sec([
                self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB</p>']),
            ], '#ffffff', '24px 0'),
        ];
    }

    private static function salespage(string $n, string $title, string $price): array
    {
        return [
            // Hero
            self::sec([
                self::el('headline', ['text' => "Erreiche dein Ziel in {$n} \u2014 schneller als du denkst", 'tag' => 'h1', 'html' => ''], ['fontSize' => '38px', 'fontWeight' => '800', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b;max-width:640px;margin:0 auto\">Das System, das bereits hunderten Menschen geholfen hat. Kein Raten \u2014 nur Ergebnisse.</p>"]),
                self::el('spacer', ['height' => '16px']),
                self::el('button', ['text' => 'Ja, ich will dabei sein!', 'url' => '#checkout', 'subtext' => '30-Tage-Geld-zur\u00fcck-Garantie'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px']),
            ]),
            // Problem
            self::sec([
                self::el('headline', ['text' => 'Kennst du das?', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'left']),
                self::el('text', ['html' => "<p>Du hast schon vieles versucht, aber nichts hat wirklich funktioniert. Du fragst dich: Gibt es nicht einen einfacheren Weg?</p><p><strong>Die gute Nachricht: Ja, den gibt es.</strong></p>"]),
            ], '#f8fafc'),
            // Benefits
            self::sec([
                self::el('headline', ['text' => 'Was du bekommst', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'center']),
                self::el('list', ['items' => [
                    "Komplettes {$n} Programm",
                    "Wochenpl\u00e4ne und Vorlagen",
                    "Pers\u00f6nlicher Support",
                    'Zugang zur Community',
                    'Bonus-Material und Updates',
                ], 'icon' => "\u2705"]),
            ]),
            // Social Proof
            self::sec([
                self::el('headline', ['text' => 'Das sagen unsere Kunden', 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
                self::el('testimonial', ['quote' => "Schon nach 2 Wochen habe ich erste Ergebnisse gesehen!", 'author' => 'Stefan K.', 'role' => 'Teilnehmer', 'rating' => 5]),
                self::el('spacer', ['height' => '12px']),
                self::el('testimonial', ['quote' => "Ich war skeptisch, aber die Ergebnisse sprechen f\u00fcr sich!", 'author' => 'Maria L.', 'role' => 'Teilnehmerin', 'rating' => 5]),
            ], '#f8fafc'),
            // Price
            self::sec([
                self::el('price_box', ['price' => $price, 'currency' => "\u20ac", 'label' => 'Einmalzahlung \u2014 lebenslanger Zugang', 'button_text' => 'Jetzt starten', 'features' => ['Sofortiger Zugang', 'Alle Module freigeschaltet', '30-Tage-Geld-zur\u00fcck-Garantie', 'Kostenlose Updates'], 'badge' => 'Beliebteste Wahl']),
            ]),
            // FAQ
            self::sec([
                self::el('headline', ['text' => "H\u00e4ufige Fragen", 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
                self::el('faq', ['items' => [
                    ['q' => "F\u00fcr wen ist das geeignet?", 'a' => "F\u00fcr alle die im Bereich {$n} vorankommen wollen."],
                    ['q' => 'Wie lange habe ich Zugang?', 'a' => 'Lebenslangen Zugang. Einmal kaufen, f\u00fcr immer nutzen.'],
                    ['q' => "Was wenn es mir nicht gef\u00e4llt?", 'a' => '30-Tage-Geld-zur\u00fcck-Garantie. Ohne Wenn und Aber.'],
                    ['q' => 'Brauche ich Vorkenntnisse?', 'a' => 'Nein! Du kannst von Null starten.'],
                ], 'variant' => 'stacked_cards']),
            ], '#f8fafc'),
            // Final CTA
            self::sec([
                self::el('button', ['text' => "Jetzt f\u00fcr {$price}\u20ac starten", 'url' => '#checkout'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ]),
            // Footer
            self::sec([
                self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB | Widerrufsbelehrung</p>']),
            ], '#ffffff', '24px 0'),
        ];
    }

    private static function thankyou(string $n, string $title): array
    {
        return [
            self::sec([
                self::el('icon', ['icon' => "\u2705", 'size' => '64px', 'text' => ''], ['textAlign' => 'center']),
                self::el('headline', ['text' => 'Vielen Dank!', 'tag' => 'h1', 'html' => ''], ['fontSize' => '36px', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b\">Deine Anmeldung war erfolgreich. Pr\u00fcfe dein E-Mail-Postfach.</p>"]),
            ]),
            self::sec([
                self::el('headline', ['text' => "N\u00e4chste Schritte", 'tag' => 'h2', 'html' => ''], ['fontSize' => '22px', 'textAlign' => 'center']),
                self::el('list', ['items' => ["E-Mail pr\u00fcfen (auch Spam-Ordner)", 'Link in der E-Mail klicken', 'Zugang sofort nutzen'], 'icon' => "\u27A1\uFE0F"]),
                self::el('spacer', ['height' => '20px']),
                self::el('button', ['text' => 'Zur Community', 'url' => '/dashboard'], ['bgColor' => '#10b981', 'fontSize' => '18px', 'padding' => '14px 32px', 'borderRadius' => '12px']),
            ], '#f8fafc'),
            self::sec([
                self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz</p>']),
            ], '#ffffff', '24px 0'),
        ];
    }

    private static function checkout(string $n, string $price): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Deine Bestellung abschlie\u00dfen", 'tag' => 'h1', 'html' => ''], ['fontSize' => '32px', 'textAlign' => 'center']),
            ], '#ffffff', '32px 0'),
            self::sec([
                self::el('price_box', ['price' => $price, 'currency' => "\u20ac", 'label' => 'Einmalzahlung', 'button_text' => 'Jetzt sicher bestellen', 'features' => ['Sofortiger Zugang', '30-Tage-Geld-zur\u00fcck-Garantie', 'SSL-verschl\u00fcsselte Zahlung', 'Stripe / Digistore24'], 'badge' => '']),
            ]),
            self::sec([
                self::el('list', ['items' => ["\uD83D\uDD12 256-Bit SSL Verschl\u00fcsselung", "\uD83D\uDCB3 Zahlung via Stripe oder Digistore24", "\uD83D\uDCE7 Sofortige Zugangsdaten per E-Mail", "\u2705 30-Tage-Geld-zur\u00fcck-Garantie"], 'icon' => '']),
            ], '#f8fafc'),
            self::sec([
                self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB | Widerrufsbelehrung</p>']),
            ], '#ffffff', '24px 0'),
        ];
    }

    private static function vsl(string $n, string $title): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Das Geheimnis erfolgreicher {$n}-Experten", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'fontWeight' => '800', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:17px;color:#64748b\">Schau dir dieses kurze Video an und erfahre, wie du dein Ziel erreichst.</p>"]),
                self::el('spacer', ['height' => '12px']),
                self::el('video', ['video_id' => '', 'video_type' => 'youtube', 'video_url' => '']),
            ]),
            self::sec([
                self::el('button', ['text' => 'Ja, ich will mehr erfahren!', 'url' => '#optin', 'subtext' => 'Kostenlos und unverbindlich'], ['bgColor' => '#dc2626', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ], '#f8fafc'),
            self::sec([
                self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz</p>']),
            ], '#ffffff', '24px 0'),
        ];
    }

    private static function upsell(string $n): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Warte! Exklusives Angebot nur f\u00fcr dich", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'textAlign' => 'center', 'color' => '#dc2626']),
                self::el('countdown', ['mode' => 'evergreen', 'variant' => 'urgent', 'duration_minutes' => 15, 'label' => 'Dieses Angebot endet in:']),
                self::el('spacer', ['height' => '12px']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px\">Als Dankesch\u00f6n erh\u00e4ltst du <strong>50% Rabatt</strong> auf unser Premium-Paket.</p>"]),
            ]),
            self::sec([
                self::el('price_box', ['price' => '149', 'currency' => "\u20ac", 'label' => "statt 297\u20ac \u2014 nur jetzt", 'button_text' => 'Ja, Upgrade sichern!', 'features' => ['Alle Premium-Inhalte', '1:1 Coaching-Call', 'VIP-Community Zugang', 'Lifetime Updates'], 'badge' => '50% RABATT']),
                self::el('spacer', ['height' => '12px']),
                self::el('text', ['html' => '<p style="text-align:center"><a href="#skip" style="color:#94a3b8;font-size:14px">Nein danke, weiter zum Zugang</a></p>']),
            ]),
        ];
    }

    private static function downsell(string $n): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => 'Letzte Chance \u2014 Reduziertes Angebot', 'tag' => 'h1', 'html' => ''], ['fontSize' => '30px', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:17px;color:#64748b\">Hier eine g\u00fcnstigere Alternative:</p>"]),
            ]),
            self::sec([
                self::el('price_box', ['price' => '47', 'currency' => "\u20ac", 'label' => 'Einmalzahlung', 'button_text' => "Ja, f\u00fcr 47\u20ac sichern!", 'features' => ['Basis-Inhalte', 'E-Mail-Support', '30-Tage Zugang'], 'badge' => 'Budget-Freundlich']),
                self::el('spacer', ['height' => '12px']),
                self::el('text', ['html' => '<p style="text-align:center"><a href="#skip" style="color:#94a3b8;font-size:14px">Nein danke, weiter</a></p>']),
            ]),
        ];
    }

    private static function generic(string $title): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => $title, 'tag' => 'h1', 'html' => ''], ['fontSize' => '32px', 'textAlign' => 'center']),
                self::el('text', ['html' => '<p style="text-align:center;color:#64748b">Bearbeite diese Seite im Page Builder.</p>']),
            ]),
        ];
    }

    private static function el(string $type, array $content = [], array $styles = []): array
    {
        return [
            'id' => 'e_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 8),
            'type' => $type,
            'content' => $content,
            'styles' => (object)$styles, // force {} not [] in JSON
        ];
    }
}

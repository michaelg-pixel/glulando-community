<?php
/**
 * FunnelPageTemplates v1.3
 * v1.3: FIX Unicode — PHP braucht \u{XXXX} statt \uXXXX
 * v1.2: Footer-Sections entfernt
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
                    "Sofort umsetzbare Tipps f\u{00fc}r {$n}",
                    "Schritt-f\u{00fc}r-Schritt Anleitung",
                    'Bonus: Checkliste zum Ausdrucken',
                    "100% kostenlos \u{2014} kein Risiko",
                ], 'icon' => "\u{2713}"]),
                self::el('spacer', ['height' => '20px']),
                self::el('button', ['text' => 'Jetzt kostenlos herunterladen', 'url' => '#optin', 'subtext' => 'Kein Spam. Jederzeit abmelden.'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ]),
            self::sec([
                self::el('testimonial', ['quote' => 'Der Guide hat mir geholfen, endlich Klarheit zu bekommen. Absolute Empfehlung!', 'author' => 'Lisa M.', 'role' => 'Kundin', 'rating' => 5]),
            ], '#f8fafc'),
        ];
    }

    private static function salespage(string $n, string $title, string $price): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Erreiche dein Ziel in {$n} \u{2014} schneller als du denkst", 'tag' => 'h1', 'html' => ''], ['fontSize' => '38px', 'fontWeight' => '800', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b;max-width:640px;margin:0 auto\">Das System, das bereits hunderten Menschen geholfen hat. Kein Raten \u{2014} nur Ergebnisse.</p>"]),
                self::el('spacer', ['height' => '16px']),
                self::el('button', ['text' => 'Ja, ich will dabei sein!', 'url' => '#checkout', 'subtext' => "30-Tage-Geld-zur\u{00fc}ck-Garantie"], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px']),
            ]),
            self::sec([
                self::el('headline', ['text' => 'Kennst du das?', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'left']),
                self::el('text', ['html' => '<p>Du hast schon vieles versucht, aber nichts hat wirklich funktioniert. Du fragst dich: Gibt es nicht einen einfacheren Weg?</p><p><strong>Die gute Nachricht: Ja, den gibt es.</strong></p>']),
            ], '#f8fafc'),
            self::sec([
                self::el('headline', ['text' => 'Was du bekommst', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'center']),
                self::el('list', ['items' => [
                    "Komplettes {$n} Programm",
                    "Wochenpl\u{00e4}ne und Vorlagen",
                    "Pers\u{00f6}nlicher Support",
                    'Zugang zur Community',
                    'Bonus-Material und Updates',
                ], 'icon' => "\u{2705}"]),
            ]),
            self::sec([
                self::el('headline', ['text' => 'Das sagen unsere Kunden', 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
                self::el('testimonial', ['quote' => 'Schon nach 2 Wochen habe ich erste Ergebnisse gesehen!', 'author' => 'Stefan K.', 'role' => 'Teilnehmer', 'rating' => 5]),
                self::el('spacer', ['height' => '12px']),
                self::el('testimonial', ['quote' => "Ich war skeptisch, aber die Ergebnisse sprechen f\u{00fc}r sich!", 'author' => 'Maria L.', 'role' => 'Teilnehmerin', 'rating' => 5]),
            ], '#f8fafc'),
            self::sec([
                self::el('price_box', ['price' => $price, 'currency' => "\u{20ac}", 'label' => "Einmalzahlung \u{2014} lebenslanger Zugang", 'button_text' => 'Jetzt starten', 'features' => ['Sofortiger Zugang', 'Alle Module freigeschaltet', "30-Tage-Geld-zur\u{00fc}ck-Garantie", 'Kostenlose Updates'], 'badge' => 'Beliebteste Wahl']),
            ]),
            self::sec([
                self::el('headline', ['text' => "H\u{00e4}ufige Fragen", 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
                self::el('faq', ['items' => [
                    ['q' => "F\u{00fc}r wen ist das geeignet?", 'a' => "F\u{00fc}r alle die im Bereich {$n} vorankommen wollen."],
                    ['q' => 'Wie lange habe ich Zugang?', 'a' => "Lebenslangen Zugang. Einmal kaufen, f\u{00fc}r immer nutzen."],
                    ['q' => "Was wenn es mir nicht gef\u{00e4}llt?", 'a' => "30-Tage-Geld-zur\u{00fc}ck-Garantie. Ohne Wenn und Aber."],
                    ['q' => 'Brauche ich Vorkenntnisse?', 'a' => 'Nein! Du kannst von Null starten.'],
                ], 'variant' => 'stacked_cards']),
            ], '#f8fafc'),
            self::sec([
                self::el('button', ['text' => "Jetzt f\u{00fc}r {$price}\u{20ac} starten", 'url' => '#checkout'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ]),
        ];
    }

    private static function thankyou(string $n, string $title): array
    {
        return [
            self::sec([
                self::el('icon', ['icon' => "\u{2705}", 'size' => '64px', 'text' => ''], ['textAlign' => 'center']),
                self::el('headline', ['text' => 'Vielen Dank!', 'tag' => 'h1', 'html' => ''], ['fontSize' => '36px', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b\">Deine Anmeldung war erfolgreich. Pr\u{00fc}fe dein E-Mail-Postfach.</p>"]),
            ]),
            self::sec([
                self::el('headline', ['text' => "N\u{00e4}chste Schritte", 'tag' => 'h2', 'html' => ''], ['fontSize' => '22px', 'textAlign' => 'center']),
                self::el('list', ['items' => ["E-Mail pr\u{00fc}fen (auch Spam-Ordner)", 'Link in der E-Mail klicken', 'Zugang sofort nutzen'], 'icon' => "\u{27A1}\u{FE0F}"]),
                self::el('spacer', ['height' => '20px']),
                self::el('button', ['text' => 'Zur Community', 'url' => '/dashboard'], ['bgColor' => '#10b981', 'fontSize' => '18px', 'padding' => '14px 32px', 'borderRadius' => '12px']),
            ], '#f8fafc'),
        ];
    }

    private static function checkout(string $n, string $price): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Deine Bestellung abschlie\u{00df}en", 'tag' => 'h1', 'html' => ''], ['fontSize' => '32px', 'textAlign' => 'center']),
            ], '#ffffff', '32px 0'),
            self::sec([
                self::el('price_box', ['price' => $price, 'currency' => "\u{20ac}", 'label' => 'Einmalzahlung', 'button_text' => 'Jetzt sicher bestellen', 'features' => ['Sofortiger Zugang', "30-Tage-Geld-zur\u{00fc}ck-Garantie", "SSL-verschl\u{00fc}sselte Zahlung", 'Stripe / Digistore24'], 'badge' => '']),
            ]),
            self::sec([
                self::el('list', ['items' => ["\u{1F512} 256-Bit SSL Verschl\u{00fc}sselung", "\u{1F4B3} Zahlung via Stripe oder Digistore24", "\u{1F4E7} Sofortige Zugangsdaten per E-Mail", "\u{2705} 30-Tage-Geld-zur\u{00fc}ck-Garantie"], 'icon' => '']),
            ], '#f8fafc'),
        ];
    }

    private static function vsl(string $n, string $title): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Das Geheimnis erfolgreicher {$n}-Experten", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'fontWeight' => '800', 'textAlign' => 'center']),
                self::el('text', ['html' => '<p style="text-align:center;font-size:17px;color:#64748b">Schau dir dieses kurze Video an und erfahre, wie du dein Ziel erreichst.</p>']),
                self::el('spacer', ['height' => '12px']),
                self::el('video', ['video_id' => '', 'video_type' => 'youtube', 'video_url' => '']),
            ]),
            self::sec([
                self::el('button', ['text' => 'Ja, ich will mehr erfahren!', 'url' => '#optin', 'subtext' => 'Kostenlos und unverbindlich'], ['bgColor' => '#dc2626', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            ], '#f8fafc'),
        ];
    }

    private static function upsell(string $n): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Warte! Exklusives Angebot nur f\u{00fc}r dich", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'textAlign' => 'center', 'color' => '#dc2626']),
                self::el('countdown', ['mode' => 'evergreen', 'variant' => 'urgent', 'duration_minutes' => 15, 'label' => 'Dieses Angebot endet in:']),
                self::el('spacer', ['height' => '12px']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px\">Als Dankesch\u{00f6}n erh\u{00e4}ltst du <strong>50% Rabatt</strong> auf unser Premium-Paket.</p>"]),
            ]),
            self::sec([
                self::el('price_box', ['price' => '149', 'currency' => "\u{20ac}", 'label' => "statt 297\u{20ac} \u{2014} nur jetzt", 'button_text' => 'Ja, Upgrade sichern!', 'features' => ['Alle Premium-Inhalte', '1:1 Coaching-Call', 'VIP-Community Zugang', 'Lifetime Updates'], 'badge' => '50% RABATT']),
                self::el('spacer', ['height' => '12px']),
                self::el('text', ['html' => '<p style="text-align:center"><a href="#skip" style="color:#94a3b8;font-size:14px">Nein danke, weiter zum Zugang</a></p>']),
            ]),
        ];
    }

    private static function downsell(string $n): array
    {
        return [
            self::sec([
                self::el('headline', ['text' => "Letzte Chance \u{2014} Reduziertes Angebot", 'tag' => 'h1', 'html' => ''], ['fontSize' => '30px', 'textAlign' => 'center']),
                self::el('text', ['html' => "<p style=\"text-align:center;font-size:17px;color:#64748b\">Hier eine g\u{00fc}nstigere Alternative:</p>"]),
            ]),
            self::sec([
                self::el('price_box', ['price' => '47', 'currency' => "\u{20ac}", 'label' => 'Einmalzahlung', 'button_text' => "Ja, f\u{00fc}r 47\u{20ac} sichern!", 'features' => ['Basis-Inhalte', 'E-Mail-Support', '30-Tage Zugang'], 'badge' => 'Budget-Freundlich']),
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
            'styles' => (object)$styles,
        ];
    }
}
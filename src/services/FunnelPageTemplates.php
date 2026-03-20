<?php
/**
 * FunnelPageTemplates v1.0
 * Fertige page_data Templates fuer jeden Step-Typ.
 * Alle Texte, CTAs, Testimonials, FAQ, Footer — sofort im Builder bearbeitbar.
 */

namespace Glulando\Services;

class FunnelPageTemplates
{
    /**
     * Erstellt fertige page_data JSON fuer einen Step-Typ.
     * @param string $stepType  z.B. 'optin', 'salespage', 'checkout'
     * @param string $niche     z.B. 'Fitness & Gesundheit'
     * @param string $title     Step-Titel
     * @param string $price     z.B. '297'
     * @return string JSON page_data
     */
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

    private static function optin(string $n, string $title): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => "Kostenlos: Dein {$n} Erfolgsguide", 'tag' => 'h1', 'html' => ''], ['fontSize' => '36px', 'fontWeight' => '800', 'textAlign' => 'center']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b\">Entdecke die bewährten Strategien, die bereits hunderten Kunden geholfen haben. Hol dir jetzt den kostenlosen Guide.</p>"]),
            self::el('spacer', ['height' => '16px']),
            self::el('image', ['src' => '', 'alt' => 'Lead Magnet Vorschau', 'borderRadius' => '16px']),
            self::el('spacer', ['height' => '24px']),
            self::el('list', ['items' => [
                "Sofort umsetzbare Tipps fuer {$n}",
                'Schritt-fuer-Schritt Anleitung',
                'Bonus: Checkliste zum Ausdrucken',
                '100% kostenlos — kein Risiko',
            ], 'icon' => "\u2713"]),
            self::el('spacer', ['height' => '24px']),
            self::el('button', ['text' => 'Jetzt kostenlos herunterladen', 'url' => '#optin', 'subtext' => 'Kein Spam. Jederzeit abmelden.'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            self::el('spacer', ['height' => '32px']),
            self::el('divider'),
            self::el('testimonial', ['quote' => "Der Guide hat mir geholfen, endlich Klarheit zu bekommen. Absolute Empfehlung!", 'author' => 'Lisa M.', 'role' => 'Kundin', 'rating' => 5]),
            self::el('spacer', ['height' => '24px']),
            self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB</p>']),
        ];
    }

    private static function salespage(string $n, string $title, string $price): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => "Erreiche dein Ziel in {$n} — schneller als du denkst", 'tag' => 'h1', 'html' => ''], ['fontSize' => '38px', 'fontWeight' => '800', 'textAlign' => 'center']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b;max-width:640px;margin:0 auto\">Das bewaehrte System, das bereits hunderten Menschen geholfen hat. Kein Raten, kein Zeitverlust — nur Ergebnisse.</p>"]),
            self::el('spacer', ['height' => '20px']),
            self::el('button', ['text' => 'Ja, ich will dabei sein!', 'url' => '#checkout', 'subtext' => '30-Tage-Geld-zurueck-Garantie'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px']),
            self::el('spacer', ['height' => '40px']),
            self::el('divider'),
            // Problem
            self::el('headline', ['text' => 'Kennst du das?', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'left']),
            self::el('text', ['html' => "<p>Du hast schon vieles versucht, aber nichts hat wirklich funktioniert. Du bist frustriert, weil du nicht weiterkommst. Und du fragst dich: Gibt es nicht einen einfacheren Weg?</p><p><strong>Die gute Nachricht: Ja, den gibt es.</strong></p>"]),
            self::el('spacer', ['height' => '24px']),
            // Solution
            self::el('headline', ['text' => 'Was du bekommst', 'tag' => 'h2', 'html' => ''], ['fontSize' => '28px', 'textAlign' => 'center']),
            self::el('list', ['items' => [
                "Komplettes {$n} Programm",
                'Wochenpläne und Vorlagen',
                'Persoenlicher Support',
                'Zugang zur Community',
                'Bonus-Material und Updates',
            ], 'icon' => "\u2705"]),
            self::el('spacer', ['height' => '24px']),
            // Social Proof
            self::el('headline', ['text' => 'Das sagen unsere Kunden', 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
            self::el('testimonial', ['quote' => "Endlich ein Programm, das haelt was es verspricht. Schon nach 2 Wochen habe ich erste Ergebnisse gesehen!", 'author' => 'Stefan K.', 'role' => 'Teilnehmer', 'rating' => 5]),
            self::el('spacer', ['height' => '12px']),
            self::el('testimonial', ['quote' => "Ich war skeptisch, aber die Ergebnisse sprechen fuer sich. Absolute Empfehlung!", 'author' => 'Maria L.', 'role' => 'Teilnehmerin', 'rating' => 5]),
            self::el('spacer', ['height' => '32px']),
            // Price
            self::el('price_box', ['price' => $price, 'currency' => "\u20ac", 'label' => 'Einmalzahlung — lebenslanger Zugang', 'button_text' => 'Jetzt starten', 'features' => ['Sofortiger Zugang', 'Alle Module freigeschaltet', '30-Tage-Geld-zurueck-Garantie', 'Kostenlose Updates'], 'badge' => 'Beliebteste Wahl']),
            self::el('spacer', ['height' => '32px']),
            // FAQ
            self::el('headline', ['text' => 'Häufige Fragen', 'tag' => 'h2', 'html' => ''], ['fontSize' => '24px', 'textAlign' => 'center']),
            self::el('faq', ['items' => [
                ['q' => 'Fuer wen ist das geeignet?', 'a' => "Fuer alle die im Bereich {$n} vorankommen wollen — egal ob Anfaenger oder Fortgeschrittene."],
                ['q' => 'Wie lange habe ich Zugang?', 'a' => 'Du erhaeltst lebenslangen Zugang. Einmal kaufen, fuer immer nutzen.'],
                ['q' => 'Was wenn es mir nicht gefaellt?', 'a' => 'Kein Risiko: 30-Tage-Geld-zurueck-Garantie. Ohne Wenn und Aber.'],
                ['q' => 'Brauche ich Vorkenntnisse?', 'a' => 'Nein! Das Programm ist so aufgebaut, dass du von Null starten kannst.'],
            ], 'variant' => 'stacked_cards']),
            self::el('spacer', ['height' => '32px']),
            self::el('button', ['text' => "Jetzt fuer {$price}\u20ac starten", 'url' => '#checkout'], ['bgColor' => '#8b5cf6', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            self::el('spacer', ['height' => '32px']),
            self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB | Widerrufsbelehrung</p>']),
        ];
    }

    private static function thankyou(string $n, string $title): array
    {
        return [
            self::el('spacer', ['height' => '48px']),
            self::el('icon', ['icon' => "\u2705", 'size' => '64px', 'text' => ''], ['textAlign' => 'center']),
            self::el('headline', ['text' => 'Vielen Dank!', 'tag' => 'h1', 'html' => ''], ['fontSize' => '36px', 'textAlign' => 'center']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px;color:#64748b\">Deine Anmeldung war erfolgreich. Pruefe dein E-Mail-Postfach — du erhaeltst in Kuerze eine Bestaetigung.</p>"]),
            self::el('spacer', ['height' => '24px']),
            self::el('headline', ['text' => 'Naechste Schritte', 'tag' => 'h2', 'html' => ''], ['fontSize' => '22px', 'textAlign' => 'center']),
            self::el('list', ['items' => ['E-Mail pruefen (auch Spam-Ordner)', 'Link in der E-Mail klicken', 'Zugang sofort nutzen'], 'icon' => "\u27A1\uFE0F"]),
            self::el('spacer', ['height' => '24px']),
            self::el('button', ['text' => 'Zur Community', 'url' => '/dashboard'], ['bgColor' => '#10b981', 'fontSize' => '18px', 'padding' => '14px 32px', 'borderRadius' => '12px']),
            self::el('spacer', ['height' => '40px']),
            self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz</p>']),
        ];
    }

    private static function checkout(string $n, string $price): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => 'Deine Bestellung abschliessen', 'tag' => 'h1', 'html' => ''], ['fontSize' => '32px', 'textAlign' => 'center']),
            self::el('spacer', ['height' => '16px']),
            self::el('price_box', ['price' => $price, 'currency' => "\u20ac", 'label' => 'Einmalzahlung', 'button_text' => 'Jetzt sicher bestellen', 'features' => ['Sofortiger Zugang', '30-Tage-Geld-zurueck-Garantie', 'SSL-verschluesselte Zahlung', 'Stripe / Digistore24'], 'badge' => '']),
            self::el('spacer', ['height' => '24px']),
            self::el('list', ['items' => ["\u{1F512} 256-Bit SSL Verschluesselung", "\u{1F4B3} Zahlung via Stripe oder Digistore24", "\u{1F4E7} Sofortige Zugangsdaten per E-Mail", "\u2705 30-Tage-Geld-zurueck-Garantie"], 'icon' => '']),
            self::el('spacer', ['height' => '24px']),
            self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz | AGB | Widerrufsbelehrung</p>']),
        ];
    }

    private static function vsl(string $n, string $title): array
    {
        return [
            self::el('spacer', ['height' => '24px']),
            self::el('headline', ['text' => "Das Geheimnis erfolgreicher {$n}-Experten", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'fontWeight' => '800', 'textAlign' => 'center']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:17px;color:#64748b\">Schau dir dieses kurze Video an und erfahre, wie du in den naechsten 30 Tagen dein Ziel erreichst.</p>"]),
            self::el('spacer', ['height' => '16px']),
            self::el('video', ['video_id' => '', 'video_type' => 'youtube', 'video_url' => '']),
            self::el('spacer', ['height' => '24px']),
            self::el('button', ['text' => 'Ja, ich will mehr erfahren!', 'url' => '#optin', 'subtext' => 'Kostenlos und unverbindlich'], ['bgColor' => '#dc2626', 'fontSize' => '20px', 'padding' => '18px 40px', 'borderRadius' => '14px', 'btnWidth' => '100%']),
            self::el('spacer', ['height' => '32px']),
            self::el('text', ['html' => '<p style="text-align:center;font-size:12px;color:#94a3b8">Impressum | Datenschutz</p>']),
        ];
    }

    private static function upsell(string $n): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => "Warte! Exklusives Angebot nur fuer dich", 'tag' => 'h1', 'html' => ''], ['fontSize' => '34px', 'textAlign' => 'center', 'color' => '#dc2626']),
            self::el('countdown', ['mode' => 'evergreen', 'variant' => 'urgent', 'duration_minutes' => 15, 'label' => 'Dieses Angebot endet in:']),
            self::el('spacer', ['height' => '16px']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:18px\">Als Dankeschoen fuer deinen Kauf erhaeltst du <strong>50% Rabatt</strong> auf unser Premium-Paket.</p>"]),
            self::el('price_box', ['price' => '149', 'currency' => "\u20ac", 'label' => 'statt 297\u20ac — nur jetzt', 'button_text' => 'Ja, Upgrade sichern!', 'features' => ['Alle Premium-Inhalte', '1:1 Coaching-Call', 'VIP-Community Zugang', 'Lifetime Updates'], 'badge' => '50% RABATT']),
            self::el('spacer', ['height' => '16px']),
            self::el('text', ['html' => '<p style="text-align:center"><a href="#skip" style="color:#94a3b8;font-size:14px">Nein danke, weiter zum Zugang</a></p>']),
        ];
    }

    private static function downsell(string $n): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => 'Letzte Chance — Reduziertes Angebot', 'tag' => 'h1', 'html' => ''], ['fontSize' => '30px', 'textAlign' => 'center']),
            self::el('text', ['html' => "<p style=\"text-align:center;font-size:17px;color:#64748b\">Wir verstehen, dass das Premium-Paket nicht fuer jeden passt. Deshalb hier eine guenstigere Alternative:</p>"]),
            self::el('price_box', ['price' => '47', 'currency' => "\u20ac", 'label' => 'Einmalzahlung', 'button_text' => 'Ja, fuer 47\u20ac sichern!', 'features' => ['Basis-Inhalte', 'E-Mail-Support', '30-Tage Zugang'], 'badge' => 'Budget-Freundlich']),
            self::el('spacer', ['height' => '16px']),
            self::el('text', ['html' => '<p style="text-align:center"><a href="#skip" style="color:#94a3b8;font-size:14px">Nein danke, weiter</a></p>']),
        ];
    }

    private static function generic(string $title): array
    {
        return [
            self::el('spacer', ['height' => '32px']),
            self::el('headline', ['text' => $title, 'tag' => 'h1', 'html' => ''], ['fontSize' => '32px', 'textAlign' => 'center']),
            self::el('text', ['html' => '<p style="text-align:center;color:#64748b">Bearbeite diese Seite im Page Builder.</p>']),
            self::el('spacer', ['height' => '24px']),
        ];
    }

    private static function el(string $type, array $content = [], array $styles = []): array
    {
        return [
            'id' => 'e_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 8),
            'type' => $type,
            'content' => $content,
            'styles' => $styles,
        ];
    }
}

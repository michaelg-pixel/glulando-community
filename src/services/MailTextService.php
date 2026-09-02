<?php
/**
 * glulando.de — MailTextService v1.0 (02.09.2026)
 *
 * Erzeugt den TEXT-TEIL (text/plain) einer Mail aus dem HTML-Teil.
 *
 * WARUM ES DIESE KLASSE GIBT: MailService::send() bildet den Textteil bisher
 * per strip_tags(). Das behaelt den Ankertext und wirft die URL weg — aus
 *   <a href="https://...">Hier ansehen</a>
 * wird "Hier ansehen". Der Empfaenger sieht einen Satz, der auf etwas
 * verweist, das nicht da ist. Aufgefallen am 01.09.2026 bei der Kampagne
 * "Lifestyle Rebell": ein Empfaenger antwortete mit "kein link gefunden".
 *
 * Betroffen sind nur Clients, die den Textteil anzeigen (Textmodus, alte
 * Clients, manche Weiterleitungen). Das sind wenige Prozent — aber genau die
 * bekommen eine Mail, die nachweislich unbrauchbar ist.
 *
 * REIHENFOLGE IST WICHTIG:
 *   1. script/style/head-Bloecke RAUS, sonst landet CSS im Text.
 *   2. Links ERSETZEN, solange die Tags noch da sind.
 *   3. Blockelemente in Umbrueche wandeln.
 *   4. Erst dann strip_tags + Entities dekodieren.
 * Wird 2. nach 4. gemacht, sind die URLs bereits verloren.
 */

namespace Glulando\Services;

class MailTextService
{
    private const IMPRESSUM_URL   = 'https://glulando.de/legal/impressum';
    private const DATENSCHUTZ_URL = 'https://glulando.de/legal/datenschutz';

    /**
     * HTML -> lesbarer Text mit vollstaendigen URLs.
     * Leeres HTML gibt leeren String zurueck; der Aufrufer faellt dann auf
     * das bisherige Verhalten von MailService zurueck.
     */
    public static function fromHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') return '';

        // 1. Nicht-Inhalt entfernen (CSS/JS/Kommentare/head).
        $t = preg_replace('#<(script|style|head)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $t = preg_replace('/<!--.*?-->/s', ' ', $t) ?? $t;

        // 2. Links: Ankertext + URL. Reihenfolge siehe Klassenkopf.
        $t = preg_replace_callback(
            '#<a\b[^>]*?href\s*=\s*("|\')(.*?)\1[^>]*>(.*?)</a>#is',
            static fn(array $m): string => self::link((string)$m[2], (string)$m[3]),
            $t
        ) ?? $t;

        // 3. Blockelemente -> Umbrueche, Listenpunkte sichtbar machen.
        $t = preg_replace('#<li\b[^>]*>#i', "\n- ", $t) ?? $t;
        $t = preg_replace('#<br\s*/?>#i', "\n", $t) ?? $t;
        // </li> bewusst NICHT ersetzen — <li> setzt den Umbruch bereits.
        $t = preg_replace('#</(p|div|tr|h1|h2|h3|h4|ul|ol|table)>#i', "\n\n", $t) ?? $t;
        $t = preg_replace('#<(hr)\s*/?>#i', "\n----------\n", $t) ?? $t;

        // 4. Restliche Tags weg, dann Entities aufloesen (&auml; etc.).
        $t = strip_tags($t);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return self::tidy($t);
    }

    /**
     * Ankertext und Ziel zusammenfuehren.
     * Ist der Text bereits die URL (oder leer), wird sie nur einmal gesetzt —
     * "https://... : https://..." liest sich wie ein Fehler.
     * mailto/tel behalten ihre lesbare Form ohne Schema-Doppelung.
     */
    private static function link(string $href, string $inner): string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = self::tidy(html_entity_decode(strip_tags($inner), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        if ($href === '' || str_starts_with($href, '#')) return $text;
        if (stripos($href, 'mailto:') === 0 || stripos($href, 'tel:') === 0) {
            $plain = substr($href, strpos($href, ':') + 1);
            return $text !== '' && strcasecmp($text, $plain) !== 0 ? "{$text} ({$plain})" : $plain;
        }
        if ($text === '' || strcasecmp($text, $href) === 0) return $href;

        return "{$text}:\n{$href}";
    }

    /** Whitespace normalisieren: keine Zeilen mit Leerzeichen, max. eine Leerzeile. */
    private static function tidy(string $t): string
    {
        $t = str_replace(["\r\n", "\r", "\xC2\xA0"], ["\n", "\n", ' '], $t);
        $t = preg_replace('/[ \t]+/u', ' ', $t) ?? $t;
        $t = preg_replace('/ *\n */u', "\n", $t) ?? $t;
        $t = preg_replace('/\n{3,}/u', "\n\n", $t) ?? $t;
        return trim($t);
    }

    /**
     * Pflichtangaben fuer den Textteil.
     * MailService haengt Signatur und Rechtstext erst NACH dem Aufruf an das
     * HTML an — ein selbst gebauter Textteil kennt sie also nicht und waere
     * ohne diesen Block ohne Impressum und ohne Abmeldelink unterwegs.
     */
    public static function legalFooter(string $unsubUrl): string
    {
        $lines = [
            '',
            '--',
            'Du erhaeltst diese E-Mail, weil du dich fuer ein Angebot von glulando.de eingetragen hast.',
        ];
        if (trim($unsubUrl) !== '') {
            $lines[] = 'Abmelden: ' . trim($unsubUrl);
        }
        $lines[] = 'Impressum: ' . self::IMPRESSUM_URL;
        $lines[] = 'Datenschutz: ' . self::DATENSCHUTZ_URL;
        $lines[] = 'glulando.de - Michael Gluska';

        return implode("\n", $lines);
    }

    /** Komfort: fertiger Textteil inkl. Pflichtangaben. */
    public static function build(string $html, string $unsubUrl = ''): string
    {
        $body = self::fromHtml($html);
        if ($body === '') return '';
        return $body . "\n" . self::legalFooter($unsubUrl);
    }
}

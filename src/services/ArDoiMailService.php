<?php
/**
 * glulando.de — ArDoiMailService v1.1 (26.08.2026)
 *
 * Betreff und Inhalt der Bestaetigungsmail (Double-Opt-in) je Konto.
 *
 * v1.1: Der Ersatzweg unter dem Knopf ist jetzt ein ECHTER Link, nicht nur
 *       die abgedruckte Adresse. Viele Programme wandeln blossen Text
 *       nicht in einen Verweis um (Outlook im Nur-Text-Modus, einige
 *       Firmenpostfaecher, Apple Mail bei umbrochenen Adressen) — dort war
 *       der Ersatzweg bisher nur zum Abtippen. Wer den Knopf nicht sieht,
 *       weil Bilder oder Formatierungen unterdrueckt werden, hat jetzt
 *       zwei klickbare Wege. Die Adresse bleibt zusaetzlich lesbar
 *       abgedruckt: bei reinem Text ist sie dann wenigstens kopierbar.
 * v1.0: Erste Fassung, Texte je Konto aenderbar.
 *
 * WARUM UEBERHAUPT AENDERBAR: die Bestaetigungsmail ist die erste Nachricht,
 * die ein neuer Kontakt vom Kunden bekommt — und die einzige, die er
 * bekommt, wenn er nicht klickt. Ein fremder Ton oder ein Betreff, den der
 * Empfaenger nicht zuordnen kann, kostet an dieser Stelle die meisten
 * Kontakte. Bisher stand der Text fest im ArOptinController.
 *
 * WAS BEWUSST NICHT AENDERBAR IST: der Bestaetigungsknopf, der Ersatzlink
 * darunter und der Hinweis "Du hast dich nicht angemeldet?". Sie sind der
 * Nachweis der Einwilligung (§ 7 UWG) und duerfen nicht wegkonfiguriert
 * werden koennen. Der Kunde gestaltet die Ansprache, nicht die Mechanik.
 *
 * KEINE WERBUNG IN DIESER MAIL: nach staendiger Rechtsprechung darf die
 * Bestaetigungsmail nur zur Bestaetigung auffordern. Deshalb wird HTML aus
 * dem Text entfernt — kein Bild, kein Link, kein Angebot. Der Hinweis
 * steht so auch in der Oberflaeche.
 *
 * Alle Felder duerfen leer sein: dann greift der Vorgabetext.
 */

namespace Glulando\Services;

class ArDoiMailService
{
    public const SUBJECT_MAX  = 120;
    public const HEADLINE_MAX = 90;
    public const TEXT_MAX     = 600;
    public const BUTTON_MAX   = 40;

    /** Vorgabe — bewusst kurz, sachlich und ohne Werbung. */
    public static function defaults(): array
    {
        return [
            'subject'  => 'Bitte bestätige deine Anmeldung',
            'headline' => '',
            'text'     => 'bitte bestätige kurz deine Anmeldung. Ein Klick genügt — '
                        . 'ohne Bestätigung schicken wir dir nichts.',
            'button'   => 'Anmeldung bestätigen',
        ];
    }

    /** Gespeicherte Werte des Kontos, leere Felder aus der Vorgabe. */
    public static function forAccount(?object $acc): array
    {
        $d = self::defaults();
        if (!$acc) return $d;

        foreach (['subject', 'headline', 'text', 'button'] as $k) {
            $v = trim((string)($acc->{'doi_' . $k} ?? ''));
            if ($v !== '') $d[$k] = $v;
        }
        return $d;
    }

    /** Nur die gespeicherten Werte — fuer die Oberflaeche (leer = Vorgabe). */
    public static function stored(?object $acc): array
    {
        $out = [];
        foreach (['subject', 'headline', 'text', 'button'] as $k) {
            $out[$k] = $acc ? trim((string)($acc->{'doi_' . $k} ?? '')) : '';
        }
        return $out;
    }

    /**
     * Eingaben saeubern. Kein HTML, keine Steuerzeichen, keine
     * Zeilenumbrueche im Betreff (Kopfzeilen-Injektion).
     *
     * @return array{subject:string,headline:string,text:string,button:string}
     */
    public static function sanitize(array $in): array
    {
        return [
            'subject'  => self::line((string)($in['subject'] ?? ''), self::SUBJECT_MAX),
            'headline' => self::line((string)($in['headline'] ?? ''), self::HEADLINE_MAX),
            'text'     => self::block((string)($in['text'] ?? ''), self::TEXT_MAX),
            'button'   => self::line((string)($in['button'] ?? ''), self::BUTTON_MAX),
        ];
    }

    /**
     * Die fertige Mail.
     *
     * @param string $url  Bestaetigungslink (bereits signiert)
     * @param string $name Name des Kontakts, darf leer sein
     */
    public static function html(?object $acc, string $url, string $name = ''): string
    {
        $c  = self::forAccount($acc);
        $u  = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $hi = trim($name) !== ''
            ? 'Hallo ' . self::e(trim($name))
            : 'Hallo';

        $head = '';
        if ($c['headline'] !== '') {
            $head = '<p style="font-size:19px;font-weight:800;line-height:1.35;margin:0 0 12px">'
                . self::e($c['headline']) . '</p>';
        }

        // Mehrere Absaetze: Leerzeile trennt.
        $body = '';
        foreach (preg_split('/\n{2,}/', $c['text']) ?: [] as $i => $part) {
            $part = trim($part);
            if ($part === '') continue;
            $txt = nl2br(self::e($part));
            $body .= '<p style="margin:0 0 12px">'
                . ($i === 0 ? $hi . ',<br>' : '') . $txt . '</p>';
        }
        if ($body === '') $body = '<p style="margin:0 0 12px">' . $hi . ',</p>';

        return '<div style="font-family:-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;'
            . 'font-size:15px;line-height:1.65;color:#0f172a">'
            . $head . $body
            . '<p style="margin:22px 0"><a href="' . $u . '" '
            . 'style="background:#0891B2;color:#fff;text-decoration:none;font-weight:700;'
            . 'padding:13px 22px;border-radius:10px;display:inline-block">'
            . self::e($c['button']) . '</a></p>'
            . self::fallback($u)
            . '<p style="font-size:12.5px;color:#64748b">Du hast dich nicht angemeldet? '
            . 'Dann ignoriere diese Mail einfach — ohne Klick passiert nichts.</p></div>';
    }

    /**
     * Ersatzweg unter dem Knopf: EIN schlichter Textlink plus die
     * abgedruckte Adresse.
     *
     * Der Link ist bewusst unterstrichen und blau — er soll auch dann als
     * Verweis erkennbar sein, wenn das Programm Farben zurueckhaelt.
     * `word-break` verhindert, dass die lange Adresse die Mail auf dem
     * Handy in die Breite zieht.
     */
    private static function fallback(string $u): string
    {
        return '<p style="font-size:12.5px;color:#64748b;margin:0 0 12px">'
            . 'Der Knopf funktioniert nicht? Dann nutze diesen Link: '
            . '<a href="' . $u . '" style="color:#0E7490;text-decoration:underline;'
            . 'font-weight:600">Anmeldung bestätigen</a></p>'
            . '<p style="font-size:12px;color:#94a3b8;line-height:1.5;margin:0 0 18px;'
            . 'word-break:break-all">Oder kopiere diese Adresse in deinen Browser:<br>'
            . '<a href="' . $u . '" style="color:#94a3b8;text-decoration:underline">'
            . $u . '</a></p>';
    }

    // ────────────────────────────────────────────── intern

    private static function line(string $raw, int $max): string
    {
        $v = strip_tags(trim($raw));
        $v = preg_replace('/[\r\n\t\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
        $v = trim(preg_replace('/\s{2,}/u', ' ', $v) ?? '');
        return $v !== '' ? mb_substr($v, 0, $max) : '';
    }

    private static function block(string $raw, int $max): string
    {
        $v = strip_tags(str_replace(["\r\n", "\r"], "\n", trim($raw)));
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $v) ?? '';
        $v = preg_replace('/\n{3,}/', "\n\n", $v) ?? '';
        return mb_substr(trim($v), 0, $max);
    }

    private static function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}

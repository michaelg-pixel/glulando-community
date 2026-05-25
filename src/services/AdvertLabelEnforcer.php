<?php
/**
 * glulando.de — AdvertLabelEnforcer v1.2
 *
 * Garantiert, dass JEDER ausgehende KI-Text mit Promo-/Affiliate-Link das
 * gesetzlich vorgeschriebene Werbe-Label " (Werbung)" direkt hinter dem Link traegt.
 *
 * v1.2 (25.05.2026): + limitResourceLinks() — erzwingt deterministisch MAX. EINEN
 *   /resources/{id}-Link pro Post/Kommentar. Die KI listete trotz Prompt mehrere
 *   Resource-Links in einem Post (z.B. /resources/17 UND /resources/14), teils mit
 *   totem Ziel. Ueberzaehlige Resource-URLs (+ optionales Label dahinter) werden
 *   entfernt, der erste Link bleibt. Laeuft VOR Markdown-Entpacken/Labeling.
 * v1.1 (22.05.2026): + PostContentSanitizer::clean() als ALLERERSTER Schritt
 *   (vor dem http-Early-Return), damit Platzhalter-Link-Tokens wie
 *   "[Link zum Kurs]" auch dann entfernt werden, wenn der Text gar keinen
 *   echten http-Link enthaelt. Greift dadurch fuer alle enforce()-Aufrufer
 *   (Coach-Replies, KI-Experten, Mentions, AutoPost).
 *
 * Rechtsgrundlage: UWG §5a Abs. 4 (Schleichwerbungs-Verbot)
 * Anwendung: Coach-Replies, KI-Experten-Antworten, @-Mention-Replies, Auto-Posts.
 *
 * Idempotent: Texte mit bereits korrekt gekennzeichneten Links bleiben unveraendert.
 * Auch "(Anzeige)" und "(Ad)" werden als gueltige Kennzeichnung anerkannt.
 *
 * Nutzung:
 *   $cleanText = AdvertLabelEnforcer::enforce($aiOutput);
 *   $cleanText = AdvertLabelEnforcer::enforce($aiOutput, 'en'); // -> " (Ad)"
 */

namespace Glulando\Services;

class AdvertLabelEnforcer
{
    /** Wie viele Zeichen nach dem Link werden auf vorhandenes Label geprueft. */
    private const LOOKAHEAD = 25;

    /** Max. erlaubte /resources/{id}-Links pro Text. */
    private const MAX_RESOURCE_LINKS = 1;

    /** Gueltige Werbe-Labels (case-insensitive). */
    private const VALID_LABELS_REGEX = '/^\s*\((?:Werbung|Anzeige|Ad|Sponsored|Werbelink)\)/iu';

    /**
     * Haengt " (Werbung)" (oder Sprach-aequivalent) hinter jeden Link, der noch
     * keine Werbe-Kennzeichnung hat. Entfernt zuvor halluzinierte Platzhalter-Links
     * und reduziert ueberzaehlige Resource-Links auf einen.
     *
     * @param string $text   AI-Output
     * @param string $lang   'de' (default) oder 'en'
     * @return string
     */
    public static function enforce(string $text, string $lang = 'de'): string
    {
        // v1.1: Halluzinierte Platzhalter-/Fake-Links zuerst raus (auch ohne http).
        $text = PostContentSanitizer::clean($text);

        // v1.2: Max. EIN Resource-Link pro Post — Ueberzaehlige entfernen.
        $text = self::limitResourceLinks($text, self::MAX_RESOURCE_LINKS);

        if ($text === '' || mb_strpos($text, 'http') === false) return $text;

        $label = $lang === 'en' ? ' (Ad)' : ' (Werbung)';

        // Markdown-Links [Title](URL) zuerst entpacken (Frontend rendert kein Markdown,
        // aber sie wuerden den Link verstecken)
        $text = preg_replace_callback(
            '/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/u',
            fn($m) => $m[1] . ': ' . $m[2],
            $text
        );

        return preg_replace_callback(
            '#(https?://[^\s<>"\']+)#u',
            function ($m) use ($text, $label) {
                // Trailing punctuation aus URL holen, damit "https://x.com." nicht
                // als ".com." gilt
                $url = rtrim($m[1], '.,;:!?)');
                $trailing = substr($m[1], strlen($url));

                $pos = mb_strpos($text, $m[1]);
                if ($pos === false) return $url . $trailing . $label;

                $after = mb_substr($text, $pos + mb_strlen($m[1]), self::LOOKAHEAD);
                if (preg_match(self::VALID_LABELS_REGEX, $after)) {
                    return $m[1]; // schon korrekt gekennzeichnet
                }

                return $url . $trailing . $label;
            },
            $text
        );
    }

    /**
     * v1.2: Reduziert /resources/{id}-Links auf max. $max Stueck.
     * Behaelt die ersten $max, entfernt jede weitere URL inkl. evtl. direkt
     * folgendem Werbe-Label und Satzzeichen. Laeuft vor dem Labeling, daher ist
     * ein Label hinter ueberzaehligen Links nur bei Re-Processing vorhanden.
     */
    private static function limitResourceLinks(string $text, int $max = 1): string
    {
        if ($text === '' || $max < 0) return $text;
        // Vollstaendige http(s)-URL die auf /resources/{id} zeigt, inkl. evtl.
        // Satzzeichen direkt danach und optionalem Werbe-Label.
        $pattern = '#https?://[^\s<>"\']*?/resources/\d+[.,;:!?]*'
                 . '(?:\s*\((?:Werbung|Anzeige|Ad|Sponsored|Werbelink)\))?#iu';

        $count = preg_match_all($pattern, $text, $m);
        if ($count === false || $count <= $max) return $text;

        $seen = 0;
        $out = preg_replace_callback(
            $pattern,
            function ($mm) use (&$seen, $max) {
                $seen++;
                return $seen <= $max ? $mm[0] : ' ';
            },
            $text
        );
        if ($out === null) return $text;

        // Luecken aufraeumen (Doppel-Spaces, Space vor Satzzeichen, leere Klammern)
        $out = preg_replace('/[ \t]{2,}/u', ' ', $out);
        $out = preg_replace('/\s+([.,;:!?])/u', '$1', $out);
        $out = preg_replace('/\(\s*\)/u', '', $out);
        $out = preg_replace('/[ \t]+\n/u', "\n", $out);
        $out = trim($out);

        if ($out === '') return $text; // Notbremse
        error_log('[AdvertLabel] limited resource links: ' . $count . ' -> ' . $max);
        return $out;
    }

    /**
     * Pruefen ob ein Text Links ohne Label enthaelt (fuer Logging/Audits).
     */
    public static function hasUnlabeledLink(string $text): bool
    {
        if (!preg_match_all('#(https?://[^\s<>"\']+)#u', $text, $m, PREG_OFFSET_CAPTURE)) {
            return false;
        }
        foreach ($m[1] as $match) {
            $url = $match[0];
            $offset = $match[1];
            $after = mb_substr($text, mb_strlen(mb_substr($text, 0, $offset)) + mb_strlen($url), self::LOOKAHEAD);
            if (!preg_match(self::VALID_LABELS_REGEX, $after)) {
                return true;
            }
        }
        return false;
    }
}

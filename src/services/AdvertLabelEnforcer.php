<?php
/**
 * glulando.de — AdvertLabelEnforcer v1.1
 *
 * Garantiert, dass JEDER ausgehende KI-Text mit Promo-/Affiliate-Link das
 * gesetzlich vorgeschriebene Werbe-Label " (Werbung)" direkt hinter dem Link traegt.
 *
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

    /** Gueltige Werbe-Labels (case-insensitive). */
    private const VALID_LABELS_REGEX = '/^\s*\((?:Werbung|Anzeige|Ad|Sponsored|Werbelink)\)/iu';

    /**
     * Haengt " (Werbung)" (oder Sprach-aequivalent) hinter jeden Link, der noch
     * keine Werbe-Kennzeichnung hat. Entfernt zuvor halluzinierte Platzhalter-Links.
     *
     * @param string $text   AI-Output
     * @param string $lang   'de' (default) oder 'en'
     * @return string
     */
    public static function enforce(string $text, string $lang = 'de'): string
    {
        // v1.1: Halluzinierte Platzhalter-/Fake-Links zuerst raus (auch ohne http).
        $text = PostContentSanitizer::clean($text);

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

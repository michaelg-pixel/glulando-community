<?php
/**
 * glulando.de — ScarcityClaimGuard v1.0 (24.07.2026)
 *
 * Deterministischer Backstop gegen falsche Preis-Behauptungen in
 * KI-generierten Verknappungs-Texten (scarcity_text).
 *
 * HINTERGRUND (Vorfall 24.07.2026):
 * Die Kampagnen-KI (CommunityCampaignController) erzeugte fuer einen
 * Kurs mit Preis 97 EUR den Verknappungstext "Nur diese Woche kostenlos!".
 * Das ist eine unwahre Preisangabe und damit ein UWG-Risiko
 * (irrefuehrende geschaeftliche Handlung, § 5 UWG).
 *
 * Prompts allein sind nicht zuverlaessig. Dieser Guard prueft daher
 * DETERMINISTISCH nach jeder KI-Generierung: Behauptet der Text
 * Kostenlosigkeit, obwohl das Produkt Geld kostet, wird er verworfen
 * und durch einen sicheren Standardtext ersetzt.
 *
 * Einsatz: ScarcityClaimGuard::sanitize($text, $price);
 *
 * Rein additiv. Keine DB-Aenderung. Fail-safe: bei Zweifel wird der
 * sichere Fallback-Text genutzt, nie die unsichere KI-Behauptung.
 */

namespace Glulando\Services;

class ScarcityClaimGuard
{
    /** Sicherer Ersatztext, wenn eine Gratis-Behauptung unzulaessig ist. */
    public const SAFE_FALLBACK = 'Nur für kurze Zeit zum Aktionspreis';

    /**
     * Begriffe, die Kostenlosigkeit behaupten.
     * Bewusst als Wortstaemme mit Wortgrenze geprueft, damit z.B.
     * "kostenpflichtig" NICHT faelschlich matcht.
     */
    private const FREE_TERMS = [
        'kostenlos', 'kostenfrei', 'gratis', 'umsonst', 'geschenkt',
        'for free', 'free', 'zero euro', 'null euro', 'ohne kosten',
        'nulltarif', 'geschenk', 'verschenkt', 'gebührenfrei',
    ];

    /**
     * Prueft einen Verknappungstext gegen den tatsaechlichen Preis.
     *
     * @param string     $text  KI-generierter Verknappungstext
     * @param float|null $price Tatsaechlicher Produktpreis (EUR)
     * @return string           Sicherer Text (ggf. ersetzt)
     */
    public static function sanitize(string $text, ?float $price): string
    {
        $text = trim($text);
        if ($text === '') return '';

        // Produkt ist wirklich gratis -> Gratis-Aussage ist zulaessig.
        if ($price === null || $price <= 0.0) return $text;

        return self::claimsFree($text) ? self::SAFE_FALLBACK : $text;
    }

    /**
     * Erkennt, ob ein Text Kostenlosigkeit behauptet.
     * Unicode-sicher, case-insensitiv, mit Wortgrenzen.
     */
    public static function claimsFree(string $text): bool
    {
        $t = mb_strtolower($text, 'UTF-8');

        // Umlaut-Normalisierung, damit "gebuehrenfrei" ebenfalls matcht.
        $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);

        foreach (self::FREE_TERMS as $term) {
            $needle = strtr($term, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
            $pattern = '/(?<![\p{L}])' . preg_quote($needle, '/') . '(?![\p{L}])/u';
            if (preg_match($pattern, $t) === 1) return true;
        }
        return false;
    }

    /**
     * Ermittelt den effektiv gueltigen Preis eines Kurs-Objekts.
     * Beruecksichtigt einen aktiven Aktionspreis (launch_price), sofern
     * dieser noch laeuft. Gibt 0.0 zurueck, wenn der Kurs gratis ist.
     */
    public static function effectivePrice(object $course): float
    {
        $launch = isset($course->launch_price) ? (float)$course->launch_price : 0.0;
        $until  = $course->launch_price_until ?? null;

        if ($launch > 0.0 && $until) {
            $ts = strtotime((string)$until . ' UTC');
            if ($ts !== false && $ts > time()) return $launch;
        }
        if ($launch > 0.0 && !$until) return $launch;

        return isset($course->price) ? (float)$course->price : 0.0;
    }
}

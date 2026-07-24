<?php
/**
 * glulando.de — ScarcityClaimGuard v1.3 (24.07.2026)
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
 * ZWEI EINSATZPUNKTE:
 *  1. Generierung  -> sanitize($text, $price)     [CommunityCampaignController]
 *  2. Publish      -> sanitizeForPost($sp)        [ScheduledPostController]
 * Punkt 2 ist der letzte Halt vor posts.metadata und faengt auch Texte ab,
 * die vor diesem Fix erzeugt oder manuell eingetragen wurden.
 *
 * v1.3: FIX — PRICE_TABLES enthielt webinars + vsls, aber nur `courses` hat
 *       die Spalten price/launch_price/launch_price_until (per
 *       information_schema geprueft). Der Lookup haette dort einen SQL-Fehler
 *       geworfen. Map jetzt auf courses beschraenkt; andere Typen liefern
 *       null -> Text bleibt unveraendert (fail-safe).
 * v1.2: + sanitizeForPost() — Publish-Guard. Loest den Preis selbst ueber
 *       linked_type/linked_id auf, damit auch Alt-Bestand und manuelle
 *       Eintraege beim Veroeffentlichen geprueft werden.
 * v1.1: FIX — Wortstaemme erlauben jetzt bis zu 3 Buchstaben Suffix.
 *       Vorher matchte "kostenlos" nur exakt; die real aufgetretene
 *       Variante "kostenlosen Zugang" rutschte durch. Getrennt in
 *       STEMS (flektierbar) und EXACT (nur exakt, damit "free" nicht
 *       in "freelance"/"freier" faelschlich matcht).
 *
 * Rein additiv. Keine DB-Aenderung. Fail-safe: bei Zweifel wird der
 * sichere Fallback-Text genutzt, nie die unsichere KI-Behauptung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ScarcityClaimGuard
{
    /** Sicherer Ersatztext, wenn eine Gratis-Behauptung unzulaessig ist. */
    public const SAFE_FALLBACK = 'Nur für kurze Zeit zum Aktionspreis';

    /**
     * Wortstaemme, die Kostenlosigkeit behaupten. Bis zu 3 Buchstaben
     * Suffix erlaubt -> deckt Flexionen ab: kostenlos / kostenlose /
     * kostenlosen / kostenlosem. "kostenpflichtig" matcht NICHT
     * (zu langes Suffix).
     */
    private const FREE_STEMS = [
        'kostenlos', 'kostenfrei', 'gratis', 'umsonst',
        'geschenkt', 'geschenk', 'verschenkt',
        'gebührenfrei', 'beitragsfrei', 'nulltarif',
    ];

    /**
     * Begriffe, die NUR exakt matchen duerfen. Ohne Suffix-Toleranz,
     * damit "free" nicht in "freelance" oder "freier" anschlaegt.
     */
    private const FREE_EXACT = [
        'free', 'for free', 'zero euro', 'null euro', 'null eur', 'ohne kosten',
    ];

    /**
     * Tabellen je linked_type, die tatsaechlich Preis-Spalten besitzen.
     * v1.3: NUR courses. webinars und vsls haben keine price-Spalte —
     * ein Lookup dort wuerde einen SQL-Fehler ausloesen.
     */
    private const PRICE_TABLES = [
        'course' => 'courses',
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
     * PUBLISH-GUARD: letzter Halt, bevor der Text nach posts.metadata kopiert
     * wird. Loest den Preis selbst ueber linked_type/linked_id auf.
     *
     * Faengt auch Alt-Bestand und manuell eingetragene Texte ab, die nie
     * durch den Generierungs-Guard gelaufen sind.
     *
     * Fail-safe: laesst sich der Preis nicht ermitteln, bleibt der Text
     * unveraendert (kein Datenverlust bei unbekannten Produkttypen).
     *
     * @param object $sp Zeile aus scheduled_posts
     * @return string    Sicherer Verknappungstext
     */
    public static function sanitizeForPost(object $sp): string
    {
        $text = trim((string)($sp->scarcity_text ?? ''));
        if ($text === '' || !self::claimsFree($text)) return $text;

        $price = self::resolveLinkedPrice($sp);
        if ($price === null) return $text; // Preis unbekannt -> nicht anfassen

        if ($price > 0.0) {
            error_log(sprintf(
                '[ScarcityGuard] scheduled_post #%s: Gratis-Behauptung bei Preis %.2f EUR ersetzt. Original: "%s"',
                (string)($sp->id ?? '?'), $price, $text
            ));
            return self::SAFE_FALLBACK;
        }
        return $text;
    }

    /**
     * Ermittelt den Preis des verknuepften Produkts.
     * @return float|null null = nicht ermittelbar (kein Link / unbek. Typ / Fehler)
     */
    private static function resolveLinkedPrice(object $sp): ?float
    {
        $type = (string)($sp->linked_type ?? '');
        $id   = (int)($sp->linked_id ?? 0);
        if ($type === '' || $id <= 0) return null;

        $table = self::PRICE_TABLES[$type] ?? null;
        if (!$table) return null;

        try {
            $row = Database::getInstance()->queryOne(
                "SELECT price, launch_price, launch_price_until FROM {$table} WHERE id = ? LIMIT 1",
                [$id]
            );
            return $row ? self::effectivePrice($row) : null;
        } catch (\Throwable $e) {
            error_log('[ScarcityGuard] Preis-Lookup fehlgeschlagen: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Erkennt, ob ein Text Kostenlosigkeit behauptet.
     * Unicode-sicher, case-insensitiv, mit Wortgrenzen.
     */
    public static function claimsFree(string $text): bool
    {
        $t = self::normalize($text);
        $L = '[^\W\d_]'; // ein Buchstabe (unicode)

        foreach (self::FREE_STEMS as $stem) {
            $n = self::normalize($stem);
            $p = '/(?<!' . $L . ')' . preg_quote($n, '/') . $L . '{0,3}(?!' . $L . ')/u';
            if (preg_match($p, $t) === 1) return true;
        }
        foreach (self::FREE_EXACT as $term) {
            $n = self::normalize($term);
            $p = '/(?<!' . $L . ')' . preg_quote($n, '/') . '(?!' . $L . ')/u';
            if (preg_match($p, $t) === 1) return true;
        }
        return false;
    }

    /** Kleinschreibung + Umlaut-Normalisierung fuer robustes Matching. */
    private static function normalize(string $s): string
    {
        return strtr(
            mb_strtolower($s, 'UTF-8'),
            ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']
        );
    }

    /**
     * Ermittelt den effektiv gueltigen Preis eines Produkt-Objekts.
     * Beruecksichtigt einen aktiven Aktionspreis (launch_price), sofern
     * dieser noch laeuft. Gibt 0.0 zurueck, wenn das Produkt gratis ist.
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

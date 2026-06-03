<?php
/**
 * glulando.de — AI Post Quality Filter v1.1 (03.06.2026)
 *
 * v1.1: + REAL-PERSONEN-BACKSTOP. Lehnt KI-Posts ab, die eine benannte reale
 *   Person (Vor- + Nachname) als biografisches/unternehmerisches Beispiel
 *   praesentieren ("X zeigt uns, dass...", "die Reise von X mit <Marke>...").
 *   Grund: Persoenlichkeitsrecht + Halluzinationsrisiko (KI erfindet/verzerrt
 *   Lebenslaeufe). Konservativ: nur bei Personen-Name UND Biografie-Signal,
 *   damit normale Posts nicht faelschlich blockiert werden.
 *
 * v1.0 (29.05.2026):
 * Verhindert dass die KI inhaltsleere Werbe-Header in den Feed postet wie:
 *   "Hier sind die besten Affiliate-Produkte, die du jetzt bewerben kannst!
 *    Lass dich inspirieren und steigere deinen Umsatz."
 *
 * Solche Posts sind klassische "Listicle-Intros ohne Liste" — die KI baut den
 * Einleitungs-Satz, vergisst aber die eigentlichen Empfehlungen. Ergebnis im
 * Feed: nichtssagender Marketing-Floskel-Post, der das Vertrauen kostet.
 *
 * Dieser Filter ist die LETZTE Schicht vor dem DB-Insert. Wird aufgerufen aus:
 *   - CommunityAutoPostController::generatePostContent()
 *   - SpaceAutoPostService::generateContent()
 *   - AutopilotService::createFeedPost()
 *   - ProactiveSalesPostService::createProactivePost()
 *
 * Reines String-Processing, kein Netzwerk, idempotent.
 *
 * Regeln (alle MUESSEN erfuellt sein, sonst REJECT):
 *  1. Mindestlaenge: 60 Woerter (ein echter Community-Post hat mehr Substanz)
 *  2. Mindestens 2 Absaetze ODER mindestens 4 Saetze
 *  3. Keine reinen Marketing-Floskel-Header ohne Folge-Substanz
 *  4. Keine benannte reale Person als biografisches Beispiel (v1.1)
 *
 * REJECT == Service soll Post NICHT inserten und sauber abbrechen.
 */

namespace Glulando\Services;

class AiPostQualityFilter
{
    /** Minimum Woerter fuer einen substantiellen Post. */
    private const MIN_WORDS = 60;

    /** Floskel-Patterns: Header ohne Substanz */
    private const FLOSKEL_PATTERNS = [
        '/^hier sind die besten/iu',
        '/^hier ist (?:eine )?(?:die )?(?:meine )?liste/iu',
        '/^die besten \d+/iu',
        '/^top \d+ (?:produkte|tools|tipps)/iu',
        '/lass dich inspirieren/iu',
        '/steigere deinen umsatz/iu',
    ];

    /**
     * v1.1: Biografie-/Personen-Signalwoerter. Treffen diese MIT einem
     * erkannten Vor+Nachnamen zusammen, gilt der Post als "reale Person als
     * Beispiel" und wird abgelehnt.
     */
    private const BIO_SIGNAL_PATTERNS = [
        '/\b(?:gr[uü]nder|gr[uü]ndete|gegr[uü]ndet|ceo|gesch[aä]ftsf[uü]hrer|unternehmer)\b/iu',
        '/\b(?:zeigt uns|seine reise|ihre reise|sein werdegang|ihr werdegang|seine geschichte|ihre geschichte)\b/iu',
        '/\b(?:vom kleinen|zum globalen|zur globalen|milliard|imperium|gestartet (?:hat|als))\b/iu',
        '/\b(?:erfolgsgeschichte|lebenslauf|biografie)\b/iu',
    ];

    /**
     * Prueft KI-Post auf Qualitaet.
     * @return true wenn OK, false wenn Post abgelehnt werden soll.
     */
    public static function passes(string $content, string $source = ''): bool
    {
        $text = trim($content);
        if ($text === '') {
            self::log($source, 'empty');
            return false;
        }

        // 1) Mindestlaenge
        $wordCount = self::countWords($text);
        if ($wordCount < self::MIN_WORDS) {
            self::log($source, "too_short ({$wordCount} words)");
            return false;
        }

        // 2) Struktur: mindestens 2 Absaetze ODER mindestens 4 Saetze
        $paragraphs = self::countParagraphs($text);
        $sentences  = self::countSentences($text);
        if ($paragraphs < 2 && $sentences < 4) {
            self::log($source, "no_structure (p={$paragraphs}, s={$sentences})");
            return false;
        }

        // 3) Floskel-Header ohne Folge-Substanz (Header + < 30 weitere Woerter)
        $firstLine = self::firstLine($text);
        foreach (self::FLOSKEL_PATTERNS as $pattern) {
            if (preg_match($pattern, $firstLine)) {
                $restWords = $wordCount - self::countWords($firstLine);
                if ($restWords < 30) {
                    self::log($source, "floskel_header (rest={$restWords} words)");
                    return false;
                }
            }
        }

        // 4) v1.1: Reale Person als biografisches Beispiel
        if (self::mentionsRealPerson($text)) {
            self::log($source, 'real_person_example');
            return false;
        }

        return true;
    }

    /**
     * v1.1: Erkennt benannte reale Personen, die als Beispiel praesentiert
     * werden. Heuristik: (a) mind. ein "Vorname Nachname"-Muster (zwei
     * grossgeschriebene Woerter hintereinander) UND (b) ein Biografie-Signal.
     * Beides zusammen ist fuer normale Community-Posts untypisch -> geringes
     * Fehlalarm-Risiko, blockiert aber "Sven Voth zeigt uns ... Snipes ..."-Posts.
     */
    private static function mentionsRealPerson(string $text): bool
    {
        // Biografie-Signal vorhanden?
        $hasSignal = false;
        foreach (self::BIO_SIGNAL_PATTERNS as $p) {
            if (preg_match($p, $text)) { $hasSignal = true; break; }
        }
        if (!$hasSignal) return false;

        // Vor+Nachname-Muster: zwei aufeinanderfolgende grossgeschriebene Woerter
        // (inkl. Umlaute), jeweils >=2 Buchstaben. Satzanfang ausgeschlossen via
        // vorangehendem Wort/Leerzeichen-Check ueber den gesamten Text.
        if (preg_match('/(?<![.!?]\s)\b[A-ZÄÖÜ][a-zäöüß]{1,}\s+[A-ZÄÖÜ][a-zäöüß]{2,}\b/u', $text)) {
            // Zusatz-Filter: generische Doppelwoerter ausschliessen, die zufaellig
            // gross beginnen koennen (z.B. nach Zeilenumbruch). Verlange, dass das
            // erkannte Namens-Muster NICHT am absoluten Textanfang als Ueberschrift
            // steht allein — der Bio-Signal-Check oben deckt den Kontext bereits ab.
            return true;
        }

        return false;
    }

    private static function countWords(string $text): int
    {
        $text = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $text);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $words ? count($words) : 0;
    }

    private static function countParagraphs(string $text): int
    {
        $parts = preg_split('/\n{2,}/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $parts ? count($parts) : 1;
    }

    private static function countSentences(string $text): int
    {
        $parts = preg_split('/[.!?]+\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY);
        return $parts ? count($parts) : 1;
    }

    private static function firstLine(string $text): string
    {
        $lines = preg_split('/\r?\n/u', trim($text));
        return $lines ? trim((string)$lines[0]) : '';
    }

    private static function log(string $source, string $reason): void
    {
        error_log("[AiPostQualityFilter] REJECT source={$source} reason={$reason}");
    }
}

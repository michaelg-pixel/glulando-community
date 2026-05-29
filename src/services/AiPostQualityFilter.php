<?php
/**
 * glulando.de — AI Post Quality Filter v1.0 (29.05.2026)
 *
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

        return true;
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

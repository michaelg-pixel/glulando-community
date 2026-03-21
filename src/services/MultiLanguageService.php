<?php
/**
 * glulando.de — Multi Language Service v1.0
 * Auto-Detect der Member-Sprache.
 * Coach-Content wird on-the-fly uebersetzt, Stil bleibt erhalten.
 *
 * Funktionsweise:
 *   1. Sprache des Members wird pro Nachricht erkannt (kein Speichern noetig)
 *   2. Wenn nicht Primaersprache: Hinweis im System-Prompt
 *   3. KI antwortet automatisch in der Member-Sprache
 *   4. RAG-Chunks bleiben in Originalsprache (KI uebersetzt intern)
 *
 * Unterstuetzte Sprachen: DE, EN, ES, FR, TR, PT + alles was die KI kann
 */

namespace Glulando\Services;

class MultiLanguageService
{
    /** Haeufige Woerter pro Sprache fuer schnelle Erkennung */
    private const LANG_MARKERS = [
        'en' => ['the','is','are','you','have','can','what','how','this','that','with','for','not','but','from','was','will','your','they','been'],
        'de' => ['der','die','das','ist','und','ich','ein','nicht','mit','auf','den','von','zu','hat','wie','kann','auch','noch','bin','aber'],
        'es' => ['el','la','los','las','que','de','en','un','por','con','no','una','su','para','es','al','lo','del','se','como'],
        'fr' => ['le','la','les','de','un','une','est','et','en','du','des','que','pas','pour','qui','dans','ce','il','sur','avec'],
        'tr' => ['bir','ve','bu','da','ne','var','ben','sen','ile','ama','mi','bu','gibi','icin','beni','bana','onun','daha','cok'],
        'pt' => ['que','de','um','para','com','uma','por','mais','como','mas','foi','dos','tem','ser','seu','sua','ele','isso','quando'],
    ];

    private const LANG_LABELS = [
        'de' => 'Deutsch', 'en' => 'Englisch', 'es' => 'Spanisch',
        'fr' => 'Franzoesisch', 'tr' => 'Tuerkisch', 'pt' => 'Portugiesisch',
    ];

    /**
     * Sprache einer Nachricht erkennen.
     * Returnt ISO-Code (de, en, es, ...) oder 'de' als Fallback.
     */
    public static function detect(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $words = preg_split('/[\s,.!?;:]+/', $lower);
        $words = array_filter($words, fn($w) => mb_strlen($w) > 1);

        if (count($words) < 3) return 'de'; // Zu kurz fuer Erkennung

        $scores = [];
        foreach (self::LANG_MARKERS as $lang => $markers) {
            $hits = 0;
            foreach ($words as $word) {
                if (in_array($word, $markers)) $hits++;
            }
            $scores[$lang] = $hits / count($words);
        }

        arsort($scores);
        $topLang = array_key_first($scores);
        $topScore = $scores[$topLang];

        // Mindestens 15% der Woerter muessen matchen
        return $topScore >= 0.15 ? $topLang : 'de';
    }

    /**
     * Prompt-Erweiterung wenn Member nicht in Primaersprache schreibt.
     * Returnt leer wenn gleiche Sprache.
     */
    public static function getPromptHint(string $memberLang, string $primaryLang = 'de'): string
    {
        if ($memberLang === $primaryLang) return '';

        $langLabel = self::LANG_LABELS[$memberLang] ?? $memberLang;
        return "SPRACHE: Der Member schreibt auf {$langLabel}.\n"
            . "Antworte auf {$langLabel}. Behalte deinen Coach-Stil und Persoenlichkeit bei.\n"
            . "Uebersetze keine Fachbegriffe die im Original besser verstaendlich sind.\n"
            . "RAG-Wissen ist auf {$primaryLang} — uebersetze die Inhalte fliessend.";
    }

    /**
     * Pruefen ob Multi-Language fuer eine WebApp aktiviert ist.
     */
    public static function isEnabled(int $wid): bool
    {
        // Vorerst: immer aktiv (spaeter: aus webapp_settings)
        return true;
    }
}

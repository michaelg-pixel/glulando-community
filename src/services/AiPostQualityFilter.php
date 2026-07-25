<?php
/**
 * glulando.de — AI Post Quality Filter v1.4
 *
 * v1.4 (25.07.2026): + REGEL 6 — MedicalClaimGuard. Lehnt KI-Posts ab, die
 *   einen Laborwert-Begriff (HbA1c, Blutzucker, Blutdruck, Cholesterin ...)
 *   zusammen mit einer Zahl/Einheit UND einer Deutung ("gilt als normal",
 *   "weist auf ... hin") nennen. Hintergrund: Post #3552 behauptete
 *   "HBA1C 6,3 gilt offiziell als normal" — fachlich falsch (5,7–6,4 % =
 *   Praediabetes). Quelle war ein Arzt-Interview-Transkript, in dem 6,3 nur
 *   als "unter der Diabetes-Grenze 6,5" vorkam; die KI hat das falsch
 *   verdichtet. Gesundheits-Falschaussage = HWG/UWG-Risiko, nicht nur
 *   Qualitaetsproblem. Logik ausgelagert nach MedicalClaimGuard.
 *
 * v1.3 (24.07.2026): + optionaler Parameter $skipPersonCheck. Grund: Der
 *   Real-Personen-Backstop (v1.1) blockierte JEDEN Tagesrezept-Post des
 *   DailyRecipePostService. Ursache: Rezept-Texte treffen beide Bedingungen
 *   zufaellig — Gerichtnamen/Zutaten wie "Griechischer Joghurt" oder
 *   "Roter Linsensalat" matchen das Vor+Nachname-Muster, und Koch-Vokabular
 *   ("gestartet als", "ihre Geschichte") triggert die BIO_SIGNAL_PATTERNS.
 *   Ergebnis: 0 Rezept-Posts seit Feature-Launch (19.07.2026).
 *   Der Filter selbst bleibt UNVERAENDERT streng — nur Aufrufer, die
 *   nachweislich keine Personen-Biografien erzeugen (Rezepte), duerfen
 *   Regel 4 gezielt ueberspringen. Alle anderen Pfade (AutoPost, Spaces,
 *   Autopilot, Sales) sind nicht betroffen: Default = false.
 *   Rueckwaertskompatibel — Signatur nur additiv erweitert.
 *
 * v1.2: + PHANTOM-ASSET-BACKSTOP. Lehnt KI-Posts ab, die ein Asset (Checkliste,
 *   Vorlage, Template, Skript, PDF, Leitfaden, Guide, Bewertungsbogen, Workbook,
 *   Spickzettel, E-Book ...) in Anfuehrungszeichen NENNEN/EMPFEHLEN, aber WEDER
 *   einen echten Link enthalten NOCH einen real existierenden Asset-Titel treffen.
 *   Hintergrund: Trotz AntiHallucinationGuard (nur Prompt-Regel) nannte die KI
 *   erfundene Assets wie "Affiliate-Produkt-Auswahl-Checkliste (mit Bewertungs-
 *   bogen)" ganz ohne Link -> Member liest ein Versprechen, kann es nicht abrufen.
 *   Deterministischer Backstop in der letzten Schicht vor dem Insert; greift fuer
 *   ALLE Aufrufer von passes(). Mit $webappId: Abgleich gegen echte pdf_resources/
 *   courses-Titel (AntiHallucinationGuard::loadResources, gecacht). Ohne $webappId:
 *   konservativer Modus (blockt nur, wenn KEIN Link UND eine klare Empfehlungs-
 *   Phrase vorliegt). Rueckwaertskompatibel: Signatur um optionalen Parameter
 *   erweitert.
 *
 * v1.1 (03.06.2026): + REAL-PERSONEN-BACKSTOP. Lehnt KI-Posts ab, die eine
 *   benannte reale Person (Vor- + Nachname) als biografisches/unternehmerisches
 *   Beispiel praesentieren ("X zeigt uns, dass...", "die Reise von X mit <Marke>...").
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
 *   - DailyRecipePostService::generateRecipe()   (v1.3, mit $skipPersonCheck)
 *
 * Reines String-Processing (+ optionaler gecachter DB-Lookup), idempotent.
 *
 * Regeln (alle MUESSEN erfuellt sein, sonst REJECT):
 *  1. Mindestlaenge: 60 Woerter (ein echter Community-Post hat mehr Substanz)
 *  2. Mindestens 2 Absaetze ODER mindestens 4 Saetze
 *  3. Keine reinen Marketing-Floskel-Header ohne Folge-Substanz
 *  4. Keine benannte reale Person als biografisches Beispiel (v1.1)
 *     — ueberspringbar via $skipPersonCheck (v1.3)
 *  5. Kein erfundenes Asset ohne Link/ohne echtes Pendant (v1.2)
 *  6. Keine gedeutete Laborwert-Aussage (v1.4, MedicalClaimGuard)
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
     * v1.2: Asset-Begriffe, die ein abrufbares Material versprechen. Wird einer
     * davon in Anfuehrungszeichen genannt (= konkreter Titel) und gibt es weder
     * einen Link noch ein echtes Pendant, ist es ein Phantom-Asset.
     */
    private const ASSET_NOUNS = [
        'checkliste', 'check-liste', 'vorlage', 'template', 'skript', 'script',
        'pdf', 'leitfaden', 'guide', 'anleitung', 'bewertungsbogen', 'workbook',
        'arbeitsbuch', 'spickzettel', 'cheat-sheet', 'cheatsheet', 'e-book',
        'ebook', 'whitepaper', 'fragebogen', 'formular', 'tabelle', 'spreadsheet',
        'mini-guide', 'mini-kurs', 'masterclass', 'blueprint', 'roadmap', 'planer',
        'kalkulator', 'rechner', 'swipe-file', 'mustervorlage',
    ];

    /**
     * v1.2: Empfehlungs-/Versprechen-Phrasen. Im konservativen Modus (ohne
     * $webappId) wird nur geblockt, wenn KEIN Link UND eine solche Phrase
     * ZUSAMMEN mit einem Asset-Begriff auftritt.
     */
    private const PROMISE_PATTERNS = [
        '/\b(?:lade(?:n)?|hol(?:e)? dir|sichere dir|hier(?:mit)?|empfehle|nutze|verwende|findest du|bekommst du|gibt(?:s)? (?:dir|euch)?)\b/iu',
        '/\b(?:download|herunterladen|kostenlos(?:e|en)?|gratis|bonus(?:material)?)\b/iu',
    ];

    /**
     * Prueft KI-Post auf Qualitaet.
     *
     * @param string   $content         Generierter Post-Text
     * @param string   $source          Quelle (nur fuer Logging)
     * @param int|null $webappId        Wenn gesetzt: Phantom-Asset-Check gleicht
     *                                  gegen echte Resource-/Kurs-Titel ab.
     * @param bool     $skipPersonCheck v1.3: Regel 4 (Real-Personen-Backstop)
     *                                  ueberspringen. NUR fuer Aufrufer setzen,
     *                                  deren Content bauartbedingt keine
     *                                  Personen-Biografien enthaelt (Rezepte).
     * @return bool true wenn OK, false wenn Post abgelehnt werden soll.
     */
    public static function passes(
        string $content,
        string $source = '',
        ?int $webappId = null,
        bool $skipPersonCheck = false
    ): bool {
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
        //    v1.3: ueberspringbar fuer Aufrufer ohne Biografie-Risiko.
        if (!$skipPersonCheck && self::mentionsRealPerson($text)) {
            self::log($source, 'real_person_example');
            return false;
        }

        // 5) v1.2: Phantom-Asset (erfundene Checkliste/Vorlage o.ae. ohne Link)
        if (self::mentionsPhantomAsset($text, $webappId)) {
            self::log($source, 'phantom_asset');
            return false;
        }

        // 6) v1.4: Gedeutete Laborwert-Aussage (HWG/UWG-Risiko).
        if (MedicalClaimGuard::hasRiskyClaim($text)) {
            self::log($source, 'medical_claim');
            return false;
        }

        return true;
    }

    /**
     * v1.2: Erkennt ein in Anfuehrungszeichen genanntes Asset (Checkliste,
     * Vorlage, Template, PDF ...), das WEDER verlinkt ist NOCH einem echten
     * Asset-Titel entspricht.
     *
     * Vorgehen:
     *  - Wenn der Text einen echten Link (http) enthaelt -> NICHT blocken
     *    (Linkziel/Label uebernehmen AdvertLabelEnforcer & Linkify).
     *  - Quotierte Phrasen extrahieren (gerade + deutsche Anfuehrungszeichen).
     *  - Enthaelt eine quotierte Phrase einen Asset-Begriff?
     *      * Mit $webappId: Treffer nur dann Phantom, wenn KEIN echter Resource-/
     *        Kurs-Titel die Phrase (oder umgekehrt) enthaelt.
     *      * Ohne $webappId: Treffer nur dann Phantom, wenn zusaetzlich eine
     *        Empfehlungs-/Versprechen-Phrase im Text steht (konservativ).
     */
    private static function mentionsPhantomAsset(string $text, ?int $webappId): bool
    {
        // Hat der Post einen echten Link? Dann ist das Asset abrufbar -> OK.
        if (mb_stripos($text, 'http') !== false) return false;

        // Quotierte Phrasen einsammeln (gerade, deutsche und einfache Quotes).
        $quoted = self::extractQuotedPhrases($text);
        if (empty($quoted)) return false;

        // Welche quotierten Phrasen sehen nach einem Asset-Titel aus?
        $assetPhrases = [];
        foreach ($quoted as $phrase) {
            $p = mb_strtolower($phrase);
            foreach (self::ASSET_NOUNS as $noun) {
                if (mb_strpos($p, $noun) !== false) {
                    $assetPhrases[] = $phrase;
                    break;
                }
            }
        }
        if (empty($assetPhrases)) return false;

        // Mit Kontext: gegen echte Titel abgleichen.
        if ($webappId !== null && $webappId > 0) {
            $realTitles = self::loadRealTitles($webappId);
            foreach ($assetPhrases as $phrase) {
                if (!self::matchesRealTitle($phrase, $realTitles)) {
                    return true; // erfundenes Asset, kein echtes Pendant, kein Link
                }
            }
            return false;
        }

        // Konservativer Modus (ohne $webappId): nur blocken, wenn auch eine
        // Versprechen-/Empfehlungs-Phrase vorkommt.
        foreach (self::PROMISE_PATTERNS as $pat) {
            if (preg_match($pat, $text)) return true;
        }
        return false;
    }

    /**
     * Laedt echte Asset-Titel (Resources + Kurse) der Community zum Abgleich.
     * Fehlertolerant: bei Problemen leeres Array (dann gilt jedes Asset als
     * Phantom — das ist die sichere Richtung).
     */
    private static function loadRealTitles(int $webappId): array
    {
        try {
            $res = AntiHallucinationGuard::loadResources($webappId);
        } catch (\Throwable $e) {
            error_log('[AiPostQualityFilter] loadRealTitles err: ' . $e->getMessage());
            return [];
        }
        $titles = [];
        foreach (($res['pdfs'] ?? []) as $p) {
            $t = trim((string)($p->title ?? ''));
            if ($t !== '') $titles[] = mb_strtolower($t);
        }
        foreach (($res['courses'] ?? []) as $c) {
            $t = trim((string)($c->title ?? ''));
            if ($t !== '') $titles[] = mb_strtolower($t);
        }
        return $titles;
    }

    /**
     * Prueft, ob eine quotierte Phrase einem echten Titel entspricht
     * (eine im anderen enthalten, normalisiert). Tolerant gegen Zusaetze
     * wie "(mit Bewertungsbogen)".
     */
    private static function matchesRealTitle(string $phrase, array $realTitles): bool
    {
        if (empty($realTitles)) return false;
        $needle = self::normalizeTitle($phrase);
        if ($needle === '') return false;
        foreach ($realTitles as $title) {
            $hay = self::normalizeTitle($title);
            if ($hay === '') continue;
            if ($hay === $needle) return true;
            // Eine Richtung Substring der anderen (>= 8 Zeichen, vermeidet Zufall).
            if (mb_strlen($needle) >= 8 && mb_strpos($hay, $needle) !== false) return true;
            if (mb_strlen($hay) >= 8 && mb_strpos($needle, $hay) !== false) return true;
        }
        return false;
    }

    private static function normalizeTitle(string $s): string
    {
        $s = mb_strtolower(trim($s));
        // Klammer-Zusaetze entfernen: "(mit Bewertungsbogen)"
        $s = preg_replace('/\([^)]*\)/u', ' ', $s);
        // Nur Buchstaben/Zahlen/Spaces behalten
        $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s);
        return trim((string)$s);
    }

    /**
     * Extrahiert quotierte Phrasen. Unterstuetzt gerade, deutsche und einfache
     * Anfuehrungszeichen.
     */
    private static function extractQuotedPhrases(string $text): array
    {
        $out = [];
        $patterns = [
            '/"([^"\r\n]{3,120})"/u',
            '/\x{201E}([^\x{201C}\x{201D}\r\n]{3,120})[\x{201C}\x{201D}]/u',
            '/\x{201C}([^\x{201D}\r\n]{3,120})\x{201D}/u',
            "/'([^'\r\n]{3,120})'/u",
        ];
        foreach ($patterns as $pat) {
            if (preg_match_all($pat, $text, $m)) {
                foreach ($m[1] as $hit) {
                    $h = trim($hit);
                    if ($h !== '') $out[] = $h;
                }
            }
        }
        return $out;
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
        // (inkl. Umlaute), jeweils >=2 Buchstaben.
        if (preg_match('/(?<![.!?]\s)\b[A-ZÄÖÜ][a-zäöüß]{1,}\s+[A-ZÄÖÜ][a-zäöüß]{2,}\b/u', $text)) {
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

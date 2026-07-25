<?php
/**
 * glulando.de — MedicalClaimGuard v1.0 (25.07.2026)
 *
 * Deterministischer Backstop gegen medizinische WERTAUSSAGEN in KI-Posts.
 *
 * HINTERGRUND (Vorfall 25.07.2026, Post #3552):
 * Der Autopilot erzeugte aus einem Arzt-Interview-Transkript (RAG-Chunk,
 * knowledge_sources #57) den Satz:
 *   "Ein Wert von 6,3 kann auf eine beginnende Insulinresistenz hinweisen,
 *    auch wenn er offiziell als 'normal' gilt."
 * Die Quelle sagte lediglich, dass 6,3 UNTER der Diabetes-Grenze (6,5) liegt.
 * Die KI hat "unterhalb der Diagnosegrenze" zu "gilt offiziell als normal"
 * verdichtet — fachlich falsch (5,7–6,4 % = Praediabetes) und als
 * Gesundheitsaussage in einer Abnehm-Community ein HWG/UWG-Risiko.
 *
 * Prompts allein sind nicht zuverlaessig, besonders bei umgangssprachlichen
 * Transkript-Chunks ohne Referenzbereiche. Dieser Guard prueft daher
 * DETERMINISTISCH: Wird ein Laborwert-Begriff zusammen mit einer Zahl/Einheit
 * UND einer Deutung ("normal", "gilt als", "weist auf ... hin") genannt,
 * gilt der Post als riskant und wird verworfen.
 *
 * Fenster-Logik: geprueft wird ueber jeweils ZWEI aufeinanderfolgende Saetze,
 * weil die KI Begriff und Deutung typischerweise auf zwei Saetze verteilt
 * (Satz 1: "deinen HBA1C-Wert", Satz 2: "Ein Wert von 6,3 ... normal").
 *
 * Bewusst KONSERVATIV: Alle drei Bedingungen muessen im selben Fenster
 * erfuellt sein. Reine Alltagstipps ohne Zahlen ("halte deinen Blutzucker
 * stabil") und Rezepte mit Mengenangaben bleiben unangetastet.
 *
 * Aufgerufen von:
 *   - AiPostQualityFilter::passes()  (Regel 6) — letzte Schicht vor INSERT,
 *     deckt AutoPost, Spaces, Autopilot, Sales und Rezepte ab.
 *
 * Rein additiv. Keine DB-Aenderung. Reines String-Processing, idempotent.
 */

namespace Glulando\Services;

class MedicalClaimGuard
{
    /**
     * Begriffe, die einen mess-/laborbaren Gesundheitswert bezeichnen.
     * Nur wenn einer davon vorkommt, wird ueberhaupt weiter geprueft.
     */
    private const LAB_TERMS = [
        'hba1c', 'hb a1c', 'langzeitzucker', 'blutzucker', 'nuechternzucker',
        'blutdruck', 'cholesterin', 'ldl', 'hdl', 'triglyzeride', 'triglyceride',
        'tsh', 'crp', 'ferritin', 'insulinwert', 'nuechterninsulin', 'homa',
        'harnsaeure', 'vitamin d', 'laborwert', 'blutwert', 'messwert',
        'leberwert', 'nierenwert', 'schilddruesenwert',
    ];

    /** Medizinische Masseinheiten. Zaehlen wie eine Zahl als Wert-Signal. */
    private const UNITS = [
        'mg/dl', 'mmol/l', 'mmhg', 'ng/ml', 'ug/l', 'mu/l', 'umol/l', 'iu/ml',
    ];

    /**
     * Deutungs-/Diagnose-Marker. Erst die Kombination aus Laborbegriff,
     * Zahl/Einheit UND einem dieser Marker macht die Aussage riskant.
     * Bewusst OHNE Allerweltsworte wie "gesund" oder "gut".
     */
    private const CLAIM_MARKERS = [
        'normal', 'unbedenklich', 'grenzwert', 'richtwert', 'referenzbereich',
        'im gruenen bereich', 'zu hoch', 'zu niedrig', 'erhoeht', 'weist auf',
        'hinweisen', 'deutet auf', 'anzeichen fuer', 'diagnose', 'praediabetes',
        'diabetes', 'insulinresistenz', 'risikobereich', 'gilt als', 'bedeutet',
        'krankhaft', 'auffaellig', 'alarmierend',
    ];

    /** Zahl mit bis zu 3 Stellen und optionaler Dezimalstelle (z.B. 6,3 / 120). */
    private const NUMBER_PATTERN = '/(?<!\d)\d{1,3}(?:[.,]\d{1,2})?(?!\d)/u';

    /**
     * Prueft, ob ein Text einen Laborwert nennt UND deutet.
     *
     * @param string $text KI-generierter Post-Text
     * @return bool true = riskante Wertaussage -> Post verwerfen
     */
    public static function hasRiskyClaim(string $text): bool
    {
        $t = self::normalize(trim($text));
        if ($t === '') return false;

        // Schnell-Exit: ohne Laborbegriff kann keine Wertaussage vorliegen.
        if (!self::containsAny($t, self::LAB_TERMS)) return false;

        $sentences = preg_split('/(?<=[.!?])\s+/u', $t, -1, PREG_SPLIT_NO_EMPTY);
        if (!$sentences) $sentences = [$t];

        $count = count($sentences);
        for ($i = 0; $i < $count; $i++) {
            // Fenster aus zwei aufeinanderfolgenden Saetzen.
            $window = $sentences[$i] . ' ' . ($sentences[$i + 1] ?? '');

            if (!self::containsAny($window, self::LAB_TERMS)) continue;

            $hasValue = (bool) preg_match(self::NUMBER_PATTERN, $window)
                     || self::containsAny($window, self::UNITS);
            if (!$hasValue) continue;

            if (self::containsAny($window, self::CLAIM_MARKERS)) {
                error_log('[MedicalClaimGuard] risky claim: '
                    . mb_substr(trim($window), 0, 120));
                return true;
            }
        }
        return false;
    }

    /**
     * Prueft, ob einer der Suchbegriffe im (bereits normalisierten) Text
     * vorkommt. Die Nadeln werden ebenfalls normalisiert, damit Umlaute
     * in den Konstanten-Listen zuverlaessig treffen.
     */
    private static function containsAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            $n = self::normalize($needle);
            if ($n !== '' && mb_strpos($haystack, $n) !== false) return true;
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
}

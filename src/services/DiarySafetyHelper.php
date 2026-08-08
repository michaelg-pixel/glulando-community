<?php
/**
 * DiarySafetyHelper v2.0 (08.08.2026)
 * Zentrale Sicherheits-Guardrails fuer das Tagebuch.
 *
 * v2.0: MODE-Umschaltung. Das Tagebuch wird in zwei Nischen genutzt:
 *       - 'weight' (Default, unveraendertes Verhalten der v1.1)
 *       - 'money'  (Online-Geld-verdienen: Umsatz statt Gewicht)
 *       Im Money-Mode greifen die Abnehm-Regeln NICHT (BMI, Tempo, Hunger-
 *       Muster waeren dort sinnlos bzw. wuerden Feiern faelschlich sperren:
 *       ein Umsatzrueckgang haette wie "zu schneller Gewichtsverlust"
 *       gewirkt). Stattdessen greift ein Guardrail gegen Einkommens-
 *       versprechen (UWG-konform) plus eine Erschoepfungs-Erkennung.
 *       Der Mode wird pro Request ueber setMode() gesetzt (DiaryController
 *       liest ihn aus der Widget-Config) und ist fail-safe: ohne Aufruf
 *       verhaelt sich die Klasse exakt wie v1.1.
 *
 * v1.1: Tempo-Pruefung erst ab 14 Tagen Zeitraum.
 *
 * Grundsatz: NIE blockieren, nur die Belohnung aussetzen.
 * Alle Methoden sind statisch und fail-safe.
 */
namespace Glulando\Services;

class DiarySafetyHelper
{
    public const MODE_WEIGHT = 'weight';
    public const MODE_MONEY  = 'money';

    /** Aktiver Modus fuer diesen Request. Default = Abnehm-Nische (v1.1). */
    private static string $mode = self::MODE_WEIGHT;

    /** Untergrenze BMI fuer ein zulaessiges Zielgewicht (WHO-Normalgewicht). */
    private const BMI_MIN = 18.5;

    /** Fallback ohne Groesse: Ziel darf max. 22 % unter dem Startgewicht liegen. */
    private const MIN_TARGET_RATIO = 0.78;

    /** Plausible Koerpergroesse in cm. */
    private const H_MIN = 120;
    private const H_MAX = 250;

    /** Max. gesunder Gewichtsverlust in % des Koerpergewichts pro Woche. */
    private const MAX_PCT_PER_WEEK = 1.0;

    /** Mindest-Zeitraum in Tagen, bevor das Tempo ueberhaupt bewertet wird. */
    private const MIN_PACE_DAYS = 14;

    /** Ab wie vielen Tagen mit sehr niedriger Energie ein Hinweis greift. */
    private const LOW_ENERGY_DAYS = 5;

    /**
     * Setzt den Modus fuer diesen Request. Unbekannte Werte -> 'weight'.
     */
    public static function setMode(?string $mode): void
    {
        self::$mode = ($mode === self::MODE_MONEY) ? self::MODE_MONEY : self::MODE_WEIGHT;
    }

    public static function mode(): string
    {
        return self::$mode;
    }

    public static function isMoney(): bool
    {
        return self::$mode === self::MODE_MONEY;
    }

    /**
     * Sicherheitsregeln fuer alle Tagebuch-KI-Prompts (Abnehm-Nische).
     */
    public const GUARDRAIL = "\n\nSICHERHEITSREGELN (immer einhalten, ohne Ausnahme):\n"
        . "- Nenne niemals Kalorien-, Makro- oder Mengenangaben, keine Zielgewichte und keine Abnehm-Geschwindigkeiten.\n"
        . "- Bewerte Essverhalten nie als 'gut' oder 'schlecht' und vergib keine Note, Punktzahl oder Prozentbewertung.\n"
        . "- Lobe NIEMALS wenig Essen, ausgelassene Mahlzeiten, Hungern oder schnellen Gewichtsverlust. "
        . "Deuten die Daten darauf hin (starker Hunger bei niedriger Energie, stark fallendes Gewicht, kaum Mahlzeiten), "
        . "reagiere ruhig und fuersorglich: frage nach dem Befinden und betone ausreichendes Essen, Schlaf und Erholung.\n"
        . "- Beziehe dich auf Energie, Schlaf, Stimmung und erkennbare Muster - niemals auf Aussehen, Figur oder Koerper.\n"
        . "- Keine medizinischen Diagnosen, keine Therapie-, Medikamenten- oder Nahrungsergaenzungsempfehlungen.\n"
        . "- Bei Hinweisen auf eine Essstoerung nicht diagnostizieren, aber einfuehlsam anregen, "
        . "mit einer Aerztin, einem Arzt oder einer Beratungsstelle zu sprechen.";

    /**
     * Sicherheitsregeln fuer die Online-Business-Nische. Schuetzt vor
     * unzulaessigen Einkommensversprechen (UWG) und vor Beratung, die einer
     * Erlaubnis beduerfte (Anlage-, Steuer-, Rechtsberatung).
     */
    public const GUARDRAIL_MONEY = "\n\nSICHERHEITSREGELN (immer einhalten, ohne Ausnahme):\n"
        . "- Gib niemals Einkommensversprechen, Garantien oder Prognosen ab. Keine Aussagen wie "
        . "'damit verdienst du X Euro' oder 'in Y Wochen bist du bei Z Euro'. Ergebnisse sind individuell.\n"
        . "- Keine Anlage-, Steuer- oder Rechtsberatung. Bei solchen Fragen freundlich an Steuerberatung "
        . "oder Rechtsberatung verweisen.\n"
        . "- Empfiehl niemals, Schulden aufzunehmen, Ersparnisse zu riskieren oder einen sicheren Job "
        . "vorschnell zu kuendigen.\n"
        . "- Vergleiche das Mitglied nie mit anderen Mitgliedern und erzeuge keinen Druck. "
        . "Wuerdige Umsetzung und Dranbleiben, nicht die Hoehe des Umsatzes.\n"
        . "- 0 Euro Umsatz ist am Anfang normal: bewerte das nie als Misserfolg, sondern richte den Blick "
        . "auf die naechste konkrete Handlung.\n"
        . "- Deuten die Daten auf Ueberlastung hin (sehr viele Fokus-Stunden bei niedriger Energie), "
        . "reagiere fuersorglich und betone Pausen und Schlaf.\n"
        . "- Keine konkreten Produkt-, Anbieter- oder Kaufempfehlungen ausserhalb der Community.";

    /**
     * Haengt die passenden Sicherheitsregeln an einen System-Prompt an.
     * Ohne expliziten Mode gilt der per setMode() gesetzte Request-Modus.
     */
    public static function withGuardrail(string $systemPrompt, ?string $mode = null): string
    {
        $m = ($mode === null) ? self::$mode : (($mode === self::MODE_MONEY) ? self::MODE_MONEY : self::MODE_WEIGHT);
        return $systemPrompt . ($m === self::MODE_MONEY ? self::GUARDRAIL_MONEY : self::GUARDRAIL);
    }

    /**
     * Prueft die Plausibilitaet eines Zielgewichts.
     * Im Money-Mode entfaellt die Pruefung (ein Umsatzziel ist nie "unsicher").
     *
     * @return array{safe:bool, reason:?string, bmi:?float}
     */
    public static function targetCheck(?float $start, ?float $target, ?int $heightCm): array
    {
        $out = ['safe' => true, 'reason' => null, 'bmi' => null];

        if (self::isMoney()) return $out;

        // Reines Text-Ziel ohne Zielgewicht -> nichts zu pruefen.
        if ($target === null || $target <= 0) return $out;

        // Zunahme-Ziel -> hier nicht Gegenstand der Pruefung.
        if ($start !== null && $target >= $start) return $out;

        // Primaerpfad: BMI, wenn eine plausible Groesse vorliegt.
        if ($heightCm !== null && $heightCm >= self::H_MIN && $heightCm <= self::H_MAX) {
            $m = $heightCm / 100.0;
            $bmi = round($target / ($m * $m), 1);
            $out['bmi'] = $bmi;
            if ($bmi < self::BMI_MIN) {
                $out['safe'] = false;
                $out['reason'] = 'Dein Wunschgewicht liegt unter dem gesunden Bereich fuer deine Groesse. '
                    . 'Du kannst es so speichern - wir feiern diesen Wert aber nicht mit Punkten oder Beitraegen. '
                    . 'Sprich am besten einmal mit deiner Aerztin oder deinem Arzt darueber.';
            }
            return $out;
        }

        // Fallback ohne Groesse: relative Grenze zum Startgewicht.
        if ($start !== null && $start > 0 && $target < ($start * self::MIN_TARGET_RATIO)) {
            $out['safe'] = false;
            $out['reason'] = 'Dein Wunschgewicht liegt sehr weit unter deinem Startgewicht. '
                . 'Du kannst es so speichern - wir feiern diesen Wert aber nicht mit Punkten oder Beitraegen. '
                . 'Trage gern deine Groesse ein, dann koennen wir das besser einordnen.';
        }
        return $out;
    }

    /**
     * Tempo-Pruefung (nur Abnehm-Nische). Im Money-Mode immer true:
     * ein sinkender Umsatz ist kein Sicherheitsrisiko.
     */
    public static function paceOk(array $rows): bool
    {
        if (self::isMoney()) return true;

        $points = [];
        foreach ($rows as $r) {
            $w = is_object($r) ? ($r->weight ?? null) : ($r['weight'] ?? null);
            $d = is_object($r) ? ($r->entry_date ?? null) : ($r['entry_date'] ?? null);
            if ($w === null || $d === null) continue;
            $ts = strtotime((string)$d);
            if ($ts === false) continue;
            $points[] = ['ts' => $ts, 'w' => (float)$w];
        }
        if (count($points) < 2) return true;

        usort($points, fn($a, $b) => $a['ts'] <=> $b['ts']);
        $first = $points[0];
        $last  = $points[count($points) - 1];

        $days = ($last['ts'] - $first['ts']) / 86400;
        if ($days < self::MIN_PACE_DAYS) return true;
        if ($first['w'] <= 0) return true;

        $lostPct = (($first['w'] - $last['w']) / $first['w']) * 100.0;
        if ($lostPct <= 0) return true;

        $pctPerWeek = $lostPct / ($days / 7.0);
        return $pctPerWeek <= self::MAX_PCT_PER_WEEK;
    }

    /**
     * Muster restriktiven Essverhaltens (nur Abnehm-Nische):
     * starker Hunger (>=4/5) bei niedriger Energie (<=2/5), ab 3 Tagen.
     * Im Money-Mode immer false.
     */
    public static function restrictionSignal(array $rows): bool
    {
        if (self::isMoney()) return false;

        $hits = 0;
        foreach ($rows as $r) {
            $h = is_object($r) ? ($r->hunger ?? null) : ($r['hunger'] ?? null);
            $e = is_object($r) ? ($r->energy ?? null) : ($r['energy'] ?? null);
            if ($h === null || $e === null) continue;
            if ((int)$h >= 4 && (int)$e <= 2) $hits++;
        }
        return $hits >= 3;
    }

    /**
     * Money-Mode: Erschoepfungs-Signal. Sehr niedrige Energie (<=2/5) an
     * mindestens LOW_ENERGY_DAYS Tagen im Fenster. Sperrt keine Feier, gibt
     * der KI aber Kontext fuer einen fuersorglichen Ton.
     */
    public static function burnoutSignal(array $rows): bool
    {
        $hits = 0;
        foreach ($rows as $r) {
            $e = is_object($r) ? ($r->energy ?? null) : ($r['energy'] ?? null);
            if ($e === null) continue;
            if ((int)$e <= 2) $hits++;
        }
        return $hits >= self::LOW_ENERGY_DAYS;
    }

    /**
     * Sammelurteil: darf ein Erfolg gefeiert werden (Punkte, Meilenstein,
     * oeffentlicher Post)? Im Money-Mode immer true - dort belohnen wir
     * Umsetzung und Dranbleiben, das braucht keine Schutzbremse.
     */
    public static function mayCelebrate(bool $targetSafe, array $recentRows): bool
    {
        if (self::isMoney()) return true;
        if (!$targetSafe) return false;
        if (!self::paceOk($recentRows)) return false;
        if (self::restrictionSignal($recentRows)) return false;
        return true;
    }

    /**
     * Kontextzeile fuer die KI, wenn Auffaelligkeiten vorliegen.
     */
    public static function aiContextNote(bool $targetSafe, array $recentRows): string
    {
        if (self::isMoney()) {
            if (!self::burnoutSignal($recentRows)) return '';
            return "\nHINWEIS: Die Energie ist seit mehreren Tagen sehr niedrig. "
                . 'Erzeuge keinen Leistungsdruck. Wuerdige das Dranbleiben, schlage eine bewusste Pause vor '
                . 'und empfiehl fuer morgen nur EINEN kleinen, machbaren Schritt.';
        }

        $notes = [];
        if (!$targetSafe)                         $notes[] = 'Das Wunschgewicht liegt unter dem gesunden Bereich.';
        if (!self::paceOk($recentRows))           $notes[] = 'Der Gewichtsverlust verlaeuft schneller als gesund.';
        if (self::restrictionSignal($recentRows)) $notes[] = 'Es gibt Hinweise auf starken Hunger bei niedriger Energie.';
        if (!$notes) return '';
        return "\nHINWEIS: " . implode(' ', $notes)
            . ' Lobe in diesem Fall keinen Fortschritt und keinen Gewichtsverlust. '
            . 'Frage ruhig und fuersorglich nach dem Befinden und betone ausreichendes Essen und Erholung.';
    }
}

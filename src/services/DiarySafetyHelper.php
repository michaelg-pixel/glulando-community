<?php
/**
 * DiarySafetyHelper v1.1 (31.07.2026)
 * Zentrale Sicherheits-Guardrails fuer das Erfolgs-Tagebuch (Abnehm-Nische).
 *
 * v1.1: Tempo-Pruefung erst ab 14 Tagen Zeitraum (vorher 3). Der Einstiegs-
 *       Wasserverlust in den ersten Wochen ist normal und haette sonst
 *       faelschlich als "zu schnell" gewertet -> Feier/Punkte waeren neuen
 *       Mitgliedern grundlos entgangen.
 *
 * Zweck:
 *  1) GUARDRAIL  – ein einziger Prompt-Block, der an ALLE Tagebuch-KI-Prompts
 *                  angehaengt wird. Verhindert u.a., dass die KI wenig Essen,
 *                  ausgelassene Mahlzeiten oder schnellen Gewichtsverlust lobt.
 *  2) targetCheck – Plausibilitaet des Zielgewichts (BMI-Untergrenze 18.5,
 *                  Fallback ueber Prozent vom Startgewicht wenn Groesse fehlt).
 *  3) paceOk      – Tempo-Pruefung (max. 1 % Koerpergewicht pro Woche).
 *  4) restrictionSignal – Muster-Erkennung fuer restriktives Essverhalten.
 *
 * Grundsatz: NIE blockieren, nur die Belohnung aussetzen. Ziele werden immer
 * gespeichert; bei unsicherem Ziel entfallen Punkte, Meilenstein-Feier und
 * oeffentlicher Gratulations-Post. Bevormundung fuehrt nur zu falschen
 * Eingaben – ausbleibende Gamification ist das mildere und wirksamere Mittel.
 *
 * Alle Methoden sind statisch und fail-safe: bei fehlenden/unplausiblen Daten
 * wird der konservative Wert zurueckgegeben (kein Fehler, kein Absturz).
 */
namespace Glulando\Services;

class DiarySafetyHelper
{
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

    /**
     * Sicherheitsregeln fuer alle Tagebuch-KI-Prompts. Wird an den jeweiligen
     * System-Prompt angehaengt (nicht ersetzt) – die rollenspezifischen
     * Anweisungen bleiben erhalten.
     */
    public const GUARDRAIL = "\n\nSICHERHEITSREGELN (immer einhalten, ohne Ausnahme):\n"
        . "- Nenne niemals Kalorien-, Makro- oder Mengenangaben, keine Zielgewichte und keine Abnehm-Geschwindigkeiten.\n"
        . "- Bewerte Essverhalten nie als 'gut' oder 'schlecht' und vergib keine Note, Punktzahl oder Prozentbewertung.\n"
        . "- Lobe NIEMALS wenig Essen, ausgelassene Mahlzeiten, Hungern oder schnellen Gewichtsverlust. "
        . "Deuten die Daten darauf hin (starker Hunger bei niedriger Energie, stark fallendes Gewicht, kaum Mahlzeiten), "
        . "reagiere ruhig und fuersorglich: frage nach dem Befinden und betone ausreichendes Essen, Schlaf und Erholung.\n"
        . "- Beziehe dich auf Energie, Schlaf, Stimmung und erkennbare Muster – niemals auf Aussehen, Figur oder Koerper.\n"
        . "- Keine medizinischen Diagnosen, keine Therapie-, Medikamenten- oder Nahrungsergaenzungsempfehlungen.\n"
        . "- Bei Hinweisen auf eine Essstoerung nicht diagnostizieren, aber einfuehlsam anregen, "
        . "mit einer Aerztin, einem Arzt oder einer Beratungsstelle zu sprechen.";

    /**
     * Haengt die Sicherheitsregeln an einen System-Prompt an.
     */
    public static function withGuardrail(string $systemPrompt): string
    {
        return $systemPrompt . self::GUARDRAIL;
    }

    /**
     * Prueft die Plausibilitaet eines Zielgewichts.
     *
     * @return array{safe:bool, reason:?string, bmi:?float}
     *         safe=false -> Ziel speichern, aber NICHT gamifizieren.
     */
    public static function targetCheck(?float $start, ?float $target, ?int $heightCm): array
    {
        $out = ['safe' => true, 'reason' => null, 'bmi' => null];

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
                    . 'Du kannst es so speichern – wir feiern diesen Wert aber nicht mit Punkten oder Beitraegen. '
                    . 'Sprich am besten einmal mit deiner Aerztin oder deinem Arzt darueber.';
            }
            return $out;
        }

        // Fallback ohne Groesse: relative Grenze zum Startgewicht.
        if ($start !== null && $start > 0 && $target < ($start * self::MIN_TARGET_RATIO)) {
            $out['safe'] = false;
            $out['reason'] = 'Dein Wunschgewicht liegt sehr weit unter deinem Startgewicht. '
                . 'Du kannst es so speichern – wir feiern diesen Wert aber nicht mit Punkten oder Beitraegen. '
                . 'Trage gern deine Groesse ein, dann koennen wir das besser einordnen.';
        }
        return $out;
    }

    /**
     * Tempo-Pruefung: gesunder Verlust liegt bei max. 1 % Koerpergewicht/Woche.
     * Erwartet Zeilen mit entry_date + weight (Reihenfolge egal, es zaehlen
     * aeltester und neuester Wert mit Gewicht).
     *
     * Bewertet wird erst ab MIN_PACE_DAYS Tagen Zeitraum — der anfaengliche
     * Wasserverlust beim Einstieg ist normal und darf keinen Fehlalarm ausloesen.
     *
     * Rueckgabe true = unauffaellig (bei zu wenig Daten ebenfalls true).
     */
    public static function paceOk(array $rows): bool
    {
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
        if ($days < self::MIN_PACE_DAYS) return true; // Einstiegseffekt/Wasserschwankung
        if ($first['w'] <= 0) return true;

        $lostPct = (($first['w'] - $last['w']) / $first['w']) * 100.0;
        if ($lostPct <= 0) return true;        // kein Verlust -> unauffaellig

        $pctPerWeek = $lostPct / ($days / 7.0);
        return $pctPerWeek <= self::MAX_PCT_PER_WEEK;
    }

    /**
     * Erkennt ein Muster restriktiven Essverhaltens in den letzten Eintraegen:
     * starker Hunger (>=4/5) bei gleichzeitig niedriger Energie (<=2/5).
     * Ab 3 solcher Tage im uebergebenen Fenster -> true.
     *
     * Bewusst konservativ: dient nur dazu, Feier/Punkte auszusetzen und der KI
     * Kontext zu geben. Keine Diagnose, keine Sperre.
     */
    public static function restrictionSignal(array $rows): bool
    {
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
     * Sammelurteil: darf ein Erfolg gefeiert werden (Punkte, Meilenstein,
     * oeffentlicher Post)? Kombiniert Ziel-, Tempo- und Musterpruefung.
     */
    public static function mayCelebrate(bool $targetSafe, array $recentRows): bool
    {
        if (!$targetSafe) return false;
        if (!self::paceOk($recentRows)) return false;
        if (self::restrictionSignal($recentRows)) return false;
        return true;
    }

    /**
     * Kontextzeile fuer die KI, wenn Auffaelligkeiten vorliegen. Wird dem
     * User-Message-Block angehaengt, damit die KI die Lage einordnen kann.
     */
    public static function aiContextNote(bool $targetSafe, array $recentRows): string
    {
        $notes = [];
        if (!$targetSafe)                        $notes[] = 'Das Wunschgewicht liegt unter dem gesunden Bereich.';
        if (!self::paceOk($recentRows))          $notes[] = 'Der Gewichtsverlust verlaeuft schneller als gesund.';
        if (self::restrictionSignal($recentRows)) $notes[] = 'Es gibt Hinweise auf starken Hunger bei niedriger Energie.';
        if (!$notes) return '';
        return "\nHINWEIS: " . implode(' ', $notes)
            . ' Lobe in diesem Fall keinen Fortschritt und keinen Gewichtsverlust. '
            . 'Frage ruhig und fuersorglich nach dem Befinden und betone ausreichendes Essen und Erholung.';
    }
}

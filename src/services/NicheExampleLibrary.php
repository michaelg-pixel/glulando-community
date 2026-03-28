<?php
/**
 * NicheExampleLibrary v1.0
 * Step 3: Bewährte Kurs-/Webinar-Strukturen als Few-Shot-Examples.
 *
 * Jede Nische hat 2-3 Erfolgsstrukturen die als Vorlage dienen.
 * Die KI lernt aus konkreten Mustern — nicht aus abstrakten Regeln.
 */

namespace Glulando\Services;

class NicheExampleLibrary
{
    /**
     * Gibt Beispielstrukturen fuer eine Nische + Content-Typ zurueck.
     */
    public static function getExamples(string $niche, string $type = 'course'): string
    {
        $niche = strtolower(trim($niche));
        $category = self::resolveCategory($niche);

        return match ($type) {
            'webinar' => self::webinarExamples($category),
            default => self::courseExamples($category),
        };
    }

    private static function resolveCategory(string $niche): string
    {
        return match (true) {
            str_contains($niche, 'fitness') || str_contains($niche, 'sport') || str_contains($niche, 'training') => 'fitness',
            str_contains($niche, 'ernah') || str_contains($niche, 'nutrition') || str_contains($niche, 'abnehm') => 'nutrition',
            str_contains($niche, 'business') || str_contains($niche, 'marketing') || str_contains($niche, 'geld') => 'business',
            str_contains($niche, 'mindful') || str_contains($niche, 'coaching') || str_contains($niche, 'mental') => 'mindfulness',
            str_contains($niche, 'social') || str_contains($niche, 'content') || str_contains($niche, 'influenc') => 'social',
            str_contains($niche, 'finanz') || str_contains($niche, 'invest') || str_contains($niche, 'immobil') => 'finance',
            default => 'default',
        };
    }

    // ═══════════════════════════════════════════════════════════
    //  KURS-BEISPIELE
    // ═══════════════════════════════════════════════════════════

    private static function courseExamples(string $cat): string
    {
        $examples = match ($cat) {
            'fitness' => [
                [
                    'title' => '12-Wochen Koerpertransformation',
                    'modules' => [
                        'Modul 1: Mindset-Reset — Warum 95% aller Diaeten scheitern (Typ: mindset)',
                        'Modul 2: Dein Koerpertyp verstehen — Training das zu DIR passt (Typ: wissen)',
                        'Modul 3: Ernaehrung ohne Verzicht — Das Kalorienprinzip simpel erklaert (Typ: wissen)',
                        'Modul 4: Dein erster Trainingsplan — 3x/Woche die wirken (Typ: umsetzung)',
                        'Modul 5: Plateaus durchbrechen + Langzeit-Routine (Typ: integration)',
                    ],
                    'transformation' => 'Von frustriert und planlos → selbstbewusst mit eigenem Plan',
                ],
            ],
            'business' => [
                [
                    'title' => 'Dein erstes Online-Business in 90 Tagen',
                    'modules' => [
                        'Modul 1: Der Angestellten-Mindset-Shift (Typ: mindset)',
                        'Modul 2: Profitable Nische finden + validieren (Typ: wissen)',
                        'Modul 3: Dein erstes Angebot erstellen (Typ: umsetzung)',
                        'Modul 4: Kunden gewinnen ohne Ads — organische Strategien (Typ: umsetzung)',
                        'Modul 5: Systeme aufbauen + erste Automatisierungen (Typ: integration)',
                    ],
                    'transformation' => 'Von Idee ohne Plan → erster zahlender Kunde',
                ],
            ],
            'nutrition' => [
                [
                    'title' => 'Intuitiv essen lernen — ohne Diaet zum Wohlfuehlgewicht',
                    'modules' => [
                        'Modul 1: Warum Diaeten dich dick machen — der Jojo-Effekt verstehen (Typ: mindset)',
                        'Modul 2: Hunger- und Saettigungssignale wieder hoeren (Typ: wissen)',
                        'Modul 3: Meal-Prep ohne Stress — Wochenplanung die funktioniert (Typ: umsetzung)',
                        'Modul 4: Emotionales Essen erkennen und umlenken (Typ: wissen)',
                        'Modul 5: Dein persoenliches Ernaehrungssystem fuer immer (Typ: integration)',
                    ],
                    'transformation' => 'Von Diaet-Frust → entspanntes Verhaeltnis zum Essen',
                ],
            ],
            'mindfulness' => [
                [
                    'title' => 'Innere Ruhe finden — Dein 30-Tage Achtsamkeitsprogramm',
                    'modules' => [
                        'Modul 1: Warum du staendig im Kopf bist — das Autopilot-Problem (Typ: mindset)',
                        'Modul 2: Die 3 Sauelen der Achtsamkeit (Typ: wissen)',
                        'Modul 3: Taegliche Praxis — 10 Minuten die alles veraendern (Typ: umsetzung)',
                        'Modul 4: Schwierige Emotionen annehmen statt verdraengen (Typ: wissen)',
                        'Modul 5: Achtsamkeit im Alltag verankern (Typ: integration)',
                    ],
                    'transformation' => 'Von gedanklichem Chaos → innere Klarheit und Gelassenheit',
                ],
            ],
            default => [
                [
                    'title' => 'Vom Einsteiger zum Profi — Dein Komplettkurs',
                    'modules' => [
                        'Modul 1: Warum die meisten scheitern — und du nicht wirst (Typ: mindset)',
                        'Modul 2: Grundlagen die du wirklich brauchst (Typ: wissen)',
                        'Modul 3: Dein erster Praxis-Schritt (Typ: umsetzung)',
                        'Modul 4: Fortgeschrittene Strategien (Typ: wissen)',
                        'Modul 5: Dein System fuer langfristigen Erfolg (Typ: integration)',
                    ],
                    'transformation' => 'Von unsicher und ueberfordert → kompetent und selbststaendig',
                ],
            ],
        };

        return self::formatExamples($examples, 'kurs');
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR-BEISPIELE
    // ═══════════════════════════════════════════════════════════

    private static function webinarExamples(string $cat): string
    {
        $examples = match ($cat) {
            'fitness' => [
                [
                    'title' => 'Die 3 Trainings-Luegen die dich fit halten — SOLLEN',
                    'sections' => [
                        'Hook: Warum 80% nie ihr Wunschgewicht erreichen — obwohl sie trainieren',
                        'Story: Mein Weg von 30kg Uebergewicht zur Transformation',
                        'Geheimnis 1: Luege "Mehr Training = mehr Ergebnis" (Belief-Shift)',
                        'Geheimnis 2: Das 3x30-Prinzip das wirklich funktioniert (Methode)',
                        'Geheimnis 3: Wie Teilnehmerin Sarah in 8 Wochen 12kg verlor (Proof)',
                        'Stack: 12-Wochen-Programm + Ernaehrungsplan + woechentliche Calls',
                        'Close: Nur 20 Plaetze, Garantie, Bonus bei sofortiger Buchung',
                    ],
                    'conversion_trigger' => 'Vorher-Nachher + limitierte Plaetze',
                ],
            ],
            'business' => [
                [
                    'title' => 'Wie du mit einer simplen Methode €5.000/Monat online verdienst',
                    'sections' => [
                        'Hook: Warum 97% aller Online-Business-Starter aufgeben',
                        'Story: Von der Kuendigung zum ersten €10k-Monat',
                        'Geheimnis 1: Du brauchst KEIN Produkt am Anfang (Belief-Shift)',
                        'Geheimnis 2: Das Offer-First-Framework (Methode)',
                        'Geheimnis 3: 3 Kunden in 14 Tagen — ohne Ads (Proof)',
                        'Stack: Coaching + Templates + Community + woechentliche Calls',
                        'Close: Ratenzahlung, 30-Tage-Garantie, nur diese Woche',
                    ],
                    'conversion_trigger' => 'Einkommens-Proof + Ratenzahlung',
                ],
            ],
            default => [
                [
                    'title' => 'Die [X] Geheimnisse die [Zielgruppe] nicht kennt',
                    'sections' => [
                        'Hook: Provokante Frage oder ueberraschende Statistik',
                        'Story: Persoenlicher Weg — Tiefpunkt → Wendepunkt → Erfolg',
                        'Geheimnis 1: Der groesste Irrtum in [Nische] (Belief-Shift)',
                        'Geheimnis 2: Die Methode die alles veraendert hat (Methode)',
                        'Geheimnis 3: Echte Ergebnisse von echten Menschen (Proof)',
                        'Stack: Hauptprodukt + Boni stapeln bis Wert >> Preis',
                        'Close: Verknappung + Garantie + klarer CTA',
                    ],
                    'conversion_trigger' => 'Social Proof + Dringlichkeit',
                ],
            ],
        };

        return self::formatExamples($examples, 'webinar');
    }

    private static function formatExamples(array $examples, string $type): string
    {
        $output = [];
        foreach ($examples as $i => $ex) {
            $nr = $i + 1;
            $output[] = "BEISPIEL {$nr}: \"{$ex['title']}\"";

            if ($type === 'kurs') {
                foreach ($ex['modules'] as $m) $output[] = "  - {$m}";
                $output[] = "  Transformation: {$ex['transformation']}";
            } else {
                foreach ($ex['sections'] as $s) $output[] = "  - {$s}";
                $output[] = "  Conversion-Trigger: {$ex['conversion_trigger']}";
            }
            $output[] = '';
        }
        return implode("\n", $output);
    }
}

<?php
/**
 * glulando.de — Mood Detector Service v1.0
 * Erkennt Stimmung pro Nachricht via Keyword-Matching.
 * Wird NICHT gespeichert (DSGVO) — nur pro Request ausgewertet.
 * Kein KI-Call noetig = kostenlos + schnell.
 *
 * Moods: frustration, excitement, uncertainty, boredom, churn, neutral
 */

namespace Glulando\Services;

class MoodDetectorService
{
    /** Mood-Patterns: Keyword-Gruppen mit Gewichtung */
    private const PATTERNS = [
        'frustration' => [
            'weight' => 1.0,
            'keywords' => [
                'schaff das nicht', 'schaffe das nicht', 'zu schwer', 'zu kompliziert',
                'versteh nicht', 'verstehe nicht', 'kapier nicht', 'kapiere nicht',
                'klappt nicht', 'funktioniert nicht', 'geht nicht', 'nervt',
                'frustriert', 'frustrierend', 'aufgeben', 'keine ahnung',
                'bin zu dumm', 'zu schwierig', 'hoffnungslos', 'sinnlos',
                'ueberfordert', 'ueberfordern', 'verzweifelt', 'verzweifle',
                'am limit', 'kotzt mich an', 'hasse das', 'zum kotzen',
            ],
        ],
        'excitement' => [
            'weight' => 1.0,
            'keywords' => [
                'wow', 'geil', 'mega', 'krass', 'hammer', 'genial',
                'funktioniert', 'hat geklappt', 'geschafft', 'endlich',
                'super', 'fantastisch', 'perfekt', 'laeuft', 'bin begeistert',
                'freue mich', 'freu mich', 'toll', 'grossartig', 'unglaublich',
                'erste verkauf', 'erster kunde', 'ersten euro', 'durchbruch',
                'beste entscheidung', 'liebe es', 'love it', 'amazing',
            ],
        ],
        'uncertainty' => [
            'weight' => 0.8,
            'keywords' => [
                'weiss nicht', 'weis nicht', 'bin unsicher', 'unsicher ob',
                'richtig so', 'ist das richtig', 'mach ich das richtig',
                'vielleicht', 'eventuell', 'keine sicher', 'zweifle',
                'zweifel', 'bin mir nicht sicher', 'stimmt das', 'passt das',
                'sollte ich', 'muss ich', 'kann ich', 'ob ich',
            ],
        ],
        'boredom' => [
            'weight' => 0.6,
            'keywords' => [
                'langweilig', 'oede', 'nichts neues', 'immer das gleiche',
                'naja', 'geht so', 'meh', 'whatever', 'egal',
            ],
        ],
        'churn' => [
            'weight' => 1.2,
            'keywords' => [
                'nichts fuer mich', 'passt nicht', 'kuendigen', 'aufhoeren',
                'abbrechen', 'nicht mehr', 'beenden', 'bin raus',
                'war ein fehler', 'geld zurueck', 'bringt nichts',
                'bringt mir nichts', 'zeitverschwendung', 'wertlos',
                'woanders', 'alternative', 'zu teuer', 'nicht wert',
                'loeschen', 'account loeschen', 'abo kuendigen',
            ],
        ],
    ];

    /**
     * Mood erkennen — returnt Mood + Score + passendes Prompt-Fragment.
     * Wird NICHT persistent gespeichert.
     *
     * @return array{mood: string, score: float, prompt_hint: string}
     */
    public static function detect(string $message): array
    {
        $lower = mb_strtolower(trim($message));
        // Umlaute normalisieren
        $normalized = str_replace(
            ['ä','ö','ü','ß'],
            ['ae','oe','ue','ss'],
            $lower
        );

        $scores = [];
        foreach (self::PATTERNS as $mood => $config) {
            $hits = 0;
            foreach ($config['keywords'] as $kw) {
                if (mb_strpos($normalized, $kw) !== false || mb_strpos($lower, $kw) !== false) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scores[$mood] = $hits * $config['weight'];
            }
        }

        if (empty($scores)) {
            return [
                'mood' => 'neutral',
                'score' => 0,
                'prompt_hint' => '',
            ];
        }

        arsort($scores);
        $topMood = array_key_first($scores);
        $topScore = $scores[$topMood];

        return [
            'mood' => $topMood,
            'score' => round($topScore, 2),
            'prompt_hint' => self::getPromptHint($topMood),
        ];
    }

    /**
     * Prompt-Fragment das in den System-Prompt injiziert wird.
     * Steuert den Ton der KI-Antwort.
     */
    private static function getPromptHint(string $mood): string
    {
        return match ($mood) {
            'frustration' => implode("\n", [
                'MOOD: Der User ist FRUSTRIERT.',
                '- Zeige zuerst Verstaendnis und Empathie.',
                '- Normalisiere das Gefuehl ("Das ist voellig normal, viele haben hier Schwierigkeiten").',
                '- Biete eine vereinfachte Version oder einen kleineren Schritt an.',
                '- Motiviere sanft, ohne zu belehren.',
                '- Frage was genau nicht klappt, um gezielt zu helfen.',
            ]),
            'excitement' => implode("\n", [
                'MOOD: Der User ist BEGEISTERT.',
                '- Verstaerke die positive Emotion!',
                '- Feiere den Erfolg konkret ("Das ist mega, weil...").',
                '- Nutze das Momentum: schlage den naechsten Schritt vor.',
                '- Optional: erwaehne eine passende Lektion oder ein Produkt.',
            ]),
            'uncertainty' => implode("\n", [
                'MOOD: Der User ist UNSICHER.',
                '- Gib konkrete Daten statt leerer Motivation (Fortschritt, Quiz-Score).',
                '- Bestaerke was bereits gut laeuft.',
                '- Gib eine klare Empfehlung statt Optionen.',
                '- Formuliere zuversichtlich ("Du bist auf dem richtigen Weg").',
            ]),
            'boredom' => implode("\n", [
                'MOOD: Der User scheint GELANGWEILT.',
                '- Aendere das Tempo: sei ueberraschender, interaktiver.',
                '- Stelle eine provokante Frage oder ein Mini-Quiz.',
                '- Schlage etwas Neues/Anderes vor.',
            ]),
            'churn' => implode("\n", [
                'MOOD: Der User zeigt ABWANDERUNGS-SIGNALE.',
                '- Sei NICHT aufdringlich oder verzweifelt.',
                '- Frage offen und empathisch was stoert.',
                '- Biete einen alternativen Einstieg oder Ansatz an.',
                '- Zeige Verstaendnis wenn es wirklich nicht passt.',
                '- Erwaehne NICHT Kuendigung oder Loeschen proaktiv.',
            ]),
            default => '',
        };
    }

    /**
     * Pruefen ob ein Churn-Alert an den Admin gesendet werden soll.
     */
    public static function shouldAlertAdmin(string $mood, float $score): bool
    {
        return $mood === 'churn' && $score >= 1.2;
    }
}

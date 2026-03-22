<?php
/**
 * glulando.de — Agent Sentiment Service v1.0
 * Erweitert MoodDetectorService um Bubble-spezifische Sentiment-Erkennung.
 * Mapped Moods auf coaching_messages.sentiment ENUM.
 * Passt System-Prompt dynamisch an Stimmung an.
 */

namespace Glulando\Services;

class AgentSentimentService
{
    /**
     * Sentiment erkennen und auf DB-ENUM mappen.
     * @return array{sentiment: string, prompt_addon: string, should_escalate: bool}
     */
    public static function analyze(string $message): array
    {
        $mood = MoodDetectorService::detect($message);

        // Mood -> Sentiment-ENUM Mapping
        $sentimentMap = [
            'frustration' => 'frustrated',
            'excitement'  => 'excited',
            'uncertainty' => 'neutral',
            'boredom'     => 'neutral',
            'churn'       => 'overwhelmed',
            'neutral'     => 'neutral',
        ];

        $sentiment = $sentimentMap[$mood['mood']] ?? 'neutral';

        // Zusaetzliche positive Keywords pruefen
        if ($sentiment === 'neutral') {
            $sentiment = self::checkPositive($message) ? 'positive' : 'neutral';
        }

        // Overwhelmed-Upgrade bei starker Frustration
        if ($mood['mood'] === 'frustration' && $mood['score'] >= 2.0) {
            $sentiment = 'overwhelmed';
        }

        return [
            'sentiment'       => $sentiment,
            'prompt_addon'    => self::getPromptAddon($sentiment),
            'should_escalate' => $sentiment === 'overwhelmed' && $mood['score'] >= 2.5,
            'raw_mood'        => $mood['mood'],
            'raw_score'       => $mood['score'],
        ];
    }

    /**
     * Positive Stimmung erkennen (eigene Keywords, nicht in MoodDetector).
     */
    private static function checkPositive(string $message): bool
    {
        $lower = mb_strtolower(trim($message));
        $keywords = [
            'danke', 'dankeschoen', 'vielen dank', 'top', 'super',
            'hilfreich', 'gut erklaert', 'verstanden', 'klar',
            'perfekt', 'prima', 'klasse', 'cool', 'nice',
        ];
        foreach ($keywords as $kw) {
            if (mb_strpos($lower, $kw) !== false) return true;
        }
        return false;
    }

    /**
     * Sentiment-spezifische Prompt-Erweiterung.
     * Wird zum bestehenden MoodDetector-Hint ADDIERT.
     */
    private static function getPromptAddon(string $sentiment): string
    {
        return match ($sentiment) {
            'frustrated' => implode("\n", [
                'WICHTIG — SENTIMENT: FRUSTRIERT',
                '- Validiere das Gefuehl bevor du Loesungen anbietest.',
                '- Schlage den EINFACHSTEN naechsten Schritt vor.',
                '- Biete maximal 1 Aufgabe an, nicht mehrere.',
            ]),
            'overwhelmed' => implode("\n", [
                'WICHTIG — SENTIMENT: UEBERFORDERT',
                '- Reduziere Komplexitaet radikal.',
                '- Schlage eine Pause oder kleinere Einheit vor.',
                '- Zeige was der User bereits geschafft hat.',
                '- Frage ob persoenliche Unterstuetzung gewuenscht.',
            ]),
            'excited' => implode("\n", [
                'SENTIMENT: BEGEISTERT',
                '- Feiere den Moment!',
                '- Nutze die Energie fuer den naechsten Meilenstein.',
            ]),
            'positive' => implode("\n", [
                'SENTIMENT: POSITIV',
                '- User ist zufrieden. Guter Moment fuer naechsten Schritt.',
            ]),
            default => '',
        };
    }

    /**
     * Sentiment-Trend der letzten N Nachrichten analysieren.
     * Nuetzlich fuer Eskalations-Entscheidungen.
     */
    public static function getTrend(array $recentSentiments): string
    {
        if (count($recentSentiments) < 3) return 'unknown';

        $last3 = array_slice($recentSentiments, -3);
        $negative = array_filter($last3, fn($s) => in_array($s, ['frustrated', 'overwhelmed']));

        if (count($negative) >= 2) return 'declining';
        if (count($negative) === 0) return 'stable';
        return 'mixed';
    }
}

<?php
/**
 * glulando.de — Bubble Intent Router v1.0
 * Erkennt User-Intention aus Nachrichten und routet zur Aktion.
 *
 * Intents:
 *   navigate   — User will irgendwo hin ("zeig mir Kurse", "geh zum Feed")
 *   quiz       — User will Quiz ("teste mein Wissen", "Quiz")
 *   summarize  — User will Zusammenfassung ("fasse zusammen", "was war wichtig")
 *   help       — User braucht Hilfe ("wie funktioniert", "ich verstehe nicht")
 *   create     — User will etwas erstellen ("erstelle Post", "schreib Email")
 *   recommend  — User will Empfehlung ("was empfiehlst du", "welcher Kurs")
 *   streak     — User fragt nach Streak ("mein Streak", "wie viele Tage")
 *   credits    — User fragt nach Credits ("Credits", "Guthaben")
 *
 * Returnt action_hint fuer den System-Prompt (nicht als harter Router,
 * sondern als Guidance fuer die KI — die KI entscheidet final).
 */

namespace Glulando\Services;

class BubbleIntentRouter
{
    private const INTENTS = [
        'navigate' => [
            'patterns' => ['zeig mir','geh zu','oeffne','navigier','bring mich','wo finde ich','wo ist'],
            'routes' => [
                'kurse' => '/courses', 'kurs' => '/courses',
                'feed' => '/feed', 'community' => '/feed',
                'dashboard' => '/dashboard',
                'credits' => '/credits', 'guthaben' => '/credits',
                'chat' => '/chat', 'nachrichten' => '/chat-rooms',
                'einstellungen' => '/settings', 'profil' => '/settings',
                'support' => '/support', 'hilfe' => '/support',
            ],
        ],
        'quiz' => [
            'patterns' => ['quiz','teste mein','pruefe mein','wissenstest','frag mich ab'],
        ],
        'summarize' => [
            'patterns' => ['zusammenfassung','fasse zusammen','was war wichtig','kernpunkte','zusammenfassen','ueberblick'],
        ],
        'create' => [
            'patterns' => ['erstelle','schreib mir','generiere','mach mir','erstell'],
        ],
        'recommend' => [
            'patterns' => ['empfiehlst','empfehlung','welcher kurs','was soll ich','vorschlag','tipp'],
        ],
        'streak' => [
            'patterns' => ['mein streak','wie viele tage','streak','tage am stueck'],
        ],
        'credits' => [
            'patterns' => ['credits','guthaben','wie viele credits','credit balance'],
        ],
    ];

    /**
     * Intent erkennen und Action-Hint fuer den Prompt generieren.
     */
    public static function detect(string $message): array
    {
        $lower = mb_strtolower(trim($message));

        // Navigation: spezielle Behandlung mit Ziel-Extraktion
        foreach (self::INTENTS['navigate']['patterns'] as $p) {
            if (mb_strpos($lower, $p) !== false) {
                $route = self::extractRoute($lower);
                return [
                    'intent' => 'navigate',
                    'route' => $route,
                    'hint' => $route
                        ? "INTENT: Navigation. Der User will zu {$route}. Erwaehne den Link in deiner Antwort."
                        : "INTENT: Navigation. Der User sucht etwas. Frage was genau.",
                ];
            }
        }

        // Andere Intents
        foreach (self::INTENTS as $intent => $config) {
            if ($intent === 'navigate') continue;
            foreach ($config['patterns'] as $p) {
                if (mb_strpos($lower, $p) !== false) {
                    return [
                        'intent' => $intent,
                        'route' => null,
                        'hint' => self::getHint($intent),
                    ];
                }
            }
        }

        return ['intent' => 'chat', 'route' => null, 'hint' => ''];
    }

    /** Route aus dem Text extrahieren */
    private static function extractRoute(string $text): ?string
    {
        foreach (self::INTENTS['navigate']['routes'] as $keyword => $route) {
            if (mb_strpos($text, $keyword) !== false) return $route;
        }
        return null;
    }

    /** Prompt-Hint pro Intent */
    private static function getHint(string $intent): string
    {
        return match ($intent) {
            'quiz' => "INTENT: Quiz. Der User will sein Wissen testen. Stelle 1 Frage aus dem Kurs-Content (Multiple Choice mit A/B/C/D).",
            'summarize' => "INTENT: Zusammenfassung. Fasse die letzte Lektion oder das aktuelle Thema in 3-5 Saetzen zusammen.",
            'create' => "INTENT: Content erstellen. Der User will etwas generieren. Frage nach Details wenn noetig, dann erstelle.",
            'recommend' => "INTENT: Empfehlung. Empfehle basierend auf dem Fortschritt des Users den naechsten logischen Schritt.",
            'streak' => "INTENT: Streak-Info. Zeige dem User seinen aktuellen Streak und motiviere ihn.",
            'credits' => "INTENT: Credits. Zeige das aktuelle Guthaben und was der User damit machen kann.",
            default => '',
        };
    }
}

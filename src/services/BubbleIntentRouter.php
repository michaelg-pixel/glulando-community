<?php
/**
 * glulando — Bubble Intent Router v1.1
 * v1.1: + course_search Intent — "wird im Kurs etwas über X gesagt?"
 *
 * Erkennt User-Intention aus Nachrichten und routet zur Aktion.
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
        'course_search' => [
            'patterns' => [
                'wird im kurs', 'gibt es im kurs', 'kommt im kurs',
                'wird in dem kurs', 'gibt es in dem kurs',
                'wird im video', 'gibt es ein video',
                'wo wird', 'in welcher lektion', 'in welchem modul',
                'in welchem video', 'wo erklaerst', 'wo erklärst',
                'wo geht es um', 'wo sprichst du ueber', 'wo sprichst du über',
                'etwas zum thema', 'etwas ueber', 'etwas über',
                'an welcher stelle', 'in welcher minute',
                'wann kommt', 'wird das thema', 'wird über',
                'wird ueber', 'video zu', 'lektion zu',
                'finde die stelle', 'suche im kurs', 'such im kurs',
                'durchsuche', 'kursinhalt', 'transkript',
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

        // Kurs-Suche: spezielle Behandlung — Suchbegriff extrahieren
        foreach (self::INTENTS['course_search']['patterns'] as $p) {
            if (mb_strpos($lower, $p) !== false) {
                return [
                    'intent' => 'course_search',
                    'route' => null,
                    'hint' => self::getHint('course_search'),
                    'search_query' => $message, // Originalnachricht fuer KI-Extraktion
                ];
            }
        }

        // Andere Intents
        foreach (self::INTENTS as $intent => $config) {
            if ($intent === 'navigate' || $intent === 'course_search') continue;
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
            'course_search' => "INTENT: Kurs-Inhaltssuche. Der User fragt ob/wo ein bestimmtes Thema im Kurs behandelt wird. "
                . "Rufe die Funktion search_course_content auf mit dem Suchbegriff. "
                . "Zeige die Ergebnisse als klickbare Video-Links mit Timestamp an. "
                . "Format: 📹 **Modul X, Lektion Y** — \"Titel\" ab **Minute MM:SS** [▶️ Ansehen](/courses/ID?video=VID&t=SECONDS) "
                . "Zitiere eine kurze Passage aus dem Snippet als Kontext.",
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

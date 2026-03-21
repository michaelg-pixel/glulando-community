<?php
/**
 * glulando.de — Bubble Editor Bridge v1.0
 * Co-Editor: Bubble hilft Members beim Content-Erstellen.
 *
 * Faehigkeiten:
 *   - Community-Post verbessern/umschreiben
 *   - Vorstellungstext generieren
 *   - Kommentar-Entwurf erstellen
 *   - Kurs-Notizen zusammenfassen
 *   - Frage formulieren
 *
 * Wird aufgerufen wenn die Bubble erkennt dass der Member
 * gerade etwas schreiben will (Kontext: Feed, Editor, Chat).
 *
 * 1 Credit pro Generierung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BubbleEditorBridge
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Content generieren basierend auf Typ und Input.
     */
    public function generate(int $wid, int $userId, string $type, string $input, string $coachName): ?array
    {
        $prompts = [
            'improve_post' => "Verbessere diesen Community-Post. Behalte den Sinn, mach ihn klarer und ansprechender. Max 150 Woerter. Nur den verbesserten Text:\n\n{$input}",
            'intro_text' => "Erstelle einen freundlichen Vorstellungstext fuer ein Community-Mitglied. Max 3 Saetze. Ich-Form. Info: {$input}",
            'comment_draft' => "Erstelle einen hilfreichen Kommentar zu diesem Post. Kurz (2-3 Saetze), konstruktiv:\n\n{$input}",
            'summarize_notes' => "Fasse diese Kurs-Notizen in 3-5 Stichpunkten zusammen:\n\n{$input}",
            'formulate_question' => "Der User will diese Frage stellen, aber formuliert sie ungenau. Verbessere die Formulierung. Nur die verbesserte Frage:\n\n{$input}",
            'expand_idea' => "Erweitere diese Idee zu einem kurzen, wertvollen Text (max 100 Woerter):\n\n{$input}",
        ];

        if (!isset($prompts[$type])) return null;

        $systemPrompt = "Du bist {$coachName} — Co-Editor. Hilf beim Schreiben. "
            . "Behalte die Stimme des Users. Nicht uebertreiben. Authentisch, klar, hilfreich. "
            . "Nur den fertigen Text zurueckgeben, keine Erklaerungen.";

        try {
            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($systemPrompt, [
                ['role' => 'user', 'content' => $prompts[$type]],
            ], $model, $wid, 0.7, 400);

            $text = trim($result['content'] ?? '');
            if (empty($text) || mb_strlen($text) < 10) return null;

            return [
                'type' => $type,
                'original' => mb_substr($input, 0, 500),
                'result' => $text,
                'tokens' => $result['tokens_used'] ?? 0,
            ];
        } catch (\Exception $e) {
            error_log("EditorBridge Error: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Prompt-Block fuer den Bubble-Chat wenn Member auf Editor-Seiten ist.
     */
    public static function getEditorContextHint(string $pageType): string
    {
        $hints = [
            'feed' => "Der User ist im Community-Feed. Wenn er etwas schreiben will, biete an den Text zu verbessern oder eine Idee auszuformulieren.",
            'course_editor' => "Der User ist im Kurs-Editor. Biete Hilfe bei Lektion-Texten, Quiz-Fragen oder Zusammenfassungen an.",
            'chat_room' => "Der User ist in einem Chatraum. Biete an Nachrichten zu formulieren wenn er unsicher ist.",
            'post_create' => "Der User erstellt einen Post. Biete an den Text zu verbessern oder Ideen zu erweitern.",
        ];

        return $hints[$pageType] ?? '';
    }
}

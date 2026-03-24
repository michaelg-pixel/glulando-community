<?php
/**
 * VaPromptService.php v1.0
 * Generiert VA-Prompt-Block basierend auf can_do Faehigkeiten.
 * Wird vom BubbleChatController in den System-Prompt injiziert.
 */

namespace Glulando\Services;

class VaPromptService
{
    /** VA-Aktionen mit Beschreibung und Format */
    private const VA_ACTIONS = [
        'create_post'    => ['label' => 'Community-Post erstellen', 'cost' => 1, 'data' => '{"content":"..."}'],
        'create_comment' => ['label' => 'Kommentar schreiben', 'cost' => 0, 'data' => '{"post_id":123,"content":"..."}'],
        'improve_text'   => ['label' => 'Text verbessern', 'cost' => 1, 'data' => '{"text":"...","target":"CSS-Selektor"}'],
        'send_push'      => ['label' => 'Push-Nachricht senden', 'cost' => 1, 'data' => '{"title":"...","message":"...","target":"all"}'],
        'create_page'    => ['label' => 'Landing Page erstellen', 'cost' => 5, 'data' => '{}'],
        'insert_section' => ['label' => 'Sektion einfuegen', 'cost' => 2, 'data' => '{"instruction":"..."}'],
        'analyze'        => ['label' => 'Seite analysieren', 'cost' => 2, 'data' => '{}'],
        'navigate'       => ['label' => 'Navigation', 'cost' => 0, 'data' => '{"url":"/pfad"}'],
        'create_email'   => ['label' => 'E-Mail erstellen', 'cost' => 1, 'data' => '{"subject":"...","body":"..."}'],
        'create_push'    => ['label' => 'Push erstellen', 'cost' => 1, 'data' => '{"title":"...","message":"..."}'],
        'suggest_course' => ['label' => 'Kurs empfehlen', 'cost' => 0, 'data' => '{}'],
        'create_funnel'  => ['label' => 'Funnel erstellen', 'cost' => 5, 'data' => '{}'],
        'create_lesson'  => ['label' => 'Lektion erstellen', 'cost' => 2, 'data' => '{"course_id":0,"title":"..."}'],
        'enroll'         => ['label' => 'In Kurs einschreiben', 'cost' => 0, 'data' => '{"course_id":0}'],
        'summarize'      => ['label' => 'Zusammenfassen', 'cost' => 1, 'data' => '{}'],
        'quiz'           => ['label' => 'Quiz starten', 'cost' => 0, 'data' => '{}'],
        'note'           => ['label' => 'Notiz erstellen', 'cost' => 0, 'data' => '{"text":"..."}'],
        'copy_link'      => ['label' => 'Link kopieren', 'cost' => 0, 'data' => '{}'],
        'export'         => ['label' => 'Daten exportieren', 'cost' => 1, 'data' => '{}'],
        'suggest_action' => ['label' => 'Handlung vorschlagen', 'cost' => 0, 'data' => '{}'],
        'edit_page'      => ['label' => 'Seite bearbeiten', 'cost' => 2, 'data' => '{"changes":[]}'],
    ];

    /**
     * Generiert VA-Prompt-Block basierend auf can_do String.
     * @param string $canDo Komma-separierte Liste: "analyze,improve_text,create_post"
     * @return string Prompt-Block oder leer
     */
    public static function getPromptBlock(string $canDo): string
    {
        if (empty($canDo)) return '';

        $abilities = array_filter(array_map('trim', explode(',', $canDo)));
        if (empty($abilities)) return '';

        $lines = ["=== VIRTUELLE ASSISTENZ (VA) ==="];
        $lines[] = "Du bist ein VA — du KANNST Aktionen auf dieser Seite AUSFUEHREN.";
        $lines[] = "Verfuegbare Aktionen:";

        foreach ($abilities as $key) {
            if (!isset(self::VA_ACTIONS[$key])) continue;
            $a = self::VA_ACTIONS[$key];
            $cost = $a['cost'] > 0 ? $a['cost'] . ' Credits' : 'kostenlos';
            $lines[] = "  - {$key}: {$a['label']} ({$cost})";
        }

        $lines[] = "";
        $lines[] = "AKTION AUSFUEHREN — Format (am Ende deiner Antwort):";
        $lines[] = '##VA_ACTION##{"action":"action_name","data":{...}}##VA_ACTION##';
        $lines[] = "";
        $lines[] = "REGELN:";
        $lines[] = "- Biete Aktionen PROAKTIV an wenn sie zum Kontext passen.";
        $lines[] = "- Frage VORHER: 'Soll ich das fuer dich uebernehmen?' bevor du die Aktion ausfuehrst.";
        $lines[] = "- Wenn der User bestaetigt (ja, mach, ok, bitte), fuege den ##VA_ACTION## Block ein.";
        $lines[] = "- Zeige Credit-Kosten transparent: 'Das kostet X Credits.'";
        $lines[] = "- MAXIMAL 1 Aktion pro Antwort.";
        $lines[] = "- Analysiere die Seiten-Inhalte und gib konkrete, datenbasierte Empfehlungen.";

        return implode("\n", $lines);
    }

    /**
     * Prueft ob eine bestimmte Aktion erlaubt ist.
     */
    public static function isValidAction(string $action): bool
    {
        return isset(self::VA_ACTIONS[$action]);
    }

    /**
     * Gibt Credit-Kosten fuer eine Aktion zurueck.
     */
    public static function getActionCost(string $action): int
    {
        return self::VA_ACTIONS[$action]['cost'] ?? 0;
    }
}

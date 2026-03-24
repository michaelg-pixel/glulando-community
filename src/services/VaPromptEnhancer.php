<?php
/**
 * VaPromptEnhancer v1.0
 * Erweitert den System-Prompt mit VA-Aktions-Faehigkeiten.
 * Wird aufgerufen wenn der Frontend-Kontext can_do enthaelt.
 */

namespace Glulando\Services;

class VaPromptEnhancer
{
    /**
     * VA-Aktionen die die KI ausfuehren kann.
     * key => [label, cost, description, required_data]
     */
    private const ACTIONS = [
        'create_post'    => ['Post erstellen', 1, 'Community-Post verfassen und posten', ['content']],
        'create_comment' => ['Kommentar', 0, 'Kommentar unter einen Post schreiben', ['content','post_id']],
        'improve_text'   => ['Text verbessern', 1, 'Markierten Text optimieren', ['text']],
        'send_push'      => ['Push senden', 1, 'Push-Nachricht an Members senden', ['title','message']],
        'create_page'    => ['Seite erstellen', 5, 'Neue Landing Page anlegen', []],
        'insert_section' => ['Sektion einfuegen', 2, 'Neue Sektion im Page Builder', ['instruction']],
        'analyze'        => ['Seite analysieren', 2, 'Aktuelle Seite komplett analysieren', []],
        'navigate'       => ['Navigation', 0, 'Zu einer anderen Seite navigieren', ['url']],
        'create_email'   => ['E-Mail erstellen', 1, 'Marketing-E-Mail generieren', ['subject','body']],
        'create_push'    => ['Push erstellen', 1, 'Push-Nachricht formulieren', ['title','message']],
        'suggest_course' => ['Kurs empfehlen', 0, 'Passenden Kurs vorschlagen', []],
        'enroll'         => ['Einschreiben', 0, 'In Kurs einschreiben', ['course_id']],
        'summarize'      => ['Zusammenfassen', 1, 'Inhalt zusammenfassen', []],
        'quiz'           => ['Quiz starten', 0, 'Quiz zur Lektion starten', []],
        'note'           => ['Notiz erstellen', 0, 'Lern-Notiz speichern', ['content']],
        'copy_link'      => ['Link kopieren', 0, 'Link in Zwischenablage', ['url']],
        'export'         => ['Exportieren', 0, 'Daten exportieren', []],
        'suggest_action' => ['Massnahme vorschlagen', 0, 'Konkrete Handlung empfehlen', []],
        'create_funnel'  => ['Funnel erstellen', 3, 'Neuen Funnel anlegen', []],
        'create_lesson'  => ['Lektion erstellen', 2, 'Neue Kurs-Lektion', ['title','content']],
        'edit_page'      => ['Seite bearbeiten', 2, 'Elemente auf der Seite aendern', ['element_id','new_content']],
    ];

    /**
     * Generiert den VA-Prompt-Block basierend auf can_do.
     */
    public static function getPromptBlock(array $context): string
    {
        $canDo = $context['can_do'] ?? '';
        if (empty($canDo)) return '';

        $abilities = array_filter(explode(',', $canDo));
        if (empty($abilities)) return '';

        $lines = [
            '=== VIRTUELLER ASSISTENT — AKTIONS-MODUS ===',
            'Du bist nicht nur ein Chatbot. Du bist ein VA der Dinge AUSFUEHREN kann.',
            'Auf dieser Seite kannst du folgende Aktionen direkt ausfuehren:',
            '',
        ];

        foreach ($abilities as $action) {
            $action = trim($action);
            if (!isset(self::ACTIONS[$action])) continue;
            [$label, $cost, $desc, $requiredData] = self::ACTIONS[$action];
            $costStr = $cost > 0 ? "({$cost} Credits)" : '(kostenlos)';
            $lines[] = "- {$action}: {$label} {$costStr} — {$desc}";
        }

        $lines[] = '';
        $lines[] = 'AKTIONS-FORMAT (NUR wenn du eine Aktion ausfuehren willst):';
        $lines[] = '##VA_ACTION##{"action":"action_name","data":{"key":"value"}}##VA_ACTION##';
        $lines[] = '';
        $lines[] = 'REGELN FUER AKTIONEN:';
        $lines[] = '1. ZUERST inhaltlich antworten, DANN optional eine Aktion anbieten.';
        $lines[] = '2. Frage IMMER ob der User die Aktion ausfuehren moechte bevor du sie sendest.';
        $lines[] = '3. Nenne die Credit-Kosten transparent.';
        $lines[] = '4. Sei proaktiv: Wenn du siehst dass etwas verbessert werden kann, biete es an.';
        $lines[] = '5. VA_ACTION und ##ACTIONS## sind VERSCHIEDENE Systeme. Nutze VA_ACTION fuer ausfuehrbare Aktionen.';
        $lines[] = '';
        $lines[] = 'BEISPIELE:';
        $lines[] = '- User auf Landing Page: "Die Headline ist schwach. Soll ich sie optimieren? (1 Credit)"';
        $lines[] = '  -> Wenn ja: ##VA_ACTION##{"action":"improve_text","data":{"text":"alte headline","target":".hero-title"}}##VA_ACTION##';
        $lines[] = '- User im Feed: "Soll ich einen motivierenden Post fuer deine Community schreiben? (1 Credit)"';
        $lines[] = '  -> Wenn ja: ##VA_ACTION##{"action":"create_post","data":{"content":"Der generierte Post-Text..."}}##VA_ACTION##';
        $lines[] = '- Admin auf Members-Seite: "5 Members sind seit 7+ Tagen inaktiv. Push senden? (1 Credit)"';
        $lines[] = '  -> Wenn ja: ##VA_ACTION##{"action":"send_push","data":{"title":"Wir vermissen dich!","message":"Schau vorbei..."}}##VA_ACTION##';

        return implode("\n", $lines);
    }

    /**
     * Prueft ob eine bestimmte Aktion erlaubt ist.
     */
    public static function isAllowed(string $action, array $context): bool
    {
        $canDo = array_filter(explode(',', $context['can_do'] ?? ''));
        return in_array($action, $canDo, true);
    }

    /**
     * Extrahiert VA_ACTION-Bloecke aus einer KI-Antwort.
     * Wird im Controller genutzt um Aktionen serverseitig auszufuehren.
     */
    public static function extractActions(string $response): array
    {
        $actions = [];
        if (preg_match_all('/##VA_ACTION##(.+?)##VA_ACTION##/s', $response, $matches)) {
            foreach ($matches[1] as $json) {
                $decoded = json_decode(trim($json), true);
                if ($decoded && isset($decoded['action'])) {
                    $actions[] = $decoded;
                }
            }
        }
        return $actions;
    }
}

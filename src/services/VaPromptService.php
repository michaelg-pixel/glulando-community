<?php
/**
 * VaPromptService.php v1.1
 * v1.1: + Content-Aktionen (Kurs, Webinar, Funnel, VSL, Landing Page)
 *
 * Generiert VA-Prompt-Block basierend auf can_do Faehigkeiten.
 * Wird vom BubbleChatController in den System-Prompt injiziert.
 */

namespace Glulando\Services;

class VaPromptService
{
    /** VA-Aktionen mit Beschreibung und Format */
    private const VA_ACTIONS = [
        // Community
        'create_post'    => ['label' => 'Community-Post erstellen', 'cost' => 1, 'data' => '{"content":"..."}'],
        'create_comment' => ['label' => 'Kommentar schreiben', 'cost' => 0, 'data' => '{"post_id":123,"content":"..."}'],
        'send_push'      => ['label' => 'Push-Nachricht senden', 'cost' => 1, 'data' => '{"title":"...","message":"...","target":"all"}'],
        // Navigation
        'navigate'       => ['label' => 'Navigation', 'cost' => 0, 'data' => '{"url":"/pfad"}'],
        // Generierung
        'create_page'    => ['label' => 'Landing Page erstellen', 'cost' => 5, 'data' => '{}'],
        'create_email'   => ['label' => 'E-Mail erstellen', 'cost' => 1, 'data' => '{"subject":"...","body":"..."}'],
        'create_funnel'  => ['label' => 'Funnel erstellen', 'cost' => 5, 'data' => '{}'],
        // Kurs-Aktionen
        'course_add_module'  => ['label' => 'Kurs-Modul hinzufuegen', 'cost' => 0, 'data' => '{"course_id":0,"title":"...","description":"..."}'],
        'course_add_lesson'  => ['label' => 'Lektion hinzufuegen', 'cost' => 0, 'data' => '{"course_id":0,"title":"...","module_id":0}'],
        'course_edit_title'  => ['label' => 'Kurstitel aendern', 'cost' => 0, 'data' => '{"course_id":0,"title":"..."}'],
        // Webinar-Aktionen
        'webinar_edit_script' => ['label' => 'Webinar-Skript ueberarbeiten', 'cost' => 2, 'data' => '{"webinar_id":0,"section_index":0,"text":"..."}'],
        'webinar_edit_cta'    => ['label' => 'Webinar-CTA aendern', 'cost' => 0, 'data' => '{"webinar_id":0,"cta_text":"...","cta_reveal_at_second":1800}'],
        'webinar_edit_title'  => ['label' => 'Webinar-Titel aendern', 'cost' => 0, 'data' => '{"webinar_id":0,"title":"..."}'],
        // Funnel-Aktionen
        'funnel_edit_headline' => ['label' => 'Funnel-Headline aendern', 'cost' => 0, 'data' => '{"step_id":0,"headline":"..."}'],
        'funnel_add_email'     => ['label' => 'Funnel-Email hinzufuegen', 'cost' => 1, 'data' => '{"funnel_id":0,"subject":"...","body":"...","delay_hours":24}'],
        'funnel_edit_cta'      => ['label' => 'Funnel-CTA aendern', 'cost' => 0, 'data' => '{"step_id":0,"cta_text":"..."}'],
        // Landing Page Aktionen
        'page_edit_headline' => ['label' => 'Seiten-Headline aendern', 'cost' => 0, 'data' => '{"page_id":0,"headline":"..."}'],
        'page_edit_text'     => ['label' => 'Seiten-Text aendern', 'cost' => 0, 'data' => '{"section_id":0,"element_index":0,"text":"..."}'],
        'page_add_section'   => ['label' => 'Sektion einfuegen', 'cost' => 2, 'data' => '{"page_id":0,"section_type":"text|cta","content":"..."}'],
        // VSL-Aktionen
        'vsl_edit_headline' => ['label' => 'VSL-Headline aendern', 'cost' => 0, 'data' => '{"vsl_id":0,"headline":"..."}'],
        'vsl_edit_cta'      => ['label' => 'VSL-CTA aendern', 'cost' => 0, 'data' => '{"vsl_id":0,"cta_text":"...","cta_timestamp":300}'],
        // KI-Optimierung
        'ai_optimize_text'  => ['label' => 'Text KI-optimieren', 'cost' => 2, 'data' => '{"text":"...","goal":"conversion|engagement|clarity"}'],
        // Sonstige
        'improve_text'   => ['label' => 'Text verbessern', 'cost' => 1, 'data' => '{"text":"...","target":"CSS-Selektor"}'],
        'insert_section' => ['label' => 'Sektion einfuegen (Legacy)', 'cost' => 2, 'data' => '{"instruction":"..."}'],
        'analyze'        => ['label' => 'Seite analysieren', 'cost' => 2, 'data' => '{}'],
        'create_push'    => ['label' => 'Push erstellen', 'cost' => 1, 'data' => '{"title":"...","message":"..."}'],
        'suggest_course' => ['label' => 'Kurs empfehlen', 'cost' => 0, 'data' => '{}'],
        'create_lesson'  => ['label' => 'Lektion erstellen (Legacy)', 'cost' => 2, 'data' => '{"course_id":0,"title":"..."}'],
        'enroll'         => ['label' => 'In Kurs einschreiben', 'cost' => 0, 'data' => '{"course_id":0}'],
        'summarize'      => ['label' => 'Zusammenfassen', 'cost' => 1, 'data' => '{}'],
        'quiz'           => ['label' => 'Quiz starten', 'cost' => 0, 'data' => '{}'],
        'note'           => ['label' => 'Notiz erstellen', 'cost' => 0, 'data' => '{"text":"..."}'],
        'copy_link'      => ['label' => 'Link kopieren', 'cost' => 0, 'data' => '{}'],
        'export'         => ['label' => 'Daten exportieren', 'cost' => 1, 'data' => '{}'],
        'suggest_action' => ['label' => 'Handlung vorschlagen', 'cost' => 0, 'data' => '{}'],
        'edit_page'      => ['label' => 'Seite bearbeiten (Legacy)', 'cost' => 2, 'data' => '{"changes":[]}'],
    ];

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
            $lines[] = "  - {$key}: {$a['label']} ({$cost}) — Daten: {$a['data']}";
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
        $lines[] = "- Bei Content-Aenderungen: Zeige dem Admin VORHER was du aendern wuerdest.";
        $lines[] = "- Nutze IDs aus den Plattform-Daten (content_performance, courses, webinars).";

        return implode("\n", $lines);
    }

    /**
     * Gibt die Content-Aktionen als can_do-String zurueck.
     * Wird fuer Admin-Seiten automatisch zusammengebaut.
     */
    public static function getContentActions(string $pageType = ''): string
    {
        $actions = match ($pageType) {
            'courses', 'course_detail' => 'course_add_module,course_add_lesson,course_edit_title,ai_optimize_text,analyze',
            'webinars', 'webinar_detail' => 'webinar_edit_script,webinar_edit_cta,webinar_edit_title,ai_optimize_text,analyze',
            'funnels', 'funnel_detail' => 'funnel_edit_headline,funnel_add_email,funnel_edit_cta,ai_optimize_text,analyze',
            'landing_pages', 'page_detail' => 'page_edit_headline,page_edit_text,page_add_section,ai_optimize_text,analyze',
            'vsls', 'vsl_detail' => 'vsl_edit_headline,vsl_edit_cta,ai_optimize_text,analyze',
            default => 'ai_optimize_text,analyze,navigate',
        };
        return $actions;
    }

    public static function isValidAction(string $action): bool
    {
        return isset(self::VA_ACTIONS[$action]);
    }

    public static function getActionCost(string $action): int
    {
        return self::VA_ACTIONS[$action]['cost'] ?? 0;
    }
}

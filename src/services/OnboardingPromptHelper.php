<?php
/**
 * glulando.de — Onboarding Prompt Helper v1.0
 * Liefert einen Prompt-Block fuer die Bubble
 * wenn der Member gerade im 7-Tage-Onboarding ist.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class OnboardingPromptHelper
{
    /**
     * Prompt-Block fuer Members im Onboarding.
     * Returnt leer wenn nicht im Onboarding.
     */
    public static function getPromptBlock(int $userId, int $wid): string
    {
        $db = Database::getInstance();

        // Pruefen ob Member in den letzten 8 Tagen registriert wurde
        $user = $db->queryOne(
            "SELECT created_at, DATEDIFF(NOW(), created_at) + 1 as day_num FROM users WHERE id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 8 DAY)",
            [$userId]
        );
        if (!$user) return '';

        $dayNum = min(7, max(1, (int)$user->day_num));

        // Abgeschlossene Steps
        $steps = $db->query(
            "SELECT day_number, step_type, completed_at FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? ORDER BY day_number",
            [$wid, $userId]
        );

        $completedDays = [];
        foreach ($steps as $s) {
            if ($s->completed_at) $completedDays[] = (int)$s->day_number;
        }

        // Intro-Text aus Session-Context (Tag 3)
        $introText = '';
        if ($dayNum === 3) {
            try {
                $session = new SessionContextService();
                $ctx = $session->get($userId, $wid, 'onboarding_intro_text');
                if ($ctx && !empty($ctx['text'])) {
                    $introText = "\nVorbereiteter Vorstellungstext: \"{$ctx['text']}\"";
                    $introText .= "\nBiete an den Text anzupassen oder direkt zu posten.";
                }
            } catch (\Exception $e) {}
        }

        $dayTips = [
            1 => 'Begruesse den Member, frage nach Ziel/Nische/Erfahrung. Speichere als Memory.',
            2 => 'Empfehle die erste Lektion. Motiviere zum Start.',
            3 => 'Hilf bei der Community-Vorstellung. Biete den vorbereiteten Text an.' . $introText,
            4 => 'Biete ein Quiz an. Ermutige bei richtiger Antwort.',
            5 => 'Feiere den Streak! Zeige Fortschritt. Motiviere.',
            6 => 'Schlage einen Buddy vor oder ermutige Community-Austausch.',
            7 => 'Zeige den Wochen-Report. Feiere Erfolge. Empfehle naechste Schritte.',
        ];

        $lines = [
            "ONBOARDING: Member ist an Tag {$dayNum}/7.",
            "Abgeschlossene Tage: " . (empty($completedDays) ? 'keine' : implode(', ', $completedDays)),
            "Heutiger Fokus: " . ($dayTips[$dayNum] ?? 'Unterstuetze den Member.'),
            "Sei besonders freundlich und hilfsbereit — neue Members brauchen extra Aufmerksamkeit.",
        ];

        return implode("\n", $lines);
    }
}

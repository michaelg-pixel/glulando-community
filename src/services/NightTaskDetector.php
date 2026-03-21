<?php
/**
 * NightTaskDetector v1.0
 * Erkennt "ueber Nacht"-Anfragen im Chat und queued automatisch Tasks.
 * 
 * Wird im ChatController aufgerufen BEVOR die AI-Response generiert wird.
 * Wenn ein Nacht-Task erkannt wird, wird er eingeplant und eine
 * Bestaetigungsnachricht zurueckgegeben (kein AI-Call noetig).
 *
 * Patterns: "ueber nacht", "bis morgen", "heute nacht", "morgen frueh",
 *           "waehrend ich schlafe", "nacht-analyse", "nachtaufgabe"
 */

namespace Glulando\Services;

class NightTaskDetector
{
    private static array $patterns = [
        'ueber nacht', 'uber nacht', 'heute nacht', 'bis morgen',
        'morgen frueh', 'morgen früh', 'waehrend ich schlafe',
        'nacht-analyse', 'nachtaufgabe', 'overnight', 'im schlaf',
    ];

    private static array $taskKeywords = [
        'analyze_page'    => ['seite analysier', 'salespage analysier', 'page analysier', 'landingpage analysier', 'conversion check', 'optimier'],
        'content_draft'   => ['content erstell', 'post erstell', 'entwuerf', 'entwürf', 'content-ideen', 'texte schreib', 'beitraege'],
        'churn_check'     => ['inaktiv', 'churn', 'members pruef', 'wer ist weg', 'rueckhol', 'rückhol', 'abwander'],
        'weekly_report'   => ['wochen-report', 'wochenbericht', 'wochenreport', 'kennzahlen', 'zusammenfassung der woche'],
        'credit_forecast' => ['credit-prognose', 'credit prognose', 'credits reichen', 'verbrauchsprognose', 'guthaben prognose'],
        'rag_gap_scan'    => ['wissensluecken', 'wissenslücken', 'was fehlt', 'rag scan', 'themen fehlen', 'content luecken'],
    ];

    /**
     * Prueft ob die Nachricht einen Nacht-Task enthaelt.
     * Gibt Task-Daten oder null zurueck.
     */
    public static function detect(string $message, int $wid, int $userId, array $context = []): ?array
    {
        $lower = mb_strtolower($message);

        // Muss ein Nacht-Pattern enthalten
        $isNight = false;
        foreach (self::$patterns as $p) {
            if (str_contains($lower, $p)) { $isNight = true; break; }
        }
        if (!$isNight) return null;

        // Task-Typ erkennen
        $taskType = self::detectTaskType($lower, $context);
        if (!$taskType) return null;

        // Task-Input bauen
        $input = self::buildInput($taskType, $lower, $context);

        // Credit-Schaetzung
        $creditMap = [
            'analyze_page' => 2, 'content_draft' => 3, 'churn_check' => 2,
            'weekly_report' => 2, 'credit_forecast' => 0, 'rag_gap_scan' => 2,
        ];
        $estCredits = $creditMap[$taskType] ?? 2;

        // Task queuen
        $svc = new AgentTaskService();
        $taskId = $svc->queue($wid, $userId, $taskType, $input, null, $estCredits);

        if (!$taskId) {
            return ['queued' => false, 'reason' => 'credits_or_limit'];
        }

        return [
            'queued' => true,
            'task_id' => $taskId,
            'task_type' => $taskType,
            'estimated_credits' => $estCredits,
            'response' => self::buildConfirmation($taskType, $estCredits),
        ];
    }

    private static function detectTaskType(string $lower, array $ctx): ?string
    {
        foreach (self::$taskKeywords as $type => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lower, $kw)) return $type;
            }
        }

        // Kontext-basierte Erkennung
        $pageType = $ctx['type'] ?? '';
        if (in_array($pageType, ['landing_page', 'vsl'])) return 'analyze_page';
        if ($pageType === 'community') return 'content_draft';
        if ($pageType === 'courses') return 'churn_check';
        if ($pageType === 'credits') return 'credit_forecast';

        // Generischer Fallback: Wenn "analysier" vorkommt
        if (str_contains($lower, 'analysier')) return 'analyze_page';
        if (str_contains($lower, 'report')) return 'weekly_report';

        return null;
    }

    private static function buildInput(string $type, string $msg, array $ctx): array
    {
        $input = ['original_message' => mb_substr($msg, 0, 500)];

        if ($type === 'analyze_page') {
            $input['page_slug'] = $ctx['page_slug'] ?? '';
            // page_id aus Slug aufloesen falls vorhanden
            if (!empty($ctx['page_slug'])) {
                try {
                    $db = \Glulando\Core\Database::getInstance();
                    $wid = $GLOBALS['webapp_id'] ?? 0;
                    $page = $db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$ctx['page_slug'], $wid]);
                    if ($page) $input['page_id'] = (int)$page->id;
                } catch (\Throwable $e) {}
            }
        }

        if ($type === 'content_draft') {
            // Thema aus Nachricht extrahieren
            if (preg_match('/(?:ueber|zu|fuer|zum thema)\s+["\']?([^"\'\.!?]{3,60})/i', $msg, $m)) {
                $input['topic'] = trim($m[1]);
            }
            $input['content_type'] = 'post';
            $input['count'] = 3;
        }

        if ($type === 'churn_check') {
            $input['inactive_days'] = 7;
            if (preg_match('/(\d+)\s*tag/i', $msg, $m)) {
                $input['inactive_days'] = min(30, max(2, (int)$m[1]));
            }
        }

        return $input;
    }

    private static function buildConfirmation(string $type, int $credits): string
    {
        $labels = [
            'analyze_page' => 'Seitenanalyse mit Optimierungsvorschlaegen',
            'content_draft' => 'Content-Entwuerfe',
            'churn_check' => 'Churn-Check (inaktive Members + Rueckhol-Nachrichten)',
            'weekly_report' => 'Wochen-Report mit Kennzahlen',
            'credit_forecast' => 'Credit-Verbrauchsprognose',
            'rag_gap_scan' => 'Wissensluecken-Scan (haeufige Fragen vs. vorhandener Content)',
        ];

        $label = $labels[$type] ?? $type;
        $creditInfo = $credits > 0 ? " ({$credits} Credits)" : ' (kostenlos)';

        return "Alles klar, ich erledige das ueber Nacht! "
             . "Aufgabe: **{$label}**{$creditInfo}. "
             . "Morgen frueh findest du das Ergebnis hier in der Bubble — "
             . "ich zeige es dir als Gold-Briefing an.";
    }
}

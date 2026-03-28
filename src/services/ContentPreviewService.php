<?php
/**
 * ContentPreviewService v1.0
 * Step 5: Admin-Preview mit Edit-Loop.
 *
 * Admin sieht jeden Abschnitt einzeln, kann:
 * - "OK" → weiter zum naechsten
 * - "Ueberarbeiten" → KI regeneriert NUR diesen Teil
 * - "Ton aendern" → KI passt Tonalitaet an
 * - "Kuerzer/Laenger" → KI passt Laenge an
 *
 * Zustand wird in content_generation_previews gespeichert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentPreviewService
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    /**
     * Erstellt eine Preview-Session fuer einen Kurs oder ein Webinar.
     * Gibt preview_id zurueck — Admin navigiert dann Schritt fuer Schritt.
     */
    public function createPreview(string $type, array $structure, array $context): int
    {
        $sections = $this->extractSections($type, $structure);

        return $this->db->insert(
            "INSERT INTO content_generation_previews
             (webapp_id, content_type, structure_data, context_data, sections, current_step,
              total_steps, status, created_at)
             VALUES (?, ?, ?, ?, ?, 0, ?, 'active', NOW())",
            [
                $this->webappId,
                $type,
                json_encode($structure, JSON_UNESCAPED_UNICODE),
                json_encode($context, JSON_UNESCAPED_UNICODE),
                json_encode($sections, JSON_UNESCAPED_UNICODE),
                count($sections),
            ]
        );
    }

    /**
     * Holt den aktuellen Preview-Zustand fuer den Admin.
     */
    public function getPreviewState(int $previewId): ?array
    {
        $preview = $this->db->queryOne(
            "SELECT * FROM content_generation_previews WHERE id = ? AND webapp_id = ?",
            [$previewId, $this->webappId]
        );
        if (!$preview) return null;

        $sections = json_decode($preview->sections, true) ?: [];
        $step = (int)$preview->current_step;

        return [
            'preview_id' => $previewId,
            'type' => $preview->content_type,
            'current_step' => $step,
            'total_steps' => (int)$preview->total_steps,
            'status' => $preview->status,
            'current_section' => $sections[$step] ?? null,
            'progress_percent' => $preview->total_steps > 0
                ? round(($step / $preview->total_steps) * 100) : 0,
            'sections_summary' => array_map(fn($s) => [
                'title' => $s['title'] ?? '',
                'status' => $s['status'] ?? 'pending',
            ], $sections),
        ];
    }

    /**
     * Admin-Aktion auf einen Abschnitt.
     * @param string $action approve|regenerate|adjust_tone|adjust_length|edit_manual
     */
    public function handleAction(int $previewId, string $action, array $params = []): array
    {
        $preview = $this->db->queryOne(
            "SELECT * FROM content_generation_previews WHERE id = ? AND webapp_id = ?",
            [$previewId, $this->webappId]
        );
        if (!$preview) return ['success' => false, 'error' => 'Preview nicht gefunden'];

        $sections = json_decode($preview->sections, true) ?: [];
        $step = (int)$preview->current_step;
        $context = json_decode($preview->context_data, true) ?: [];

        if ($step >= count($sections)) {
            return ['success' => false, 'error' => 'Alle Abschnitte bereits bearbeitet'];
        }

        $section = &$sections[$step];

        switch ($action) {
            case 'approve':
                $section['status'] = 'approved';
                $nextStep = $step + 1;
                $status = $nextStep >= count($sections) ? 'completed' : 'active';
                $this->updatePreview($previewId, $sections, $nextStep, $status);
                return ['success' => true, 'action' => 'approved', 'next_step' => $nextStep];

            case 'regenerate':
                $feedback = $params['feedback'] ?? 'Bitte ueberarbeite diesen Abschnitt.';
                $newContent = $this->regenerateSection($section, $feedback, $context, $preview->content_type);
                if ($newContent) {
                    $section['content'] = $newContent;
                    $section['status'] = 'regenerated';
                    $section['iterations'] = ($section['iterations'] ?? 0) + 1;
                    $this->updatePreview($previewId, $sections, $step, 'active');
                    return ['success' => true, 'action' => 'regenerated', 'new_content' => $newContent];
                }
                return ['success' => false, 'error' => 'Regenerierung fehlgeschlagen'];

            case 'adjust_tone':
                $tone = $params['tone'] ?? 'professioneller';
                $adjusted = $this->adjustContent($section, "Aendere die Tonalitaet zu: {$tone}", $context);
                if ($adjusted) {
                    $section['content'] = $adjusted;
                    $section['status'] = 'adjusted';
                    $this->updatePreview($previewId, $sections, $step, 'active');
                    return ['success' => true, 'action' => 'tone_adjusted', 'new_content' => $adjusted];
                }
                return ['success' => false, 'error' => 'Tonanpassung fehlgeschlagen'];

            case 'adjust_length':
                $direction = $params['direction'] ?? 'shorter';
                $instruction = $direction === 'shorter'
                    ? 'Kuerze den Text um ca. 30% — behalte die Kernaussagen.'
                    : 'Erweitere den Text um ca. 30% — fuege Beispiele und Details hinzu.';
                $adjusted = $this->adjustContent($section, $instruction, $context);
                if ($adjusted) {
                    $section['content'] = $adjusted;
                    $section['status'] = 'adjusted';
                    $this->updatePreview($previewId, $sections, $step, 'active');
                    return ['success' => true, 'action' => 'length_adjusted', 'new_content' => $adjusted];
                }
                return ['success' => false, 'error' => 'Laengenanpassung fehlgeschlagen'];

            case 'edit_manual':
                $section['content'] = $params['content'] ?? $section['content'];
                $section['status'] = 'manually_edited';
                $this->updatePreview($previewId, $sections, $step, 'active');
                return ['success' => true, 'action' => 'manually_edited'];

            default:
                return ['success' => false, 'error' => "Unbekannte Aktion: {$action}"];
        }
    }

    /**
     * Finalisiert die Preview — alle approved Sections werden zum fertigen Content.
     */
    public function finalize(int $previewId): array
    {
        $preview = $this->db->queryOne(
            "SELECT * FROM content_generation_previews WHERE id = ? AND webapp_id = ?",
            [$previewId, $this->webappId]
        );
        if (!$preview) return ['success' => false, 'error' => 'Preview nicht gefunden'];

        $sections = json_decode($preview->sections, true) ?: [];
        $finalContent = [];
        foreach ($sections as $s) {
            $finalContent[] = [
                'title' => $s['title'] ?? '',
                'content' => $s['content'] ?? '',
                'type' => $s['type'] ?? '',
            ];
        }

        $this->db->execute(
            "UPDATE content_generation_previews SET status = 'finalized', finalized_at = NOW(),
             final_content = ? WHERE id = ?",
            [json_encode($finalContent, JSON_UNESCAPED_UNICODE), $previewId]
        );

        return ['success' => true, 'sections' => $finalContent];
    }

    // ═══════════════════════════════════════════════════════════

    private function extractSections(string $type, array $structure): array
    {
        $sections = [];

        if ($type === 'webinar') {
            foreach ($structure['sections'] ?? [] as $s) {
                $sections[] = [
                    'title' => $s['title'] ?? '',
                    'type' => $s['type'] ?? '',
                    'content' => '', // wird per Schritt generiert
                    'goal' => $s['goal'] ?? '',
                    'key_points' => $s['key_points'] ?? [],
                    'status' => 'pending',
                    'iterations' => 0,
                ];
            }
        } else {
            foreach ($structure['modules'] ?? [] as $mod) {
                foreach ($mod['lessons'] ?? [] as $lesson) {
                    $sections[] = [
                        'title' => $lesson['title'] ?? '',
                        'type' => $mod['type'] ?? 'wissen',
                        'module_title' => $mod['title'] ?? '',
                        'micro_result' => $mod['micro_result'] ?? '',
                        'content' => '',
                        'status' => 'pending',
                        'iterations' => 0,
                    ];
                }
            }
        }

        return $sections;
    }

    private function regenerateSection(array $section, string $feedback, array $ctx, string $type): ?string
    {
        $system = "Ueberarbeite diesen {$type}-Abschnitt basierend auf dem Admin-Feedback.
Behalte die Kernaussage bei, verbessere was kritisiert wurde.
Antworte NUR mit dem ueberarbeiteten Text.";

        $user = "ABSCHNITT: {$section['title']}\n"
            . (!empty($section['content']) ? "AKTUELLER TEXT:\n{$section['content']}\n\n" : '')
            . "ADMIN-FEEDBACK:\n{$feedback}";

        return $this->callAi($system, $user);
    }

    private function adjustContent(array $section, string $instruction, array $ctx): ?string
    {
        $system = "Passe den folgenden Text an. Antworte NUR mit dem angepassten Text.";
        $user = "TEXT:\n{$section['content']}\n\nANWEISUNG:\n{$instruction}";
        return $this->callAi($system, $user);
    }

    private function callAi(string $system, string $user): ?string
    {
        $providers = [];
        $slugs = ['gemini' => 'gemini-2.0-flash', 'openai' => 'gpt-4o-mini'];
        foreach ($slugs as $slug => $model) {
            $key = IntegrationKeyHelper::getKeySafe($slug, $this->webappId);
            if (!empty($key)) $providers[] = ['name' => $slug, 'key' => $key, 'model' => $model];
        }
        foreach ($providers as $p) {
            $result = AiService::callProviderRaw($p['name'], $p['key'], $p['model'], $system, $user);
            if (!empty($result['content'])) return $result['content'];
        }
        return null;
    }

    private function updatePreview(int $id, array $sections, int $step, string $status): void
    {
        $this->db->execute(
            "UPDATE content_generation_previews SET sections = ?, current_step = ?, status = ?, updated_at = NOW() WHERE id = ?",
            [json_encode($sections, JSON_UNESCAPED_UNICODE), $step, $status, $id]
        );
    }
}

<?php
/**
 * WebinarGeneratorV2 v1.0
 * Orchestrator: Verbindet alle 6 Steps mit der bestehenden WebinarVideoPipeline.
 *
 * Flow:
 *   1. Admin gibt Kontext → RAG + Examples werden geladen
 *   2. Webinar-Struktur generieren (Conversion-Framework) → Self-Review
 *   3. Preview-Session → Admin prueft/editiert Abschnitte
 *   4. Pro Abschnitt: Skript generieren → Review → Preview
 *   5. Finalize → Skript in webinar_scripts speichern → Pipeline starten
 *   6. Performance tracken
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarGeneratorV2
{
    private Database $db;
    private int $webappId;
    private int $userId;

    public function __construct(int $webappId, int $userId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
        $this->userId = $userId;
    }

    /**
     * Phase 1: Webinar-Struktur generieren + Review + Preview.
     */
    public function generateStructure(array $input): array
    {
        $topic = $input['topic'] ?? '';
        $niche = $input['niche'] ?? $this->resolveNiche();

        // Step 2: RAG
        $ragCtx = ContentRagEnricher::getContextForPrompt($this->webappId, $topic, 'webinar');

        // Step 3: Nischen-Examples
        $examples = NicheExampleLibrary::getExamples($niche, 'webinar');

        // Step 6: Datenbasierte Insights
        $tracker = new ContentConversionTracker();
        $insights = $tracker->getInsightsForPrompt($niche, 'webinar');

        // Step 1: Prompt
        $ctx = array_merge($input, [
            'niche' => $niche,
            'rag_context' => $ragCtx,
            'examples' => $examples . ($insights ? "\n\n{$insights}" : ''),
        ]);
        $prompt = ContentPromptTemplates::webinarStructure($ctx);

        $structure = AiServiceHelper::callJson($this->webappId, $prompt['system'], $prompt['user']);

        if (!$structure) {
            return ['success' => false, 'error' => 'Webinar-Struktur konnte nicht generiert werden.'];
        }

        // Step 4: Self-Review (Conversion-Kriterien)
        $reviewer = new ContentSelfReviewer($this->webappId);
        $review = $reviewer->reviewWebinarStructure($structure, $ctx);

        if (!empty($review['improved'])) {
            $structure = $review['improved'];
        }

        // Step 5: Preview-Session
        $preview = new ContentPreviewService($this->webappId);
        $previewId = $preview->createPreview('webinar', $structure, $ctx);

        return [
            'success' => true,
            'preview_id' => $previewId,
            'structure' => $structure,
            'review' => [
                'score' => $review['score'],
                'passed' => $review['passed'],
                'strengths' => $review['strengths'] ?? [],
                'weaknesses' => $review['weaknesses'] ?? [],
                'iterated' => $review['iterated'] ?? false,
            ],
            'conversion_tips' => [
                'cta_reveal' => $structure['cta_reveal_minute'] ?? null,
                'duration' => $structure['duration_min'] ?? null,
                'scarcity' => $structure['scarcity'] ?? null,
            ],
        ];
    }

    /**
     * Phase 2: Skript fuer einen Webinar-Abschnitt generieren.
     */
    public function generateSection(int $previewId, array $extra = []): array
    {
        $preview = new ContentPreviewService($this->webappId);
        $state = $preview->getPreviewState($previewId);
        if (!$state) return ['success' => false, 'error' => 'Preview nicht gefunden'];

        $section = $state['current_section'];
        if (!$section) return ['success' => false, 'error' => 'Kein Abschnitt verfuegbar'];

        $niche = $this->resolveNiche();
        $ragCtx = ContentRagEnricher::getContextForPrompt(
            $this->webappId, $section['title'] ?? '', 'webinar'
        );

        $ctx = array_merge($extra, [
            'webinar_title' => $extra['webinar_title'] ?? '',
            'section_type' => $section['type'] ?? '',
            'section_title' => $section['title'] ?? '',
            'goal' => $section['goal'] ?? '',
            'key_points' => $section['key_points'] ?? [],
            'emotional_trigger' => $section['emotional_trigger'] ?? '',
            'rag_context' => $ragCtx,
        ]);

        $prompt = ContentPromptTemplates::webinarSection($ctx);
        $result = AiServiceHelper::callRaw($this->webappId, $prompt['system'], $prompt['user'], 0.7, 6000);

        if (!$result['success']) {
            return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen'];
        }

        $script = $result['content'];

        // Self-Review
        $reviewer = new ContentSelfReviewer($this->webappId);
        $review = $reviewer->reviewScript($script, 'webinar', ['niche' => $niche]);

        if (!empty($review['improved_script'])) {
            $script = $review['improved_script'];
        }

        // In Preview speichern
        $preview->handleAction($previewId, 'edit_manual', ['content' => $script]);

        return [
            'success' => true,
            'script' => $script,
            'review_score' => $review['score'],
            'review_passed' => $review['passed'],
            'section_type' => $section['type'] ?? '',
        ];
    }

    /**
     * Phase 3: Finalisieren → webinar_scripts speichern → Video-Pipeline starten.
     */
    public function finalizeAndRender(int $previewId, int $webinarId): array
    {
        $preview = new ContentPreviewService($this->webappId);
        $finalized = $preview->finalize($previewId);

        if (!$finalized['success']) return $finalized;

        // Gesamtskript zusammenbauen (mit ## Abschnittstiteln fuer Pipeline-Split)
        $fullScript = '';
        $outline = [];
        foreach ($finalized['sections'] as $section) {
            $title = $section['title'] ?? 'Abschnitt';
            $fullScript .= "## {$title}\n\n{$section['content']}\n\n";
            $outline[] = ['title' => $title, 'type' => $section['type'] ?? ''];
        }

        // In webinar_scripts speichern
        $existing = $this->db->queryOne(
            "SELECT id FROM webinar_scripts WHERE webinar_id = ?", [$webinarId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE webinar_scripts SET script_text = ?, script_outline = ?, updated_at = NOW() WHERE webinar_id = ?",
                [trim($fullScript), json_encode($outline), $webinarId]
            );
        } else {
            $this->db->insert(
                "INSERT INTO webinar_scripts (webinar_id, script_text, script_outline, created_at) VALUES (?, ?, ?, NOW())",
                [$webinarId, trim($fullScript), json_encode($outline)]
            );
        }

        // Struktur-Daten fuer CTA-Timing etc. im Webinar updaten
        $previewData = $this->db->queryOne(
            "SELECT structure_data FROM content_generation_previews WHERE id = ?", [$previewId]
        );
        $structure = json_decode($previewData->structure_data ?? '{}', true);

        if (!empty($structure['cta_reveal_minute'])) {
            $ctaSecond = (int)$structure['cta_reveal_minute'] * 60;
            $this->db->execute(
                "UPDATE webinars SET cta_reveal_at_second = ? WHERE id = ? AND cta_reveal_at_second IS NULL",
                [$ctaSecond, $webinarId]
            );
        }

        // Bestehende WebinarVideoPipeline starten
        $pipeline = new WebinarVideoPipeline($webinarId);
        $result = $pipeline->run();

        // Step 6: Performance tracken
        if ($result['success']) {
            $tracker = new ContentConversionTracker();
            $tracker->trackWebinar($webinarId, $this->webappId, $structure);
        }

        return $result;
    }

    /**
     * Convenience: Preview-Aktionen weiterleiten.
     */
    public function previewAction(int $previewId, string $action, array $params = []): array
    {
        $preview = new ContentPreviewService($this->webappId);
        return $preview->handleAction($previewId, $action, $params);
    }

    public function getPreviewState(int $previewId): ?array
    {
        $preview = new ContentPreviewService($this->webappId);
        return $preview->getPreviewState($previewId);
    }

    private function resolveNiche(): string
    {
        $wa = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$this->webappId]);
        return strtolower(trim($wa->niche ?? 'general'));
    }
}

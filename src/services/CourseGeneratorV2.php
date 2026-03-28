<?php
/**
 * CourseGeneratorV2 v1.0
 * Orchestrator: Verbindet alle 6 Steps mit der bestehenden CourseGeneratorPipeline.
 *
 * Flow:
 *   1. Admin gibt Kontext → RAG + Examples werden geladen
 *   2. Struktur generieren → Self-Review → Auto-Iteration
 *   3. Preview-Session erstellen → Admin prueft/editiert
 *   4. Pro Lektion: Skript generieren → Review → Preview
 *   5. Finalize → bestehende Pipeline (TTS + Render + Upload)
 *   6. Performance tracken
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseGeneratorV2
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
     * Phase 1: Struktur generieren + Review + Preview erstellen.
     * Gibt preview_id zurueck — Admin navigiert dann Step by Step.
     */
    public function generateStructure(array $input): array
    {
        $topic = $input['topic'] ?? '';
        $niche = $input['niche'] ?? $this->resolveNiche();

        // Step 2: RAG — Admin-eigenen Content holen
        $ragCtx = ContentRagEnricher::getContextForPrompt($this->webappId, $topic, 'course');

        // Step 3: Nischen-Examples holen
        $examples = NicheExampleLibrary::getExamples($niche, 'course');

        // Step 6: Datenbasierte Insights (wenn vorhanden)
        $tracker = new ContentConversionTracker();
        $insights = $tracker->getInsightsForPrompt($niche, 'course');

        // Step 1: Prompt zusammenbauen
        $ctx = array_merge($input, [
            'niche' => $niche,
            'rag_context' => $ragCtx,
            'examples' => $examples . ($insights ? "\n\n{$insights}" : ''),
        ]);
        $prompt = ContentPromptTemplates::courseStructure($ctx);

        // KI aufrufen
        $structure = AiServiceHelper::callJson($this->webappId, $prompt['system'], $prompt['user']);

        if (!$structure) {
            return ['success' => false, 'error' => 'Kursstruktur konnte nicht generiert werden.'];
        }

        // Step 4: Self-Review
        $reviewer = new ContentSelfReviewer($this->webappId);
        $review = $reviewer->reviewCourseStructure($structure, $ctx);

        // Bei Auto-Iteration: verbesserte Version nutzen
        if (!empty($review['improved'])) {
            $structure = $review['improved'];
        }

        // Step 5: Preview-Session erstellen
        $preview = new ContentPreviewService($this->webappId);
        $previewId = $preview->createPreview('course', $structure, $ctx);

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
            'rag_sources' => !empty($ragCtx) ? 'Admin-Content gefunden' : 'Kein eigener Content',
        ];
    }

    /**
     * Phase 2: Skript fuer eine einzelne Lektion generieren.
     * Wird pro Lektion aufgerufen — Admin sieht Ergebnis in Preview.
     */
    public function generateLesson(int $previewId, int $stepIndex, array $extra = []): array
    {
        $preview = new ContentPreviewService($this->webappId);
        $state = $preview->getPreviewState($previewId);
        if (!$state) return ['success' => false, 'error' => 'Preview nicht gefunden'];

        $section = $state['current_section'];
        if (!$section) return ['success' => false, 'error' => 'Kein Abschnitt verfuegbar'];

        $topic = $section['module_title'] ?? $section['title'] ?? '';
        $niche = $this->resolveNiche();

        // RAG fuer diese spezifische Lektion
        $ragCtx = ContentRagEnricher::getContextForPrompt($this->webappId, $topic, 'course');

        $ctx = array_merge($extra, [
            'course_title' => $state['type'] ?? '',
            'module_title' => $section['module_title'] ?? '',
            'lesson_title' => $section['title'] ?? '',
            'micro_result' => $section['micro_result'] ?? '',
            'rag_context' => $ragCtx,
        ]);

        $prompt = ContentPromptTemplates::courseLesson($ctx);
        $result = AiServiceHelper::callRaw($this->webappId, $prompt['system'], $prompt['user'], 0.7, 6000);

        if (!$result['success']) {
            return ['success' => false, 'error' => 'Skript-Generierung fehlgeschlagen'];
        }

        $script = $result['content'];

        // Self-Review
        $reviewer = new ContentSelfReviewer($this->webappId);
        $review = $reviewer->reviewScript($script, 'course', ['niche' => $niche]);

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
        ];
    }

    /**
     * Phase 3: Finalisieren + bestehende Pipeline starten.
     * Nimmt alle approved Sections und startet TTS + Render.
     */
    public function finalizeAndRender(int $previewId, array $renderConfig = []): array
    {
        $preview = new ContentPreviewService($this->webappId);
        $finalized = $preview->finalize($previewId);

        if (!$finalized['success']) {
            return $finalized;
        }

        // Sections in das Format der bestehenden Pipeline umwandeln
        $chapters = [];
        foreach ($finalized['sections'] as $i => $section) {
            $chapters[] = [
                'title' => $section['title'],
                'script' => $section['content'],
            ];
        }

        // Preview-Daten fuer Pipeline-Input holen
        $previewData = $this->db->queryOne(
            "SELECT structure_data, context_data FROM content_generation_previews WHERE id = ?",
            [$previewId]
        );
        $structure = json_decode($previewData->structure_data ?? '{}', true);
        $context = json_decode($previewData->context_data ?? '{}', true);

        // Bestehende CourseGeneratorPipeline nutzen
        $voiceProvider = $renderConfig['voice_provider'] ?? 'google';
        $voiceConfig = $renderConfig['voice_config'] ?? [];

        $pipeline = new CourseGeneratorPipeline(
            $this->webappId, $this->userId, $voiceProvider, $voiceConfig
        );

        $pipelineInput = [
            'topic' => $structure['title'] ?? $context['topic'] ?? 'Kurs',
            'chapters' => count($chapters),
            'level' => $context['level'] ?? 'beginner',
            'niche' => $context['niche'] ?? '',
            'outline' => array_map(fn($c) => ['title' => $c['title']], $chapters),
            '_prescripted' => true,
            '_scripts' => $chapters,
        ];

        $result = $pipeline->execute($pipelineInput);

        // Step 6: Performance tracken
        if ($result['success'] && !empty($result['course_id'])) {
            $tracker = new ContentConversionTracker();
            $tracker->trackCourse($result['course_id'], $this->webappId, $structure);
        }

        return $result;
    }

    /**
     * Convenience: Admin-Preview-Aktion weiterleiten.
     */
    public function previewAction(int $previewId, string $action, array $params = []): array
    {
        $preview = new ContentPreviewService($this->webappId);
        return $preview->handleAction($previewId, $action, $params);
    }

    /**
     * Preview-Status abrufen.
     */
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

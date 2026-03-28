<?php
/**
 * ContentRagEnricher v1.1
 * Step 2: Nischen-RAG — Admin-eigener Content + Plattform-Learnings.
 *
 * v1.1: + Plattform-Learnings aus Qdrant (Gewinner-Muster aller Admins)
 *
 * Quellen:
 *   1. Qdrant Admin-Dokumente (PDFs, Texte)
 *   2. Bestehende Kurs-/Webinar-Skripte
 *   3. Community-Posts (Tonalitaet)
 *   4. WebApp-Profil (Nische)
 *   5. NEU: Plattform-Learnings (was funktioniert in dieser Nische?)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentRagEnricher
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    public function enrich(string $topic, string $contentType = 'course', int $maxChunks = 5): array
    {
        $ragText = '';
        $sources = [];

        // 1. Qdrant-Vektorsuche (Admin-eigene Dokumente)
        $qdrantCtx = $this->searchQdrant($topic, $maxChunks);
        if (!empty($qdrantCtx['text'])) {
            $ragText .= "=== ADMIN-EIGENE DOKUMENTE ===\n" . $qdrantCtx['text'] . "\n\n";
            $sources = array_merge($sources, $qdrantCtx['sources']);
        }

        // 2. Bestehende Kurs-Skripte
        $existingContent = $this->getExistingContent($topic, $contentType);
        if (!empty($existingContent)) {
            $ragText .= "=== BESTEHENDER CONTENT DES ADMINS ===\n" . $existingContent . "\n\n";
            $sources[] = 'existing_courses';
        }

        // 3. Community-Posts des Admins (Tonalitaet)
        $posts = $this->getAdminPosts($topic, 3);
        if (!empty($posts)) {
            $ragText .= "=== ADMIN-SCHREIBSTIL (Community-Posts) ===\n" . $posts . "\n\n";
            $sources[] = 'community_posts';
        }

        // 4. WebApp-Profil
        $profile = $this->getWebappProfile();
        if (!empty($profile)) {
            $ragText .= "=== COMMUNITY-PROFIL ===\n" . $profile . "\n\n";
            $sources[] = 'webapp_profile';
        }

        // 5. Plattform-Learnings (was funktioniert in dieser Nische?)
        $niche = $this->resolveNiche();
        $learnings = $this->getPlatformLearnings($topic, $contentType, $niche);
        if (!empty($learnings)) {
            $ragText .= "=== DATENBASIERTE PLATTFORM-LEARNINGS ===\n" . $learnings . "\n\n";
            $sources[] = 'platform_learnings';
        }

        return [
            'context' => trim($ragText),
            'sources' => $sources,
            'chunks_found' => count($sources),
            'has_own_content' => !empty($qdrantCtx['text']) || !empty($existingContent),
            'has_learnings' => !empty($learnings),
        ];
    }

    /**
     * Plattform-Learnings: Was funktioniert in dieser Nische?
     * Zieht aus 2 Quellen:
     *   A) Qdrant "glulando_learnings" Collection (RAG-indexierte Gewinner)
     *   B) content_performance DB (direkte Statistiken)
     */
    private function getPlatformLearnings(string $topic, string $type, string $niche): string
    {
        $parts = [];

        // A) RAG-Learnings aus Qdrant
        $ragLearnings = PerformanceLearningService::getLearnings(
            "{$type} {$topic} {$niche}", $niche, 3
        );
        if (!empty($ragLearnings)) $parts[] = $ragLearnings;

        // B) Direkte DB-Insights
        $tracker = new ContentConversionTracker();
        $dbInsights = $tracker->getInsightsForPrompt($niche, $type);
        if (!empty($dbInsights)) $parts[] = $dbInsights;

        // C) Cross-Niche-Learnings (globale Erkenntnisse)
        $globalLearnings = PerformanceLearningService::getLearnings(
            "best practices {$type}", '', 2
        );
        if (!empty($globalLearnings)) $parts[] = $globalLearnings;

        return implode("\n\n", $parts);
    }

    private function searchQdrant(string $query, int $limit): array
    {
        try {
            $rag = new RagService($this->webappId);
            $results = $rag->search($query, $limit);
            if (empty($results)) return ['text' => '', 'sources' => []];

            $texts = []; $sources = [];
            foreach ($results as $r) {
                $text = $r['text'] ?? $r['payload']['text'] ?? '';
                if (empty($text)) continue;
                $source = $r['payload']['source'] ?? $r['payload']['filename'] ?? 'dokument';
                $texts[] = "({$source}): " . mb_substr($text, 0, 800);
                $sources[] = $source;
            }
            return ['text' => implode("\n\n", $texts), 'sources' => $sources];
        } catch (\Throwable $e) {
            return ['text' => '', 'sources' => []];
        }
    }

    private function getExistingContent(string $topic, string $type): string
    {
        if ($type === 'webinar') {
            $scripts = $this->db->query(
                "SELECT ws.script_text, w.title FROM webinar_scripts ws
                 JOIN webinars w ON w.id = ws.webinar_id
                 WHERE w.webapp_id = ? AND ws.script_text IS NOT NULL
                 ORDER BY ws.id DESC LIMIT 2",
                [$this->webappId]
            );
        } else {
            $scripts = $this->db->query(
                "SELECT result, prompt FROM content_generation_jobs
                 WHERE webapp_id = ? AND content_type = 'course_complete' AND status = 'completed'
                 ORDER BY id DESC LIMIT 2",
                [$this->webappId]
            );
        }
        if (empty($scripts)) return '';

        $excerpts = [];
        foreach ($scripts as $s) {
            $text = $s->script_text ?? $s->result ?? '';
            if (empty($text)) continue;
            $excerpts[] = mb_substr($text, 0, 600) . '...';
        }
        return implode("\n---\n", $excerpts);
    }

    private function getAdminPosts(string $topic, int $limit): string
    {
        $webapp = $this->db->queryOne(
            "SELECT owner_user_id FROM webapps w JOIN tenants t ON t.id = w.tenant_id WHERE w.id = ?",
            [$this->webappId]
        );
        if (!$webapp) return '';

        $posts = $this->db->query(
            "SELECT content FROM community_posts
             WHERE webapp_id = ? AND user_id = ? AND content IS NOT NULL
             ORDER BY created_at DESC LIMIT ?",
            [$this->webappId, $webapp->owner_user_id, $limit]
        );
        if (empty($posts)) return '';

        $texts = [];
        foreach ($posts as $p) $texts[] = mb_substr($p->content, 0, 400);
        return implode("\n---\n", $texts);
    }

    private function getWebappProfile(): string
    {
        $wa = $this->db->queryOne(
            "SELECT name, description, niche, welcome_message FROM webapps WHERE id = ?",
            [$this->webappId]
        );
        if (!$wa) return '';

        $parts = [];
        if (!empty($wa->name)) $parts[] = "Community: {$wa->name}";
        if (!empty($wa->niche)) $parts[] = "Nische: {$wa->niche}";
        if (!empty($wa->description)) $parts[] = "Beschreibung: " . mb_substr($wa->description, 0, 300);
        if (!empty($wa->welcome_message)) $parts[] = "Willkommensnachricht: " . mb_substr($wa->welcome_message, 0, 200);
        return implode("\n", $parts);
    }

    private function resolveNiche(): string
    {
        $wa = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$this->webappId]);
        return strtolower(trim($wa->niche ?? 'general'));
    }

    public static function getContextForPrompt(int $webappId, string $topic, string $type = 'course'): string
    {
        $enricher = new self($webappId);
        $result = $enricher->enrich($topic, $type);
        return $result['context'];
    }
}

<?php
/**
 * ContentConversionTracker v1.1
 * Step 6: Branchen-spezifische Conversion-Daten.
 *
 * v1.1: + VSL + Funnel Tracking, erweiterte globalStats
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentConversionTracker
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function trackCourse(int $courseId, int $webappId, array $structureData): void
    {
        $niche = $this->resolveNiche($webappId);
        $moduleCount = count($structureData['modules'] ?? []);
        $hasMindet = false; $types = [];
        foreach ($structureData['modules'] ?? [] as $mod) {
            $type = $mod['type'] ?? 'wissen'; $types[] = $type;
            if ($type === 'mindset') $hasMindet = true;
        }
        try {
            $this->db->insert(
                "INSERT INTO content_performance (webapp_id, content_type, content_id, niche,
                 structure_signature, module_count, has_mindset_module, structure_types, created_at)
                 VALUES (?, 'course', ?, ?, ?, ?, ?, ?, NOW())",
                [$webappId, $courseId, $niche, $this->generateSignature($types),
                 $moduleCount, $hasMindet ? 1 : 0, json_encode($types)]
            );
        } catch (\Throwable $e) {}
    }

    public function trackWebinar(int $webinarId, int $webappId, array $structureData): void
    {
        $niche = $this->resolveNiche($webappId);
        $sectionCount = count($structureData['sections'] ?? []);
        $ctaMinute = (int)($structureData['cta_reveal_minute'] ?? 0);
        $duration = (int)($structureData['duration_min'] ?? 45);
        $ratio = $duration > 0 ? round($ctaMinute / $duration, 2) : 0.65;
        try {
            $this->db->insert(
                "INSERT INTO content_performance (webapp_id, content_type, content_id, niche,
                 structure_signature, module_count, content_pitch_ratio, cta_reveal_minute, created_at)
                 VALUES (?, 'webinar', ?, ?, ?, ?, ?, ?, NOW())",
                [$webappId, $webinarId, $niche, 'webinar_' . $sectionCount . 'sec',
                 $sectionCount, $ratio, $ctaMinute]
            );
        } catch (\Throwable $e) {}
    }

    /**
     * Trackt eine VSL nach Erstellung.
     */
    public function trackVsl(int $vslId, int $webappId, array $data = []): void
    {
        $niche = $this->resolveNiche($webappId);
        $style = $data['style'] ?? 'standard';
        $ctaMin = isset($data['cta_timestamp']) ? (int)($data['cta_timestamp'] / 60) : null;
        try {
            $this->db->insert(
                "INSERT INTO content_performance (webapp_id, content_type, content_id, niche,
                 structure_signature, cta_reveal_minute, created_at)
                 VALUES (?, 'vsl', ?, ?, ?, ?, NOW())",
                [$webappId, $vslId, $niche, 'vsl_' . $style, $ctaMin]
            );
        } catch (\Throwable $e) {}
    }

    /**
     * Trackt einen Funnel nach Erstellung.
     */
    public function trackFunnel(int $funnelId, int $webappId, array $data = []): void
    {
        $niche = $this->resolveNiche($webappId);
        $templateType = $data['template_type'] ?? 'custom';
        $stepCount = (int)($data['step_count'] ?? 0);
        try {
            $this->db->insert(
                "INSERT INTO content_performance (webapp_id, content_type, content_id, niche,
                 structure_signature, funnel_template_type, funnel_step_count, created_at)
                 VALUES (?, 'funnel', ?, ?, ?, ?, ?, NOW())",
                [$webappId, $funnelId, $niche, 'funnel_' . $templateType,
                 $templateType, $stepCount]
            );
        } catch (\Throwable $e) {}
    }

    public function updateMetrics(int $contentId, string $type, array $metrics): void
    {
        $sets = []; $params = [];
        foreach (['completion_rate','conversion_rate','avg_watch_percent'] as $f) {
            if (isset($metrics[$f])) { $sets[] = "{$f} = ?"; $params[] = (float)$metrics[$f]; }
        }
        if (isset($metrics['revenue'])) { $sets[] = 'revenue_generated = ?'; $params[] = (float)$metrics['revenue']; }
        if (isset($metrics['total_views'])) { $sets[] = 'total_views = ?'; $params[] = (int)$metrics['total_views']; }
        if (isset($metrics['total_leads'])) { $sets[] = 'total_leads = ?'; $params[] = (int)$metrics['total_leads']; }
        if (empty($sets)) return;
        $params[] = $contentId; $params[] = $type;
        $this->db->execute(
            "UPDATE content_performance SET " . implode(', ', $sets)
            . ", updated_at = NOW() WHERE content_id = ? AND content_type = ?", $params
        );
    }

    public function getBestStructures(string $niche, string $type = 'course', int $limit = 3): array
    {
        $results = $this->db->query(
            "SELECT structure_signature, structure_types, module_count,
                    funnel_template_type, funnel_step_count,
                    AVG(completion_rate) as avg_completion,
                    AVG(conversion_rate) as avg_conversion,
                    AVG(revenue_generated) as avg_revenue,
                    COUNT(*) as sample_size
             FROM content_performance
             WHERE niche = ? AND content_type = ?
               AND (completion_rate IS NOT NULL OR conversion_rate IS NOT NULL)
             GROUP BY structure_signature
             HAVING sample_size >= 3
             ORDER BY COALESCE(avg_conversion, 0) + COALESCE(avg_completion, 0) DESC
             LIMIT ?",
            [$niche, $type, $limit]
        );
        if (empty($results)) return [];

        return array_map(fn($r) => [
            'signature' => $r->structure_signature,
            'types' => json_decode($r->structure_types ?: '[]', true),
            'modules' => (int)$r->module_count,
            'template_type' => $r->funnel_template_type,
            'step_count' => (int)($r->funnel_step_count ?? 0),
            'avg_completion' => round((float)$r->avg_completion, 1),
            'avg_conversion' => round((float)$r->avg_conversion, 1),
            'avg_revenue' => round((float)($r->avg_revenue ?? 0), 2),
            'sample_size' => (int)$r->sample_size,
        ], $results);
    }

    public function getInsightsForPrompt(string $niche, string $type = 'course'): string
    {
        $best = $this->getBestStructures($niche, $type);
        if (empty($best)) return '';

        $label = match ($type) {
            'funnel' => 'Funnels', 'vsl' => 'VSLs', 'webinar' => 'Webinare', default => 'Kurse',
        };
        $lines = ["DATENBASIERTE INSIGHTS FUER {$niche} ({$label}):"];
        foreach ($best as $b) {
            $detail = match ($type) {
                'funnel' => "{$b['template_type']}, {$b['step_count']} Steps",
                'vsl' => $b['signature'],
                default => implode(' → ', $b['types'] ?: []),
            };
            $metrics = [];
            if ($b['avg_completion'] > 0) $metrics[] = "Completion: {$b['avg_completion']}%";
            if ($b['avg_conversion'] > 0) $metrics[] = "Conversion: {$b['avg_conversion']}%";
            if ($b['avg_revenue'] > 0) $metrics[] = "Avg Revenue: EUR {$b['avg_revenue']}";
            $lines[] = "- '{$b['signature']}' ({$detail}) | " . implode(' | ', $metrics)
                . " | Basis: {$b['sample_size']} {$label}";
        }
        return implode("\n", $lines);
    }

    public function getGlobalStats(): array
    {
        $stats = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    COUNT(CASE WHEN content_type = 'course' THEN 1 END) as courses,
                    COUNT(CASE WHEN content_type = 'webinar' THEN 1 END) as webinars,
                    COUNT(CASE WHEN content_type = 'vsl' THEN 1 END) as vsls,
                    COUNT(CASE WHEN content_type = 'funnel' THEN 1 END) as funnels,
                    AVG(completion_rate) as avg_completion,
                    AVG(conversion_rate) as avg_conversion,
                    SUM(revenue_generated) as total_revenue,
                    COUNT(DISTINCT niche) as niches
             FROM content_performance"
        );
        return [
            'total_generated' => (int)($stats->total ?? 0),
            'courses' => (int)($stats->courses ?? 0),
            'webinars' => (int)($stats->webinars ?? 0),
            'vsls' => (int)($stats->vsls ?? 0),
            'funnels' => (int)($stats->funnels ?? 0),
            'avg_completion' => round((float)($stats->avg_completion ?? 0), 1),
            'avg_conversion' => round((float)($stats->avg_conversion ?? 0), 1),
            'total_revenue' => round((float)($stats->total_revenue ?? 0), 2),
            'niches_tracked' => (int)($stats->niches ?? 0),
        ];
    }

    private function resolveNiche(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webappId]);
        return strtolower(trim($wa->niche ?? 'general'));
    }

    private function generateSignature(array $types): string
    {
        return implode('_', array_map(fn($t) => substr($t, 0, 3), $types));
    }
}

<?php
/**
 * ContentConversionTracker v1.0
 * Step 6: Branchen-spezifische Conversion-Daten.
 *
 * Speichert anonymisiert welche Strukturen in welchen Nischen
 * die besten Ergebnisse liefern. Nach 50+ generierten Inhalten
 * hat das System echte Daten fuer Empfehlungen.
 *
 * Daten: Nische, Struktur-Typ, Conversion-Rate, Completion-Rate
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

    /**
     * Trackt die Performance eines generierten Kurses.
     */
    public function trackCourse(int $courseId, int $webappId, array $structureData): void
    {
        $niche = $this->resolveNiche($webappId);
        $moduleCount = count($structureData['modules'] ?? []);
        $hasMindet = false;
        $types = [];

        foreach ($structureData['modules'] ?? [] as $mod) {
            $type = $mod['type'] ?? 'wissen';
            $types[] = $type;
            if ($type === 'mindset') $hasMindet = true;
        }

        try {
            $this->db->insert(
                "INSERT INTO content_performance (webapp_id, content_type, content_id, niche,
                 structure_signature, module_count, has_mindset_module, structure_types,
                 created_at)
                 VALUES (?, 'course', ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $webappId, $courseId, $niche,
                    $this->generateSignature($types),
                    $moduleCount, $hasMindet ? 1 : 0,
                    json_encode($types),
                ]
            );
        } catch (\Throwable $e) {}
    }

    /**
     * Trackt die Performance eines generierten Webinars.
     */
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
                 structure_signature, module_count, content_pitch_ratio, cta_reveal_minute,
                 created_at)
                 VALUES (?, 'webinar', ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $webappId, $webinarId, $niche,
                    'webinar_' . $sectionCount . 'sec',
                    $sectionCount, $ratio, $ctaMinute,
                ]
            );
        } catch (\Throwable $e) {}
    }

    /**
     * Aktualisiert Metriken wenn Daten verfuegbar werden.
     * Wird per Cron aufgerufen (taeglich).
     */
    public function updateMetrics(int $contentId, string $type, array $metrics): void
    {
        $sets = [];
        $params = [];

        if (isset($metrics['completion_rate'])) {
            $sets[] = 'completion_rate = ?';
            $params[] = (float)$metrics['completion_rate'];
        }
        if (isset($metrics['conversion_rate'])) {
            $sets[] = 'conversion_rate = ?';
            $params[] = (float)$metrics['conversion_rate'];
        }
        if (isset($metrics['avg_watch_percent'])) {
            $sets[] = 'avg_watch_percent = ?';
            $params[] = (float)$metrics['avg_watch_percent'];
        }
        if (isset($metrics['revenue'])) {
            $sets[] = 'revenue_generated = ?';
            $params[] = (float)$metrics['revenue'];
        }

        if (empty($sets)) return;

        $params[] = $contentId;
        $params[] = $type;

        $this->db->execute(
            "UPDATE content_performance SET " . implode(', ', $sets)
            . ", updated_at = NOW() WHERE content_id = ? AND content_type = ?",
            $params
        );
    }

    /**
     * Holt die besten Strukturen fuer eine Nische.
     * Wird in den Prompt-Templates als Empfehlung eingebaut.
     */
    public function getBestStructures(string $niche, string $type = 'course', int $limit = 3): array
    {
        $results = $this->db->query(
            "SELECT structure_signature, structure_types, module_count,
                    AVG(completion_rate) as avg_completion,
                    AVG(conversion_rate) as avg_conversion,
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
            'avg_completion' => round((float)$r->avg_completion, 1),
            'avg_conversion' => round((float)$r->avg_conversion, 1),
            'sample_size' => (int)$r->sample_size,
        ], $results);
    }

    /**
     * Gibt Nischen-Insights als Text fuer Prompt-Templates zurueck.
     */
    public function getInsightsForPrompt(string $niche, string $type = 'course'): string
    {
        $best = $this->getBestStructures($niche, $type);
        if (empty($best)) return '';

        $lines = ["DATENBASIERTE INSIGHTS FUER {$niche} ({$type}):"];
        foreach ($best as $b) {
            $typeStr = implode(' → ', $b['types'] ?: []);
            $lines[] = "- Struktur '{$b['signature']}' ({$b['modules']} Module: {$typeStr})"
                . " | Completion: {$b['avg_completion']}% | Conversion: {$b['avg_conversion']}%"
                . " | Basis: {$b['sample_size']} Kurse";
        }
        return implode("\n", $lines);
    }

    /**
     * Globale Stats fuer SuperAdmin-Dashboard.
     */
    public function getGlobalStats(): array
    {
        $stats = $this->db->queryOne(
            "SELECT COUNT(*) as total,
                    COUNT(CASE WHEN content_type = 'course' THEN 1 END) as courses,
                    COUNT(CASE WHEN content_type = 'webinar' THEN 1 END) as webinars,
                    AVG(completion_rate) as avg_completion,
                    AVG(conversion_rate) as avg_conversion,
                    COUNT(DISTINCT niche) as niches
             FROM content_performance"
        );

        return [
            'total_generated' => (int)($stats->total ?? 0),
            'courses' => (int)($stats->courses ?? 0),
            'webinars' => (int)($stats->webinars ?? 0),
            'avg_completion' => round((float)($stats->avg_completion ?? 0), 1),
            'avg_conversion' => round((float)($stats->avg_conversion ?? 0), 1),
            'niches_tracked' => (int)($stats->niches ?? 0),
        ];
    }

    // ═══════════════════════════════════════════════════════════

    private function resolveNiche(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webappId]);
        return strtolower(trim($wa->niche ?? 'general'));
    }

    private function generateSignature(array $types): string
    {
        return implode('_', array_map(fn($t) => substr($t, 0, 3), $types));
    }

    /**
     * DB-Migration — einmalig ausfuehren.
     */
    public static function migrate(): string
    {
        return "
CREATE TABLE IF NOT EXISTS content_performance (
    id                  BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id           BIGINT NOT NULL,
    content_type        ENUM('course','webinar') NOT NULL,
    content_id          BIGINT NOT NULL,
    niche               VARCHAR(100) NOT NULL DEFAULT 'general',
    structure_signature VARCHAR(200) DEFAULT NULL,
    module_count        INT DEFAULT 0,
    has_mindset_module  TINYINT DEFAULT 0,
    structure_types     JSON DEFAULT NULL,
    content_pitch_ratio FLOAT DEFAULT NULL,
    cta_reveal_minute   INT DEFAULT NULL,
    completion_rate     FLOAT DEFAULT NULL,
    conversion_rate     FLOAT DEFAULT NULL,
    avg_watch_percent   FLOAT DEFAULT NULL,
    revenue_generated   DECIMAL(10,2) DEFAULT NULL,
    created_at          DATETIME NOT NULL,
    updated_at          DATETIME DEFAULT NULL,
    INDEX idx_niche_type (niche, content_type),
    INDEX idx_webapp (webapp_id),
    INDEX idx_content (content_type, content_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS content_reviews (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    content_type    VARCHAR(50) NOT NULL,
    score           FLOAT NOT NULL DEFAULT 0,
    passed          TINYINT NOT NULL DEFAULT 0,
    review_data     JSON DEFAULT NULL,
    created_at      DATETIME NOT NULL,
    INDEX idx_webapp_type (webapp_id, content_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS content_generation_previews (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    content_type    VARCHAR(20) NOT NULL,
    structure_data  JSON DEFAULT NULL,
    context_data    JSON DEFAULT NULL,
    sections        JSON DEFAULT NULL,
    final_content   JSON DEFAULT NULL,
    current_step    INT DEFAULT 0,
    total_steps     INT DEFAULT 0,
    status          ENUM('active','completed','finalized','cancelled') DEFAULT 'active',
    created_at      DATETIME NOT NULL,
    updated_at      DATETIME DEFAULT NULL,
    finalized_at    DATETIME DEFAULT NULL,
    INDEX idx_webapp (webapp_id),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
    }
}

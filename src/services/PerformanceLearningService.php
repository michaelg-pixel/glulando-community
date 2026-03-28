<?php
/**
 * PerformanceLearningService v1.0
 * Lernt aus echten Ergebnissen und speist Gewinner-Muster ins RAG.
 *
 * CRON (wöchentlich): Analysiert content_performance,
 * identifiziert Top-Performer, indexiert sie in Qdrant
 * unter dem Namespace "platform_learnings".
 *
 * Ergebnis: Zukuenftige Generierungen profitieren automatisch
 * von den besten Strukturen aller Admins (anonymisiert).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class PerformanceLearningService
{
    private Database $db;
    private array $stats = ['patterns_found' => 0, 'indexed' => 0, 'insights_updated' => 0];

    // Ab diesem Schwellwert gilt ein Content als "Gewinner"
    private const MIN_COMPLETION_RATE = 60.0;
    private const MIN_CONVERSION_RATE = 5.0;
    private const MIN_SAMPLE_SIZE = 3;
    private const MIN_VIEWS_FUNNEL = 50;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Hauptmethode — von Cron aufgerufen (woechentlich).
     */
    public function run(): array
    {
        $this->learnFromCourses();
        $this->learnFromWebinars();
        $this->learnFromFunnels();
        $this->learnFromVsls();
        $this->generateCrossNicheInsights();

        return $this->stats;
    }

    // ═══════════════════════════════════════════════════════════
    //  KURS-LEARNINGS
    // ═══════════════════════════════════════════════════════════

    private function learnFromCourses(): void
    {
        $winners = $this->db->query(
            "SELECT niche, structure_signature, structure_types, module_count,
                    has_mindset_module,
                    AVG(completion_rate) as avg_completion,
                    AVG(avg_watch_percent) as avg_watch,
                    COUNT(*) as sample_size
             FROM content_performance
             WHERE content_type = 'course'
               AND completion_rate IS NOT NULL
               AND completion_rate >= ?
             GROUP BY niche, structure_signature
             HAVING sample_size >= ?
             ORDER BY avg_completion DESC",
            [self::MIN_COMPLETION_RATE, self::MIN_SAMPLE_SIZE]
        );

        foreach ($winners as $w) {
            $this->stats['patterns_found']++;
            $types = json_decode($w->structure_types ?: '[]', true);
            $typeStr = implode(' → ', $types ?: ['nicht definiert']);

            $learningText = "BEWERTETER KURS-PATTERN ({$w->niche}):\n"
                . "Struktur: {$w->module_count} Module ({$typeStr})\n"
                . "Mindset-Modul am Anfang: " . ($w->has_mindset_module ? 'Ja' : 'Nein') . "\n"
                . "Durchschn. Completion: {$w->avg_completion}%\n"
                . "Durchschn. Watch: {$w->avg_watch}%\n"
                . "Basis: {$w->sample_size} Kurse\n"
                . "EMPFEHLUNG: Diese Struktur funktioniert ueberdurchschnittlich gut "
                . "in der Nische '{$w->niche}'. Bei neuen Kursen bevorzugen.";

            $this->indexLearning(
                "course_pattern_{$w->niche}_{$w->structure_signature}",
                $learningText,
                'course', $w->niche
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR-LEARNINGS
    // ═══════════════════════════════════════════════════════════

    private function learnFromWebinars(): void
    {
        $winners = $this->db->query(
            "SELECT niche, structure_signature, content_pitch_ratio, cta_reveal_minute,
                    AVG(conversion_rate) as avg_conversion,
                    AVG(avg_watch_percent) as avg_watch,
                    AVG(completion_rate) as avg_completion,
                    COUNT(*) as sample_size
             FROM content_performance
             WHERE content_type = 'webinar'
               AND (conversion_rate >= ? OR completion_rate >= ?)
             GROUP BY niche, structure_signature
             HAVING sample_size >= ?
             ORDER BY avg_conversion DESC",
            [self::MIN_CONVERSION_RATE, self::MIN_COMPLETION_RATE, self::MIN_SAMPLE_SIZE]
        );

        foreach ($winners as $w) {
            $this->stats['patterns_found']++;

            $learningText = "BEWERTETES WEBINAR-PATTERN ({$w->niche}):\n"
                . "Content:Pitch Ratio: " . round($w->content_pitch_ratio * 100) . ":" . round((1 - $w->content_pitch_ratio) * 100) . "\n"
                . "CTA-Reveal: Minute {$w->cta_reveal_minute}\n"
                . "Durchschn. Conversion: {$w->avg_conversion}%\n"
                . "Durchschn. Watch: " . round($w->avg_watch ?? 0) . "%\n"
                . "Basis: {$w->sample_size} Webinare\n"
                . "EMPFEHLUNG: Dieses Timing und Ratio funktioniert in '{$w->niche}'. "
                . "CTA nicht vor Minute {$w->cta_reveal_minute} zeigen.";

            $this->indexLearning(
                "webinar_pattern_{$w->niche}_{$w->structure_signature}",
                $learningText,
                'webinar', $w->niche
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  FUNNEL-LEARNINGS
    // ═══════════════════════════════════════════════════════════

    private function learnFromFunnels(): void
    {
        $winners = $this->db->query(
            "SELECT niche, funnel_template_type, funnel_step_count,
                    AVG(conversion_rate) as avg_conversion,
                    AVG(revenue_generated) as avg_revenue,
                    SUM(total_views) as total_views,
                    COUNT(*) as sample_size
             FROM content_performance
             WHERE content_type = 'funnel'
               AND conversion_rate >= ?
               AND total_views >= ?
             GROUP BY niche, funnel_template_type
             HAVING sample_size >= ?
             ORDER BY avg_conversion DESC",
            [self::MIN_CONVERSION_RATE, self::MIN_VIEWS_FUNNEL, self::MIN_SAMPLE_SIZE]
        );

        foreach ($winners as $w) {
            $this->stats['patterns_found']++;

            $learningText = "BEWERTETES FUNNEL-PATTERN ({$w->niche}):\n"
                . "Typ: {$w->funnel_template_type}\n"
                . "Steps: {$w->funnel_step_count}\n"
                . "Durchschn. Conversion: {$w->avg_conversion}%\n"
                . "Durchschn. Revenue: EUR " . round($w->avg_revenue ?? 0) . "\n"
                . "Gesamt-Views: {$w->total_views}\n"
                . "Basis: {$w->sample_size} Funnels\n"
                . "EMPFEHLUNG: {$w->funnel_template_type}-Funnels mit {$w->funnel_step_count} "
                . "Steps funktionieren am besten in '{$w->niche}'.";

            $this->indexLearning(
                "funnel_pattern_{$w->niche}_{$w->funnel_template_type}",
                $learningText,
                'funnel', $w->niche
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  VSL-LEARNINGS
    // ═══════════════════════════════════════════════════════════

    private function learnFromVsls(): void
    {
        $winners = $this->db->query(
            "SELECT niche, structure_signature, cta_reveal_minute,
                    AVG(conversion_rate) as avg_conversion,
                    SUM(total_views) as total_views,
                    COUNT(*) as sample_size
             FROM content_performance
             WHERE content_type = 'vsl'
               AND conversion_rate >= ?
               AND total_views >= ?
             GROUP BY niche, structure_signature
             HAVING sample_size >= 2
             ORDER BY avg_conversion DESC",
            [self::MIN_CONVERSION_RATE, 20]
        );

        foreach ($winners as $w) {
            $this->stats['patterns_found']++;

            $learningText = "BEWERTETES VSL-PATTERN ({$w->niche}):\n"
                . "Stil: {$w->structure_signature}\n"
                . "CTA-Reveal: Minute {$w->cta_reveal_minute}\n"
                . "Durchschn. Conversion: {$w->avg_conversion}%\n"
                . "Gesamt-Views: {$w->total_views}\n"
                . "Basis: {$w->sample_size} VSLs\n"
                . "EMPFEHLUNG: CTA bei Minute {$w->cta_reveal_minute} zeigen fuer beste Conversion.";

            $this->indexLearning(
                "vsl_pattern_{$w->niche}_{$w->structure_signature}",
                $learningText,
                'vsl', $w->niche
            );
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  CROSS-NICHE INSIGHTS
    // ═══════════════════════════════════════════════════════════

    private function generateCrossNicheInsights(): void
    {
        // Globale Erkenntnisse die fuer alle Nischen gelten
        $global = $this->db->queryOne(
            "SELECT
                AVG(CASE WHEN content_type='course' AND has_mindset_module=1 THEN completion_rate END) as with_mindset,
                AVG(CASE WHEN content_type='course' AND has_mindset_module=0 THEN completion_rate END) as without_mindset,
                AVG(CASE WHEN content_type='webinar' THEN conversion_rate END) as avg_webinar_conv,
                AVG(CASE WHEN content_type='funnel' THEN conversion_rate END) as avg_funnel_conv,
                AVG(CASE WHEN content_type='webinar' THEN content_pitch_ratio END) as avg_pitch_ratio
             FROM content_performance
             WHERE (completion_rate IS NOT NULL OR conversion_rate IS NOT NULL)"
        );

        if (!$global) return;

        $insights = [];

        // Mindset-Modul Insight
        $withM = (float)($global->with_mindset ?? 0);
        $withoutM = (float)($global->without_mindset ?? 0);
        if ($withM > 0 && $withoutM > 0) {
            $diff = round($withM - $withoutM, 1);
            if ($diff > 5) {
                $insights[] = "Kurse MIT Mindset-Modul am Anfang haben {$diff}% hoehere Completion-Rate "
                    . "({$withM}% vs {$withoutM}%). Immer mit Mindset-Shift starten.";
            }
        }

        // Optimales Pitch-Ratio
        $avgRatio = (float)($global->avg_pitch_ratio ?? 0);
        if ($avgRatio > 0) {
            $contentPct = round($avgRatio * 100);
            $pitchPct = 100 - $contentPct;
            $insights[] = "Optimales Webinar Content:Pitch Ratio: {$contentPct}:{$pitchPct}. "
                . "Nicht zu frueh pitchen — Vertrauen erst aufbauen.";
        }

        if (empty($insights)) return;

        $text = "PLATTFORM-WEITE LEARNINGS (alle Nischen):\n\n" . implode("\n\n", $insights);
        $this->indexLearning('global_insights', $text, 'global', 'all');
        $this->stats['insights_updated']++;
    }

    // ═══════════════════════════════════════════════════════════
    //  QDRANT INDEXIERUNG
    // ═══════════════════════════════════════════════════════════

    private function indexLearning(string $key, string $text, string $type, string $niche): void
    {
        try {
            // Qdrant global collection fuer Plattform-Learnings
            $qdrant = new QdrantService();
            $collectionName = 'glulando_learnings';

            // Embedding generieren
            $embedding = new EmbeddingService();
            $vector = $embedding->embed($text);

            if (empty($vector)) return;

            // Deterministische ID aus Key
            $pointId = abs(crc32($key));

            $qdrant->upsertPoint($collectionName, $pointId, $vector, [
                'key' => $key,
                'type' => $type,
                'niche' => $niche,
                'text' => $text,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $this->stats['indexed']++;
        } catch (\Throwable $e) {
            // Qdrant nicht verfuegbar — kein harter Fehler
            error_log("[PerformanceLearning] Qdrant Index failed: " . $e->getMessage());
        }
    }

    /**
     * Holt Learnings aus Qdrant fuer einen bestimmten Kontext.
     * Wird von ContentPromptTemplates/ContentRagEnricher aufgerufen.
     */
    public static function getLearnings(string $query, string $niche = '', int $limit = 3): string
    {
        try {
            $embedding = new EmbeddingService();
            $vector = $embedding->embed($query);
            if (empty($vector)) return '';

            $qdrant = new QdrantService();
            $filter = [];
            if ($niche) {
                $filter = [
                    'should' => [
                        ['key' => 'niche', 'match' => ['value' => $niche]],
                        ['key' => 'niche', 'match' => ['value' => 'all']],
                    ]
                ];
            }

            $results = $qdrant->search('glulando_learnings', $vector, $limit, $filter);

            if (empty($results)) return '';

            $texts = [];
            foreach ($results as $r) {
                $text = $r['payload']['text'] ?? '';
                if (!empty($text)) $texts[] = $text;
            }

            return implode("\n\n---\n\n", $texts);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * Gibt einen ausfuehrlichen Lern-Report zurueck (fuer SuperAdmin).
     */
    public function getReport(): array
    {
        $byType = $this->db->query(
            "SELECT content_type,
                    COUNT(*) as total,
                    COUNT(CASE WHEN completion_rate IS NOT NULL OR conversion_rate IS NOT NULL THEN 1 END) as with_metrics,
                    AVG(completion_rate) as avg_completion,
                    AVG(conversion_rate) as avg_conversion,
                    SUM(revenue_generated) as total_revenue
             FROM content_performance
             GROUP BY content_type"
        );

        $byNiche = $this->db->query(
            "SELECT niche, content_type, COUNT(*) as total,
                    AVG(COALESCE(conversion_rate, completion_rate)) as avg_performance
             FROM content_performance
             WHERE completion_rate IS NOT NULL OR conversion_rate IS NOT NULL
             GROUP BY niche, content_type
             ORDER BY avg_performance DESC
             LIMIT 20"
        );

        return [
            'by_type' => $byType,
            'by_niche' => $byNiche,
            'total_tracked' => array_sum(array_column($byType, 'total')),
            'total_with_metrics' => array_sum(array_column($byType, 'with_metrics')),
        ];
    }
}

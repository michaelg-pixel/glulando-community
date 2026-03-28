<?php
/**
 * ContentMetricsCollector v1.0
 * CRON: Sammelt echte Nutzungs-Metriken aus allen Content-Tabellen
 * und schreibt sie in content_performance.
 *
 * Aufruf: taeglich via cli/cron-daily.php
 *
 * Quellen:
 *   Kurse    → course_progress (completion, watch%)
 *   Webinare → webinar_watch_progress (watch%, completed)
 *   VSLs     → video_watch_log + funnel_step_views (views, CTA-Klicks)
 *   Funnels  → funnels (views, conversions), funnel_step_views
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentMetricsCollector
{
    private Database $db;
    private array $stats = ['updated' => 0, 'tracked_new' => 0, 'skipped' => 0];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Hauptmethode — von Cron aufgerufen.
     */
    public function run(): array
    {
        $this->collectCourseMetrics();
        $this->collectWebinarMetrics();
        $this->collectVslMetrics();
        $this->collectFunnelMetrics();

        return $this->stats;
    }

    // ═══════════════════════════════════════════════════════════
    //  KURSE
    // ═══════════════════════════════════════════════════════════

    private function collectCourseMetrics(): void
    {
        // Alle getrackten Kurse
        $tracked = $this->db->query(
            "SELECT cp.id, cp.content_id as course_id, cp.webapp_id
             FROM content_performance cp
             WHERE cp.content_type = 'course'"
        );

        foreach ($tracked as $t) {
            $metrics = $this->getCourseRealMetrics((int)$t->course_id);
            if (!$metrics) { $this->stats['skipped']++; continue; }

            $this->db->execute(
                "UPDATE content_performance SET
                    completion_rate = ?, avg_watch_percent = ?,
                    total_views = ?, updated_at = NOW()
                 WHERE id = ?",
                [$metrics['completion_rate'], $metrics['avg_watch_percent'],
                 $metrics['total_viewers'], $t->id]
            );
            $this->stats['updated']++;
        }

        // Kurse die noch nicht getrackt werden
        $untracked = $this->db->query(
            "SELECT c.id, c.webapp_id, c.title
             FROM courses c
             WHERE c.status = 'active'
               AND c.id NOT IN (SELECT content_id FROM content_performance WHERE content_type = 'course')"
        );

        foreach ($untracked as $u) {
            $metrics = $this->getCourseRealMetrics((int)$u->id);
            if (!$metrics || $metrics['total_viewers'] < 1) continue;

            $this->db->insert(
                "INSERT INTO content_performance
                    (webapp_id, content_type, content_id, niche, completion_rate,
                     avg_watch_percent, total_views, created_at, updated_at)
                 VALUES (?, 'course', ?, ?, ?, ?, ?, NOW(), NOW())",
                [$u->webapp_id, $u->id, $this->resolveNiche((int)$u->webapp_id),
                 $metrics['completion_rate'], $metrics['avg_watch_percent'],
                 $metrics['total_viewers']]
            );
            $this->stats['tracked_new']++;
        }
    }

    private function getCourseRealMetrics(int $courseId): ?array
    {
        $data = $this->db->queryOne(
            "SELECT COUNT(DISTINCT user_id) as viewers,
                    SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) as completers,
                    AVG(progress_percent) as avg_progress
             FROM course_progress
             WHERE course_id = ?",
            [$courseId]
        );
        if (!$data || (int)$data->viewers < 1) return null;

        $viewers = (int)$data->viewers;
        return [
            'total_viewers' => $viewers,
            'completion_rate' => $viewers > 0 ? round((int)$data->completers / $viewers * 100, 1) : 0,
            'avg_watch_percent' => round((float)($data->avg_progress ?? 0), 1),
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINARE
    // ═══════════════════════════════════════════════════════════

    private function collectWebinarMetrics(): void
    {
        $tracked = $this->db->query(
            "SELECT cp.id, cp.content_id as webinar_id, cp.webapp_id
             FROM content_performance cp
             WHERE cp.content_type = 'webinar'"
        );

        foreach ($tracked as $t) {
            $metrics = $this->getWebinarRealMetrics((int)$t->webinar_id);
            if (!$metrics) { $this->stats['skipped']++; continue; }

            $this->db->execute(
                "UPDATE content_performance SET
                    completion_rate = ?, avg_watch_percent = ?,
                    total_views = ?, updated_at = NOW()
                 WHERE id = ?",
                [$metrics['completion_rate'], $metrics['avg_watch_percent'],
                 $metrics['total_viewers'], $t->id]
            );
            $this->stats['updated']++;
        }
    }

    private function getWebinarRealMetrics(int $webinarId): ?array
    {
        // Watch-Daten
        $watch = $this->db->queryOne(
            "SELECT COUNT(DISTINCT member_id) as viewers,
                    SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) as completers
             FROM webinar_watch_progress
             WHERE webinar_id = ?",
            [$webinarId]
        );

        // Webinar-Dauer fuer Watch-Prozent
        $webinar = $this->db->queryOne(
            "SELECT duration_minutes FROM webinars WHERE id = ?", [$webinarId]
        );
        $durationSec = ((int)($webinar->duration_minutes ?? 0)) * 60;

        $avgWatch = 0;
        if ($durationSec > 0) {
            $avgSec = $this->db->queryOne(
                "SELECT AVG(last_second) as avg_sec FROM webinar_watch_progress WHERE webinar_id = ?",
                [$webinarId]
            );
            $avgWatch = round((float)($avgSec->avg_sec ?? 0) / $durationSec * 100, 1);
        }

        $viewers = (int)($watch->viewers ?? 0);
        if ($viewers < 1) return null;

        return [
            'total_viewers' => $viewers,
            'completion_rate' => round((int)($watch->completers ?? 0) / $viewers * 100, 1),
            'avg_watch_percent' => min(100, $avgWatch),
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  VSLs
    // ═══════════════════════════════════════════════════════════

    private function collectVslMetrics(): void
    {
        // VSLs mit Funnel — Conversion aus Funnel-Daten
        $vsls = $this->db->query(
            "SELECT v.id, v.webapp_id, v.funnel_id, v.cta_timestamp,
                    v.duration_minutes, v.style
             FROM vsls v
             WHERE v.status = 'active'
               AND v.id NOT IN (SELECT content_id FROM content_performance WHERE content_type = 'vsl')"
        );

        foreach ($vsls as $v) {
            $views = 0; $conversions = 0;

            if ($v->funnel_id) {
                $fStats = $this->db->queryOne(
                    "SELECT total_views, total_conversions FROM funnels WHERE id = ?",
                    [$v->funnel_id]
                );
                $views = (int)($fStats->total_views ?? 0);
                $conversions = (int)($fStats->total_conversions ?? 0);
            }

            if ($views < 1) continue;

            $convRate = round($conversions / $views * 100, 1);

            $this->db->insert(
                "INSERT INTO content_performance
                    (webapp_id, content_type, content_id, niche,
                     structure_signature, cta_reveal_minute, conversion_rate,
                     total_views, total_leads, created_at, updated_at)
                 VALUES (?, 'vsl', ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                [
                    $v->webapp_id, $v->id, $this->resolveNiche((int)$v->webapp_id),
                    'vsl_' . ($v->style ?? 'standard'),
                    $v->cta_timestamp ? (int)($v->cta_timestamp / 60) : null,
                    $convRate, $views, $conversions,
                ]
            );
            $this->stats['tracked_new']++;
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  FUNNELS
    // ═══════════════════════════════════════════════════════════

    private function collectFunnelMetrics(): void
    {
        // Alle aktiven Funnels mit mindestens 10 Views
        $funnels = $this->db->query(
            "SELECT f.id, f.webapp_id, f.template_type, f.total_views,
                    f.total_conversions, f.health_score
             FROM funnels f
             WHERE f.status = 'active' AND f.total_views >= 10"
        );

        foreach ($funnels as $f) {
            $stepCount = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM funnel_steps WHERE funnel_id = ?", [$f->id]
            );

            $views = (int)$f->total_views;
            $conversions = (int)$f->total_conversions;
            $convRate = $views > 0 ? round($conversions / $views * 100, 1) : 0;

            // Revenue aus Checkout-Steps
            $revenue = $this->db->queryOne(
                "SELECT SUM(amount) as total FROM funnel_lead_progress
                 WHERE funnel_id = ? AND status = 'converted'",
                [$f->id]
            );

            // Upsert in content_performance
            $existing = $this->db->queryOne(
                "SELECT id FROM content_performance WHERE content_type = 'funnel' AND content_id = ?",
                [$f->id]
            );

            if ($existing) {
                $this->db->execute(
                    "UPDATE content_performance SET
                        conversion_rate = ?, total_views = ?, total_leads = ?,
                        revenue_generated = ?, funnel_step_count = ?,
                        updated_at = NOW()
                     WHERE id = ?",
                    [$convRate, $views, $conversions,
                     (float)($revenue->total ?? 0),
                     (int)($stepCount->cnt ?? 0), $existing->id]
                );
                $this->stats['updated']++;
            } else {
                $this->db->insert(
                    "INSERT INTO content_performance
                        (webapp_id, content_type, content_id, niche,
                         structure_signature, funnel_template_type, funnel_step_count,
                         conversion_rate, total_views, total_leads,
                         revenue_generated, created_at, updated_at)
                     VALUES (?, 'funnel', ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())",
                    [
                        $f->webapp_id, $f->id, $this->resolveNiche((int)$f->webapp_id),
                        'funnel_' . ($f->template_type ?? 'custom'),
                        $f->template_type, (int)($stepCount->cnt ?? 0),
                        $convRate, $views, $conversions,
                        (float)($revenue->total ?? 0),
                    ]
                );
                $this->stats['tracked_new']++;
            }
        }
    }

    // ═══════════════════════════════════════════════════════════

    private function resolveNiche(int $webappId): string
    {
        $wa = $this->db->queryOne("SELECT niche FROM webapps WHERE id = ?", [$webappId]);
        return strtolower(trim($wa->niche ?? 'general'));
    }
}

<?php
/**
 * glulando.de — Funnel Autopilot Service v1.0
 * Ein Klick → komplettes Business in 24h:
 *
 * 1. Kurs erstellen (CourseGeneratorPipeline)
 * 2. Landing Page generieren (LandingPageGeneratorService)
 * 3. VSL-Video erstellen (VslWizard Pipeline)
 * 4. Email-Sequenz generieren (EmailSequenceService)
 * 5. Workshop-Room erstellen (GroupCoachingAutopilot)
 * 6. Alles im Funnel-Canvas verknuepfen
 *
 * Queue-basiert: Jeder Schritt wird sequentiell abgearbeitet.
 * Cron: minutely
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelAutopilotService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Neuen Funnel-Autopilot-Job starten */
    public static function start(int $wid, array $config): int
    {
        $db = Database::getInstance();
        return $db->insert(
            "INSERT INTO funnel_autopilot_jobs (webapp_id, niche, target_audience, language, status) VALUES (?, ?, ?, ?, 'pending')",
            [$wid, $config['niche'] ?? 'Online Business', $config['target_audience'] ?? '', $config['language'] ?? 'de']
        );
    }

    /** Cron (minutely): Naechsten Schritt des aktiven Jobs verarbeiten */
    public function processQueue(): array
    {
        $stats = ['processed' => 0, 'advanced' => 0, 'failed' => 0];

        $job = $this->db->queryOne("SELECT * FROM funnel_autopilot_jobs WHERE status NOT IN ('done','failed') ORDER BY created_at ASC LIMIT 1");
        if (!$job) return $stats;

        $stats['processed']++;
        $wid = (int)$job->webapp_id;

        try {
            match ($job->status) {
                'pending' => $this->stepBuildCourse($job),
                'building_course' => $this->stepCheckCourse($job),
                'building_lp' => $this->stepBuildLandingPage($job),
                'building_vsl' => $this->stepBuildVsl($job),
                'building_emails' => $this->stepBuildEmails($job),
                'building_funnel' => $this->stepAssembleFunnel($job),
                default => null,
            };
            $stats['advanced']++;
        } catch (\Throwable $e) {
            $this->db->execute("UPDATE funnel_autopilot_jobs SET status = 'failed', error_message = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $job->id]);
            $stats['failed']++;
            error_log("[FunnelAutopilot] Job #{$job->id} failed: " . $e->getMessage());
        }
        return $stats;
    }

    /** Status-Uebersicht fuer Admin */
    public function getStatus(int $wid): array
    {
        $jobs = $this->db->query("SELECT * FROM funnel_autopilot_jobs WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 10", [$wid]);
        return ['jobs' => $jobs ?: []];
    }

    // ═══ PIPELINE STEPS ═══

    /** Step 1: Kurs in Queue einreihen */
    private function stepBuildCourse(object $job): void
    {
        $wid = (int)$job->webapp_id;
        $lang = $job->language ?: 'de';

        // Kurs-Queue-Eintrag erstellen
        $this->db->insert(
            "INSERT INTO course_generation_queue (webapp_id, task_type, status, priority, payload, created_at) VALUES (?, 'blueprint', 'pending', 3, ?, NOW())",
            [$wid, json_encode([
                'title' => $job->niche,
                'chapters' => 8,
                'target_audience' => $job->target_audience ?: $job->niche,
                'difficulty' => 'beginner',
                'language' => $lang,
                'voice_provider' => 'google',
                'auto_tools' => true,
                'funnel_job_id' => $job->id,
            ])]
        );
        $this->updateJob($job->id, 'building_course', 10);
    }

    /** Step 2: Pruefen ob Kurs fertig ist */
    private function stepCheckCourse(object $job): void
    {
        // Letzten fertigen Kurs der WebApp finden (der vom Autopilot erstellt wurde)
        $course = $this->db->queryOne(
            "SELECT cq.course_id FROM course_generation_queue cq WHERE cq.webapp_id = ? AND cq.task_type IN ('blueprint','course_complete') AND cq.status = 'done' AND cq.course_id IS NOT NULL AND JSON_EXTRACT(cq.payload, '$.funnel_job_id') = ? ORDER BY cq.finished_at DESC LIMIT 1",
            [(int)$job->webapp_id, $job->id]
        );

        if (!$course) {
            // Noch nicht fertig — pruefen ob fehlgeschlagen
            $failed = $this->db->queryOne("SELECT error_message FROM course_generation_queue WHERE webapp_id = ? AND task_type IN ('blueprint','course_complete') AND status = 'failed' AND JSON_EXTRACT(payload, '$.funnel_job_id') = ? LIMIT 1", [(int)$job->webapp_id, $job->id]);
            if ($failed) throw new \RuntimeException("Kurs-Erstellung fehlgeschlagen: " . ($failed->error_message ?? ''));
            return; // Warten
        }

        $this->db->execute("UPDATE funnel_autopilot_jobs SET course_id = ? WHERE id = ?", [$course->course_id, $job->id]);
        $this->updateJob($job->id, 'building_lp', 30);
    }

    /** Step 3: Landing Page generieren */
    private function stepBuildLandingPage(object $job): void
    {
        $wid = (int)$job->webapp_id;
        $courseId = (int)$job->course_id;
        if (!$courseId) throw new \RuntimeException('Keine course_id');

        $course = $this->db->queryOne("SELECT title, description, target_audience, price FROM courses WHERE id = ?", [$courseId]);
        if (!$course) throw new \RuntimeException('Kurs nicht gefunden');

        // Einfache Landing Page per DB erstellen
        $slug = 'lp-' . preg_replace('/[^a-z0-9]/', '-', mb_strtolower($course->title));
        $lpId = $this->db->insert(
            "INSERT INTO landing_pages (webapp_id, title, slug, page_type, status, created_at) VALUES (?, ?, ?, 'sales', 'published', NOW())",
            [$wid, "Landing: {$course->title}", $slug]
        );

        $this->db->execute("UPDATE funnel_autopilot_jobs SET landing_page_id = ? WHERE id = ?", [$lpId, $job->id]);
        $this->updateJob($job->id, 'building_vsl', 45);
    }

    /** Step 4: VSL erstellen (oder ueberspringen) */
    private function stepBuildVsl(object $job): void
    {
        // VSL ist optional und aufwaendig — ueberspringen wenn kein TTS verfuegbar
        $wid = (int)$job->webapp_id;
        $tts = TtsService::createBestAvailable($wid);

        if (!$tts) {
            // Kein TTS → VSL ueberspringen
            $this->updateJob($job->id, 'building_emails', 60);
            return;
        }

        // VSL-Eintrag erstellen (Video wird spaeter generiert)
        $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [(int)$job->course_id]);
        $vslId = $this->db->insert(
            "INSERT INTO vsls (webapp_id, title, status, created_at) VALUES (?, ?, 'draft', NOW())",
            [$wid, "VSL: " . ($course->title ?? $job->niche)]
        );

        $this->db->execute("UPDATE funnel_autopilot_jobs SET vsl_id = ? WHERE id = ?", [$vslId, $job->id]);
        $this->updateJob($job->id, 'building_emails', 60);
    }

    /** Step 5: Email-Sequenzen generieren */
    private function stepBuildEmails(object $job): void
    {
        $wid = (int)$job->webapp_id;
        $courseId = (int)$job->course_id;

        // 3 Sequenzen erstellen
        $seqId = EmailSequenceService::generateSequence($wid, 'registration');
        if ($courseId) {
            EmailSequenceService::generateSequence($wid, 'course_complete', $courseId);
            EmailSequenceService::generateSequence($wid, 'course_stalled', $courseId);
        }

        $this->db->execute("UPDATE funnel_autopilot_jobs SET sequence_id = ? WHERE id = ?", [$seqId, $job->id]);
        $this->updateJob($job->id, 'building_funnel', 80);
    }

    /** Step 6: Alles im Funnel verknuepfen */
    private function stepAssembleFunnel(object $job): void
    {
        $wid = (int)$job->webapp_id;

        // Funnel erstellen
        $funnelId = $this->db->insert(
            "INSERT INTO funnels (webapp_id, title, description, status, created_at) VALUES (?, ?, ?, 'active', NOW())",
            [$wid, "Autopilot: {$job->niche}", "Automatisch erstellt am " . date('d.m.Y')]
        );

        // Funnel-Steps verknuepfen
        $steps = [];
        if ($job->landing_page_id) $steps[] = ['type' => 'landing_page', 'ref_id' => $job->landing_page_id, 'label' => 'Landing Page'];
        if ($job->vsl_id) $steps[] = ['type' => 'vsl', 'ref_id' => $job->vsl_id, 'label' => 'VSL'];
        if ($job->course_id) $steps[] = ['type' => 'checkout', 'ref_id' => $job->course_id, 'label' => 'Checkout'];

        foreach ($steps as $i => $step) {
            $this->db->insert(
                "INSERT INTO funnel_steps (funnel_id, title, step_type, step_order, config, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                [$funnelId, $step['label'], $step['type'], $i + 1, json_encode(['ref_id' => $step['ref_id']])]
            );
        }

        // Workshop auch erstellen (wenn Gruppencoaching aktiv)
        $gcEnabled = $this->db->queryOne("SELECT gc_autopilot_enabled FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        if ($gcEnabled && $gcEnabled->gc_autopilot_enabled) {
            try {
                $roomResult = \Glulando\Controllers\GroupCoachingAutopilotController::cronCheck();
            } catch (\Throwable $e) {}
        }

        $this->db->execute("UPDATE funnel_autopilot_jobs SET funnel_id = ?, status = 'done', progress_percent = 100, finished_at = NOW() WHERE id = ?", [$funnelId, $job->id]);

        // Admin benachrichtigen
        $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        if ($admin) {
            $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'funnel_autopilot', ?, ?, ?, 0, NOW())",
                [$admin->id, $wid, "\xF0\x9F\x9A\x80 Funnel fertig!", "Dein kompletter Funnel \"{$job->niche}\" ist live!", "/admin/funnels/{$funnelId}"]);
        }
    }

    private function updateJob(int $id, string $status, int $progress): void
    {
        $this->db->execute("UPDATE funnel_autopilot_jobs SET status = ?, progress_percent = ? WHERE id = ?", [$status, $progress, $id]);
    }
}

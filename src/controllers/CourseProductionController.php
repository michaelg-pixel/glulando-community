<?php
/**
 * glulando.de — Course Production Controller v1.0
 * Massen-Kursproduktion: Nimmt ausgewaehlte Kurse und queued sie
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class CourseProductionController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/course-production/{id}
     * Laedt Research + Status
     */
    public function getStatus(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);

        $research = $this->db->queryOne(
            "SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]
        );
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }

        $selected = json_decode($research->selected_courses ?: '[]', true);
        $queueItems = $this->db->query(
            "SELECT id, course_id, task_type, status, error_message, finished_at FROM course_generation_queue WHERE webapp_id = ? AND payload->>'$.research_id' = ? ORDER BY priority, id",
            [$wid, (string)$id]
        );

        // Fortschritt berechnen
        $total = count($queueItems ?: []);
        $done  = 0;
        $failed = 0;
        foreach ($queueItems ?: [] as $qi) {
            if ($qi->status === 'done') $done++;
            if ($qi->status === 'failed') $failed++;
        }

        // Erstellte Kurse laden
        $courses = [];
        if ($research->status === 'producing' || $research->status === 'done') {
            $courses = $this->db->query(
                "SELECT id, title, status, generation_status, thumbnail_url FROM courses WHERE webapp_id = ? AND niche = ? ORDER BY id DESC LIMIT 200",
                [$wid, $research->niche_input]
            );
        }

        Response::success([
            'research'       => [
                'id'        => $research->id,
                'niche'     => $research->niche_input,
                'status'    => $research->status,
                'total'     => $research->total_courses,
                'completed' => $research->completed_courses,
            ],
            'selected'       => $selected,
            'queue_total'    => $total,
            'queue_done'     => $done,
            'queue_failed'   => $failed,
            'queue_percent'  => $total > 0 ? round(($done / $total) * 100) : 0,
            'courses'        => $courses ?: [],
            'credits_balance'=> $this->getCredits($wid),
        ]);
    }

    /**
     * POST /api/v1/admin/course-production/{id}/start
     * Startet Massenproduktion: Queued alle ausgewaehlten Kurse
     */
    public function startProduction(array $params): void
    {
        $user = $this->auth();
        $wid  = $GLOBALS['webapp_id'] ?? 0;
        $id   = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $voiceProvider = $input['voice_provider'] ?? 'google';

        $research = $this->db->queryOne(
            "SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]
        );
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }
        if ($research->status === 'producing') { Response::error('Produktion l\u00e4uft bereits.', 422); return; }

        $selected = json_decode($research->selected_courses ?: '[]', true);
        if (empty($selected)) { Response::error('Keine Kurse ausgew\u00e4hlt.', 422); return; }

        // Credit-Check
        $creditsPerCourse = $this->estimateCreditsPerCourse($voiceProvider);
        $totalCredits = count($selected) * $creditsPerCourse;
        $balance = $this->getCredits($wid);
        if ($balance < $totalCredits) {
            Response::error("Nicht genug Credits. Ben\u00f6tigt: {$totalCredits}, Verf\u00fcgbar: {$balance}.", 422);
            return;
        }

        // Queue fuellen: Pro Kurs wird ein "blueprint" Task erstellt
        // Der Cron-Handler erstellt daraus dann die weiteren Tasks
        $queued = 0;
        foreach ($selected as $idx => $course) {
            $payload = json_encode([
                'research_id'    => $id,
                'course_index'   => $idx,
                'title'          => $course['title'] ?? 'Kurs ' . ($idx + 1),
                'subtitle'       => $course['subtitle'] ?? '',
                'target_audience'=> $course['target_audience'] ?? '',
                'chapters'       => $course['chapters'] ?? 5,
                'difficulty'     => $course['difficulty'] ?? 'beginner',
                'niche'          => $research->niche_input,
                'language'       => $research->language ?? 'de',
                'voice_provider' => $voiceProvider,
                'user_id'        => $user->sub,
            ]);

            $this->db->insert(
                "INSERT INTO course_generation_queue (webapp_id, task_type, status, priority, payload, created_at) VALUES (?, 'blueprint', 'pending', ?, ?, NOW())",
                [$wid, 10 + $idx, $payload]
            );
            $queued++;
        }

        // Status updaten
        $this->db->execute(
            "UPDATE niche_research SET status = 'producing', total_courses = ?, completed_courses = 0 WHERE id = ?",
            [count($selected), $id]
        );

        Response::success([
            'queued'          => $queued,
            'credits_reserved'=> $totalCredits,
            'voice_provider'  => $voiceProvider,
        ]);
    }

    /**
     * POST /api/v1/admin/course-production/{id}/pause
     */
    public function pauseProduction(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);

        // Alle pending Tasks auf 'paused' setzen (via status trick)
        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'failed', error_message = 'Pausiert vom Admin' WHERE webapp_id = ? AND payload->>'$.research_id' = ? AND status = 'pending'",
            [$wid, (string)$id]
        );

        Response::success(['paused' => true]);
    }

    /**
     * POST /api/v1/admin/course-production/{id}/retry-failed
     */
    public function retryFailed(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);

        $updated = $this->db->execute(
            "UPDATE course_generation_queue SET status = 'pending', retry_count = 0, error_message = NULL WHERE webapp_id = ? AND payload->>'$.research_id' = ? AND status = 'failed'",
            [$wid, (string)$id]
        );

        Response::success(['retried' => true]);
    }

    private function estimateCreditsPerCourse(string $provider): int
    {
        $perLesson = match ($provider) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        return 1 + (5 * $perLesson); // Durchschnitt 5 Lektionen
    }

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return $row ? (int)$row->balance : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

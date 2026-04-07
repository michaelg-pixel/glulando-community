<?php
/**
 * glulando.de — Course Production Controller v1.2
 * v1.2: + queueOverview() — Produktions-Status fuer /admin/courses Banner
 * v1.1: + market wird im Payload an Pipeline durchgereicht
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseProductionController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** v1.2: Aktive Queue-Items fuer Produktions-Banner auf /admin/courses */
    public function queueOverview(array $params = []): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $tasks = $this->db->query(
            "SELECT q.id, q.status, q.task_type,
                    q.payload->>'$.title' as title,
                    q.payload->>'$.chapters' as chapters,
                    q.payload->>'$.research_id' as research_id,
                    q.created_at, q.started_at
             FROM course_generation_queue q
             WHERE q.webapp_id = ? AND q.status IN ('pending','processing')
             ORDER BY q.status DESC, q.priority ASC, q.id ASC",
            [$wid]
        );

        $items = [];
        foreach ($tasks ?: [] as $t) {
            $progress = null;
            if ($t->status === 'processing') {
                $job = $this->db->queryOne(
                    "SELECT pipeline_step, pipeline_progress, pipeline_total, started_at
                     FROM content_generation_jobs
                     WHERE webapp_id = ? AND status = 'processing'
                     ORDER BY id DESC LIMIT 1",
                    [$wid]
                );
                if ($job) {
                    $pct = $job->pipeline_total > 0
                        ? round(($job->pipeline_progress / $job->pipeline_total) * 100)
                        : 0;
                    $elapsed = $job->started_at ? time() - strtotime($job->started_at) : 0;
                    $estTotal = $pct > 5 ? round($elapsed / ($pct / 100)) : 0;
                    $estRemain = max(0, $estTotal - $elapsed);
                    $progress = [
                        'step'    => $job->pipeline_step,
                        'current' => (int)$job->pipeline_progress,
                        'total'   => (int)$job->pipeline_total,
                        'percent' => $pct,
                        'eta_sec' => $estRemain,
                    ];
                }
            }
            $items[] = [
                'id'          => (int)$t->id,
                'title'       => $t->title ?: 'Kurs',
                'chapters'    => (int)($t->chapters ?: 5),
                'status'      => $t->status,
                'research_id' => (int)($t->research_id ?: 0),
                'progress'    => $progress,
            ];
        }

        Response::success([
            'active'  => count($items),
            'tasks'   => $items,
        ]);
    }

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

        $total = count($queueItems ?: []);
        $done  = 0; $failed = 0;
        foreach ($queueItems ?: [] as $qi) {
            if ($qi->status === 'done') $done++;
            if ($qi->status === 'failed') $failed++;
        }

        $courses = [];
        if ($research->status === 'producing' || $research->status === 'done') {
            $courses = $this->db->query(
                "SELECT id, title, status, generation_status, thumbnail_url FROM courses WHERE webapp_id = ? AND niche = ? ORDER BY id DESC LIMIT 200",
                [$wid, $research->niche_input]
            );
        }

        Response::success([
            'research'       => [
                'id' => $research->id, 'niche' => $research->niche_input,
                'market' => $research->market ?? '', 'status' => $research->status,
                'total' => $research->total_courses, 'completed' => $research->completed_courses,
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

    public function startProduction(array $params): void
    {
        $user = $this->auth();
        $wid  = $GLOBALS['webapp_id'] ?? 0;
        $id   = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $voiceProvider = $input['voice_provider'] ?? 'google';

        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }
        if ($research->status === 'producing') { Response::error('Produktion laeuft bereits.', 422); return; }

        $selected = json_decode($research->selected_courses ?: '[]', true);
        if (empty($selected)) { Response::error('Keine Kurse ausgewaehlt.', 422); return; }

        $creditsPerCourse = $this->estimateCreditsPerCourse($voiceProvider);
        $totalCredits = count($selected) * $creditsPerCourse;
        $balance = $this->getCredits($wid);
        if ($balance < $totalCredits) {
            Response::error("Nicht genug Credits. Benoetigt: {$totalCredits}, Verfuegbar: {$balance}.", 422);
            return;
        }

        $market = $research->market ?? '';
        $queued = 0;
        foreach ($selected as $idx => $course) {
            $payload = json_encode([
                'research_id' => $id, 'course_index' => $idx,
                'title' => $course['title'] ?? 'Kurs ' . ($idx + 1),
                'subtitle' => $course['subtitle'] ?? '',
                'target_audience' => $course['target_audience'] ?? '',
                'chapters' => $course['chapters'] ?? 5,
                'difficulty' => $course['difficulty'] ?? 'beginner',
                'niche' => $research->niche_input, 'language' => $research->language ?? 'de',
                'market' => $market, 'voice_provider' => $voiceProvider,
                'user_id' => $user->sub,
            ]);
            $this->db->insert(
                "INSERT INTO course_generation_queue (webapp_id, task_type, status, priority, payload, created_at) VALUES (?, 'blueprint', 'pending', ?, ?, NOW())",
                [$wid, 10 + $idx, $payload]
            );
            $queued++;
        }

        $this->db->execute("UPDATE niche_research SET status = 'producing', total_courses = ?, completed_courses = 0 WHERE id = ?", [count($selected), $id]);
        Response::success(['queued' => $queued, 'credits_reserved' => $totalCredits, 'voice_provider' => $voiceProvider]);
    }

    public function pauseProduction(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE course_generation_queue SET status = 'failed', error_message = 'Pausiert vom Admin' WHERE webapp_id = ? AND payload->>'$.research_id' = ? AND status = 'pending'", [$wid, (string)$id]);
        Response::success(['paused' => true]);
    }

    public function retryFailed(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $id  = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE course_generation_queue SET status = 'pending', retry_count = 0, error_message = NULL WHERE webapp_id = ? AND payload->>'$.research_id' = ? AND status = 'failed'", [$wid, (string)$id]);
        Response::success(['retried' => true]);
    }

    private function estimateCreditsPerCourse(string $provider): int
    {
        $perLesson = match ($provider) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        return 1 + (5 * $perLesson);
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

<?php
/**
 * CourseBatchCronHandler v1.0
 * Verarbeitet 1 Kurs pro Ausfuehrung aus der Queue.
 * Einbinden in src/cron/run.php unter 'minutely'.
 *
 * Throttling: Max 1 course_complete gleichzeitig (CPU-intensiv).
 * Tool-Generation: Max 2 gleichzeitig (nur API-Calls).
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\PipelineToolGeneratorPatch;
use Glulando\Services\PipelineTranscriptPatch;
use Glulando\Services\TtsService;

class CourseBatchCronHandler
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): void
    {
        // Zuerst tool_generation Tasks (leichtgewichtig)
        $this->processToolTasks();

        // Dann course_complete (schwergewichtig, max 1)
        $this->processCourseTasks();
    }

    private function processToolTasks(): void
    {
        // Max 2 gleichzeitig
        $active = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_generation_queue
             WHERE task_type = 'tool_generation' AND status = 'processing'"
        );
        if (($active->cnt ?? 0) >= 2) return;

        $task = $this->db->queryOne(
            "SELECT * FROM course_generation_queue
             WHERE task_type = 'tool_generation' AND status = 'pending'
             ORDER BY priority ASC, id ASC LIMIT 1"
        );
        if (!$task) return;

        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?",
            [$task->id]
        );

        try {
            $payload = json_decode($task->payload ?? '{}', true);
            $courseId = (int)($payload['course_id'] ?? 0);
            if (!$courseId) throw new \Exception('Keine course_id');

            $result = PipelineToolGeneratorPatch::run($courseId, (int)$task->webapp_id);

            $this->db->execute(
                "UPDATE course_generation_queue SET status = 'done', result = ?, finished_at = NOW() WHERE id = ?",
                [json_encode($result), $task->id]
            );
        } catch (\Throwable $e) {
            $this->handleFailure($task, $e->getMessage());
        }
    }

    private function processCourseTasks(): void
    {
        // Max 1 gleichzeitig
        $active = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_generation_queue
             WHERE task_type = 'course_complete' AND status = 'processing'"
        );
        if (($active->cnt ?? 0) >= 1) return;

        $task = $this->db->queryOne(
            "SELECT * FROM course_generation_queue
             WHERE task_type = 'course_complete' AND status = 'pending'
             ORDER BY priority ASC, id ASC LIMIT 1"
        );
        if (!$task) return;

        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?",
            [$task->id]
        );

        try {
            $payload = json_decode($task->payload ?? '{}', true);
            $userId = (int)($payload['user_id'] ?? 1);
            $voiceProvider = $payload['voice_provider'] ?? 'google';
            $voiceConfig = $payload['voice_config'] ?? [];

            // TTS verfuegbar?
            $tts = TtsService::create((int)$task->webapp_id, $voiceProvider);
            if (!$tts) throw new \Exception("TTS '{$voiceProvider}' nicht konfiguriert");

            set_time_limit(900);
            ignore_user_abort(true);

            $pipeline = new CourseGeneratorPipeline(
                (int)$task->webapp_id, $userId, $voiceProvider, $voiceConfig
            );
            $result = $pipeline->execute($payload);

            if (!$result['success']) {
                throw new \Exception($result['error'] ?? 'Pipeline fehlgeschlagen');
            }

            // Transkripte speichern
            try {
                $job = $this->db->queryOne(
                    "SELECT chapter_results FROM content_generation_jobs WHERE id = ?",
                    [$result['job_id']]
                );
                $chapters = $job ? json_decode($job->chapter_results, true) ?: [] : [];
                PipelineTranscriptPatch::apply($result['course_id'], $chapters);
            } catch (\Throwable $e) {
                error_log("BatchCron Transcript: " . $e->getMessage());
            }

            // Tool-Generation Task in Queue schieben
            if (!empty($payload['auto_tools'])) {
                $this->db->insert(
                    "INSERT INTO course_generation_queue
                     (webapp_id, course_id, task_type, status, priority, payload, created_at)
                     VALUES (?, ?, 'tool_generation', 'pending', 5, ?, NOW())",
                    [
                        $task->webapp_id,
                        $result['course_id'],
                        json_encode(['course_id' => $result['course_id']]),
                    ]
                );
            }

            $this->db->execute(
                "UPDATE course_generation_queue
                 SET status = 'done', course_id = ?, result = ?, finished_at = NOW()
                 WHERE id = ?",
                [$result['course_id'], json_encode($result), $task->id]
            );

        } catch (\Throwable $e) {
            $this->handleFailure($task, $e->getMessage());
        }
    }

    private function handleFailure(object $task, string $error): void
    {
        $retries = (int)$task->retry_count + 1;
        $maxRetries = (int)($task->max_retries ?: 3);

        if ($retries >= $maxRetries) {
            $this->db->execute(
                "UPDATE course_generation_queue
                 SET status = 'failed', retry_count = ?, error_message = ?, finished_at = NOW()
                 WHERE id = ?",
                [$retries, $error, $task->id]
            );
        } else {
            // Zurueck auf pending fuer Retry
            $this->db->execute(
                "UPDATE course_generation_queue
                 SET status = 'pending', retry_count = ?, error_message = ?
                 WHERE id = ?",
                [$retries, $error, $task->id]
            );
        }

        error_log("CourseBatchCron FAIL #{$task->id}: {$error} (retry {$retries}/{$maxRetries})");
    }
}

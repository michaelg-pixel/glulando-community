<?php
/**
 * glulando.de — Course Generation Queue Handler v1.0
 * Cron-basiert: Verarbeitet 1-2 Tasks pro Minute aus course_generation_queue
 * Wird von run.php (minutely) aufgerufen
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\TtsService;

class CourseGenerationQueueHandler
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function run(): void
    {
        // Max 1 Blueprint-Task gleichzeitig (CPU-intensiv)
        $running = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_generation_queue WHERE status = 'processing'"
        );
        if ($running && (int)$running->cnt >= 1) return;

        // Naechsten pending Task holen
        $task = $this->db->queryOne(
            "SELECT * FROM course_generation_queue WHERE status = 'pending' ORDER BY priority ASC, id ASC LIMIT 1"
        );
        if (!$task) return;

        // Lock: processing setzen
        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?",
            [$task->id]
        );

        try {
            $payload = json_decode($task->payload ?: '{}', true);

            match ($task->task_type) {
                'blueprint' => $this->processBlueprint($task, $payload),
                default     => $this->fail($task->id, "Unbekannter Task-Typ: {$task->task_type}"),
            };
        } catch (\Throwable $e) {
            $this->handleError($task, $e->getMessage());
        }
    }

    /**
     * Blueprint-Task: Erstellt einen kompletten Kurs via Pipeline
     */
    private function processBlueprint(object $task, array $payload): void
    {
        $wid    = (int)$task->webapp_id;
        $userId = (int)($payload['user_id'] ?? 0);
        $title  = $payload['title'] ?? 'Unbenannter Kurs';
        $chapters = max(3, min(15, (int)($payload['chapters'] ?? 5)));
        $voiceProvider = $payload['voice_provider'] ?? 'google';
        $voiceConfig = [];

        // TTS verfuegbar?
        $tts = TtsService::create($wid, $voiceProvider);
        if (!$tts) {
            // Fallback auf Google
            $voiceProvider = 'google';
            $tts = TtsService::create($wid, 'google');
            if (!$tts) { $this->fail($task->id, 'Kein TTS-Provider verfuegbar.'); return; }
        }

        // Credits pruefen
        $perLesson = match ($voiceProvider) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        $creditsNeeded = 1 + ($chapters * $perLesson);
        $balance = $this->getCredits($wid);
        if ($balance < $creditsNeeded) {
            $this->fail($task->id, "Nicht genug Credits ({$balance}/{$creditsNeeded}).");
            return;
        }

        // Pipeline ausfuehren
        $pipeline = new CourseGeneratorPipeline($wid, $userId, $voiceProvider, $voiceConfig);
        set_time_limit(900);
        ignore_user_abort(true);

        $input = [
            'topic'    => $title,
            'chapters' => $chapters,
            'level'    => $payload['difficulty'] ?? 'beginner',
            'niche'    => $payload['target_audience'] ?? '',
        ];

        $result = $pipeline->execute($input);

        if ($result['success']) {
            // Credits abziehen
            $this->deductCredits($wid, $creditsNeeded, 'course_mass_production');

            // Kurs-Metadaten setzen
            if (!empty($result['course_id'])) {
                $this->db->execute(
                    "UPDATE courses SET niche = ?, target_audience = ?, generation_status = 'ready' WHERE id = ?",
                    [$payload['niche'] ?? '', $payload['target_audience'] ?? '', $result['course_id']]
                );
            }

            // Research-Counter updaten
            $researchId = $payload['research_id'] ?? null;
            if ($researchId) {
                $this->db->execute(
                    "UPDATE niche_research SET completed_courses = completed_courses + 1 WHERE id = ?",
                    [$researchId]
                );
                // Pruefen ob alle fertig
                $research = $this->db->queryOne("SELECT total_courses, completed_courses FROM niche_research WHERE id = ?", [$researchId]);
                if ($research && (int)$research->completed_courses >= (int)$research->total_courses) {
                    $this->db->execute("UPDATE niche_research SET status = 'done' WHERE id = ?", [$researchId]);
                }
            }

            // Task als done markieren
            $this->db->execute(
                "UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?",
                [$result['course_id'], json_encode(['job_id' => $result['job_id'], 'chapters' => $result['chapters_created']]), $task->id]
            );
        } else {
            $this->handleError($task, $result['error'] ?? 'Pipeline fehlgeschlagen');
        }
    }

    private function handleError(object $task, string $error): void
    {
        $retries = (int)$task->retry_count + 1;
        $maxRetries = (int)$task->max_retries;

        if ($retries >= $maxRetries) {
            $this->fail($task->id, $error);
        } else {
            $this->db->execute(
                "UPDATE course_generation_queue SET status = 'pending', retry_count = ?, error_message = ?, started_at = NULL WHERE id = ?",
                [$retries, $error, $task->id]
            );
        }
        error_log("CourseQueue Error (Task {$task->id}, Retry {$retries}): {$error}");
    }

    private function fail(int $taskId, string $error): void
    {
        $this->db->execute(
            "UPDATE course_generation_queue SET status = 'failed', error_message = ?, finished_at = NOW() WHERE id = ?",
            [$error, $taskId]
        );
    }

    private function getCredits(int $wid): int
    {
        $row = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        return $row ? (int)$row->balance : 0;
    }

    private function deductCredits(int $wid, int $amount, string $feature): void
    {
        $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$amount, $wid]);
        $balance = $this->getCredits($wid);
        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())",
            [$wid, -$amount, $feature, $balance]
        );
    }
}

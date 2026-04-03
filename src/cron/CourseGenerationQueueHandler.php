<?php
/**
 * glulando.de — Course Generation Queue Handler v1.1
 * v1.1: + Auto-Assign Preisstufe + Launch-Preis + Free-Preview bei Massenproduktion
 * Cron-basiert: 1 Task pro Minute aus course_generation_queue
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\CoursePricingStrategy;
use Glulando\Services\CourseUpsellService;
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
        $running = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_generation_queue WHERE status = 'processing'");
        if ($running && (int)$running->cnt >= 1) return;

        $task = $this->db->queryOne("SELECT * FROM course_generation_queue WHERE status = 'pending' ORDER BY priority ASC, id ASC LIMIT 1");
        if (!$task) return;

        $this->db->execute("UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?", [$task->id]);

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

    private function processBlueprint(object $task, array $payload): void
    {
        $wid    = (int)$task->webapp_id;
        $userId = (int)($payload['user_id'] ?? 0);
        $title  = $payload['title'] ?? 'Unbenannter Kurs';
        $chapters = max(3, min(60, (int)($payload['chapters'] ?? 5)));
        $voiceProvider = $payload['voice_provider'] ?? 'google';

        $tts = TtsService::create($wid, $voiceProvider);
        if (!$tts) { $voiceProvider = 'google'; $tts = TtsService::create($wid, 'google'); }
        if (!$tts) { $this->fail($task->id, 'Kein TTS-Provider.'); return; }

        $perLesson = match ($voiceProvider) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        $creditsNeeded = 1 + ($chapters * $perLesson);
        $balance = $this->getCredits($wid);
        if ($balance < $creditsNeeded) { $this->fail($task->id, "Credits: {$balance}/{$creditsNeeded}"); return; }

        $pipeline = new CourseGeneratorPipeline($wid, $userId, $voiceProvider, []);
        set_time_limit(900);
        ignore_user_abort(true);

        $result = $pipeline->execute([
            'topic' => $title, 'chapters' => $chapters,
            'level' => $payload['difficulty'] ?? 'beginner',
            'niche' => $payload['target_audience'] ?? '',
        ]);

        if ($result['success'] && !empty($result['course_id'])) {
            $courseId = (int)$result['course_id'];
            $this->deductCredits($wid, $creditsNeeded, 'course_mass_production');

            // === v1.1: Preisstufe + Launch-Preis + Free-Preview ===
            $this->postProcessCourse($wid, $courseId, $payload);

            // Research-Counter
            $rid = $payload['research_id'] ?? null;
            if ($rid) {
                $this->db->execute("UPDATE niche_research SET completed_courses = completed_courses + 1 WHERE id = ?", [$rid]);
                $r = $this->db->queryOne("SELECT total_courses, completed_courses FROM niche_research WHERE id = ?", [$rid]);
                if ($r && (int)$r->completed_courses >= (int)$r->total_courses) {
                    $this->db->execute("UPDATE niche_research SET status = 'done' WHERE id = ?", [$rid]);
                }
            }

            $this->db->execute("UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?",
                [$courseId, json_encode(['job_id' => $result['job_id'], 'chapters' => $result['chapters_created']]), $task->id]);
        } else {
            $this->handleError($task, $result['error'] ?? 'Pipeline fehlgeschlagen');
        }
    }

    /**
     * v1.1: Nach Kurserstellung automatisch:
     * 1. Preisstufe zuordnen (basierend auf chapters/price_suggestion)
     * 2. Erste 2 Videos als Free Preview markieren
     * 3. Launch-Preis setzen (30 Tage -30%)
     * 4. Metadaten speichern
     */
    private function postProcessCourse(int $wid, int $courseId, array $payload): void
    {
        // 1. Preisstufe zuordnen
        $chapters = (int)($payload['chapters'] ?? 5);
        $priceSugg = (float)($payload['price_suggestion'] ?? 0);
        $tierId = $payload['tier_id'] ?? CoursePricingStrategy::suggestTier($wid, $chapters, $priceSugg);

        if ($tierId) {
            $tier = $this->db->queryOne("SELECT price_eur FROM course_price_tiers WHERE id = ?", [$tierId]);
            if ($tier) {
                $this->db->execute("UPDATE courses SET price_tier_id = ?, price = ?, access_level = 'premium' WHERE id = ?",
                    [$tierId, $tier->price_eur, $courseId]);
            }
        }

        // 2. Erste 2 Videos als Free Preview
        $this->db->execute(
            "UPDATE course_videos SET is_free_preview = 1 WHERE course_id = ? ORDER BY sort_order ASC LIMIT 2",
            [$courseId]
        );
        $this->db->execute("UPDATE courses SET free_preview_count = 2 WHERE id = ?", [$courseId]);

        // 3. Launch-Preis (30 Tage -30%)
        CourseUpsellService::setLaunchPrice($courseId, 30);

        // 4. Metadaten
        $this->db->execute(
            "UPDATE courses SET niche = ?, target_audience = ?, course_goal = ?, generation_status = 'ready' WHERE id = ?",
            [$payload['niche'] ?? '', $payload['target_audience'] ?? '', $payload['selling_point'] ?? '', $courseId]
        );

        error_log("[CourseQueue] PostProcess: Course {$courseId} → Tier {$tierId}, 2 Free Previews, Launch-Preis gesetzt");
    }

    private function handleError(object $task, string $error): void
    {
        $retries = (int)$task->retry_count + 1;
        if ($retries >= (int)$task->max_retries) { $this->fail($task->id, $error); }
        else { $this->db->execute("UPDATE course_generation_queue SET status = 'pending', retry_count = ?, error_message = ?, started_at = NULL WHERE id = ?", [$retries, $error, $task->id]); }
        error_log("CourseQueue Error (Task {$task->id}, Retry {$retries}): {$error}");
    }

    private function fail(int $id, string $err): void
    {
        $this->db->execute("UPDATE course_generation_queue SET status = 'failed', error_message = ?, finished_at = NOW() WHERE id = ?", [$err, $id]);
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
        $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$wid, -$amount, $feature, $balance]);
    }
}

<?php
/**
 * glulando.de — Course Generation Queue Handler v2.0
 * v2.0: Stale-Job-Recovery — processing-Jobs >15 Min automatisch zurücksetzen
 * v1.9: FIX TTS-Fallback — createBestAvailable() statt hartkodiert 'google'
 * v1.8: + Workshop Video-Generierung via Queue (task_type='workshop')
 * v1.7: Auto-queue tools nach Blueprint-Erfolg
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\CoursePricingStrategy;
use Glulando\Services\CourseUpsellService;
use Glulando\Services\CourseToolGeneratorService;
use Glulando\Services\WorkshopVideoService;
use Glulando\Services\TtsService;

class CourseGenerationQueueHandler
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): void
    {
        $this->resetStaleJobs();
        $running = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_generation_queue WHERE status = 'processing'");
        if ($running && (int)$running->cnt >= 3) return;
        $task = $this->db->queryOne("SELECT * FROM course_generation_queue WHERE status = 'pending' ORDER BY priority ASC, id ASC LIMIT 1");
        if (!$task) return;
        $this->db->execute("UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?", [$task->id]);
        try { $payload = json_decode($task->payload ?: '{}', true);
            match ($task->task_type) {
                'blueprint', 'course_complete' => $this->processBlueprint($task, $payload),
                'tools', 'tool_generation' => $this->processTools($task, $payload),
                'workshop' => $this->processWorkshop($task, $payload),
                default => $this->fail($task->id, "Unbekannter Typ: {$task->task_type}")
            };
        } catch (\Throwable $e) { $this->handleError($task, $e->getMessage()); }
    }

    /** v2.0: Zombie-Jobs erkennen und zurücksetzen (>15 Min processing) */
    private function resetStaleJobs(): void
    {
        $stale = $this->db->query("SELECT id, retry_count, max_retries FROM course_generation_queue WHERE status = 'processing' AND started_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
        foreach ($stale as $job) {
            $retry = (int)$job->retry_count + 1;
            if ($retry >= (int)$job->max_retries) {
                $this->db->execute("UPDATE course_generation_queue SET status = 'failed', error_message = 'Stale-Recovery: Timeout nach 15 Min', finished_at = NOW() WHERE id = ?", [$job->id]);
            } else {
                $this->db->execute("UPDATE course_generation_queue SET status = 'pending', retry_count = ?, error_message = 'Stale-Recovery: Retry nach Timeout', started_at = NULL WHERE id = ?", [$retry, $job->id]);
            }
        }
    }

    /** v1.8: Workshop-Video generieren */
    private function processWorkshop(object $task, array $payload): void
    {
        $wid = (int)$task->webapp_id;
        $roomId = (int)($payload['room_id'] ?? 0);
        if (!$roomId) { $this->fail($task->id, 'Keine room_id.'); return; }

        $bal = $this->getCredits($wid);
        if ($bal < 15) { $this->fail($task->id, "Credits: {$bal}/15"); return; }

        set_time_limit(600);
        ignore_user_abort(true);

        $svc = new WorkshopVideoService();
        $result = $svc->generate($roomId, $wid);

        if ($result['success']) {
            $duration = (int)($result['duration'] ?? 0);
            $credits = max(10, min(30, (int)ceil($duration / 120) * 5 + 10));
            $this->deductCredits($wid, $credits, 'workshop_video');

            $this->db->execute(
                "UPDATE course_generation_queue SET status = 'done', result = ?, finished_at = NOW() WHERE id = ?",
                [json_encode([
                    'video_url'   => $result['video_url'] ?? null,
                    'duration'    => $duration,
                    'sections'    => $result['sections'] ?? 0,
                    'render_mode' => $result['render_mode'] ?? 'unknown',
                    'credits'     => $credits,
                ]), $task->id]
            );

            $admin = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
            if ($admin) {
                $room = $this->db->queryOne("SELECT title FROM group_coaching_rooms WHERE id = ?", [$roomId]);
                $this->db->insert(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'workshop', ?, ?, ?, 0, NOW())",
                    [$admin->id, $wid, "\xF0\x9F\x8E\xAC Workshop-Video fertig!", ($room->title ?? 'Workshop') . " ist bereit.", "/group-coaching/{$roomId}"]
                );
            }
        } else {
            $this->handleError($task, $result['error'] ?? 'Workshop-Video fehlgeschlagen');
        }
    }

    private function processBlueprint(object $task, array $payload): void
    {
        $wid = (int)$task->webapp_id; $uid = (int)($payload['user_id'] ?? 0);
        $chapters = max(3, min(60, (int)($payload['chapters'] ?? 5)));
        $lang = $payload['language'] ?? 'de';
        $vp = $payload['voice_provider'] ?? 'google';

        // v1.9: Smart TTS-Fallback — erst gewaehlten Provider, dann besten verfuegbaren
        $tts = TtsService::create($wid, $vp);
        if (!$tts) {
            $tts = TtsService::createBestAvailable($wid);
            if ($tts) $vp = $tts->getProvider();
        }
        if (!$tts) {
            $avail = implode(', ', ['google_tts', 'openai_tts', 'elevenlabs']);
            $this->fail($task->id, "Kein TTS-Provider konfiguriert. Bitte einen Voice-Provider hinterlegen ({$avail}).");
            return;
        }

        $pl = match ($vp) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        $cr = 1 + ($chapters * $pl); $bal = $this->getCredits($wid);
        if ($bal < $cr) { $this->fail($task->id, "Credits: {$bal}/{$cr}"); return; }
        $pipe = new CourseGeneratorPipeline($wid, $uid, $vp, []); set_time_limit(900); ignore_user_abort(true);
        $result = $pipe->execute([
            'topic'       => $payload['title'] ?? 'Kurs',
            'chapters'    => $chapters,
            'level'       => $payload['difficulty'] ?? 'beginner',
            'niche'       => $payload['target_audience'] ?? '',
            'language'    => $lang,
            'image_count' => 1,
        ]);
        if ($result['success'] && !empty($result['course_id'])) {
            $cid = (int)$result['course_id']; $this->deductCredits($wid, $cr, 'course_mass_production'); $this->postProcessCourse($wid, $cid, $payload);
            $rid = $payload['research_id'] ?? null;
            if ($rid) { $this->db->execute("UPDATE niche_research SET completed_courses = completed_courses + 1 WHERE id = ?", [$rid]); $r = $this->db->queryOne("SELECT total_courses, completed_courses FROM niche_research WHERE id = ?", [$rid]); if ($r && (int)$r->completed_courses >= (int)$r->total_courses) $this->db->execute("UPDATE niche_research SET status = 'done' WHERE id = ?", [$rid]); }
            $this->db->execute("UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?", [$cid, json_encode(['chapters' => $result['chapters_created'], 'voice_provider' => $vp]), $task->id]);

            if (!empty($payload['auto_tools'])) {
                $this->db->insert(
                    "INSERT INTO course_generation_queue (webapp_id, course_id, task_type, status, priority, payload, created_at) VALUES (?, ?, 'tools', 'pending', 5, ?, NOW())",
                    [$wid, $cid, json_encode(['course_id' => $cid, 'user_id' => $uid])]
                );
            }
        } else { $this->handleError($task, $result['error'] ?? 'Pipeline fehlgeschlagen'); }
    }

    private function processTools(object $task, array $payload): void
    {
        $wid = (int)$task->webapp_id; $courseId = (int)($task->course_id ?: ($payload['course_id'] ?? 0));
        $userId = (int)($payload['user_id'] ?? 0); $personalized = !empty($payload['personalized']);
        $toolId = (int)($payload['tool_id'] ?? 0);
        if (!$courseId) { $this->fail($task->id, 'Keine course_id.'); return; }
        $bal = $this->getCredits($wid);
        if ($bal < 2) { $this->fail($task->id, "Credits: {$bal}/2"); return; }
        set_time_limit(300); $svc = new CourseToolGeneratorService();
        if ($personalized && $toolId) {
            $ok = $svc->buildTool($toolId, $wid); $this->deductCredits($wid, 2, 'personalized_tool');
            $result = ['ideas' => 0, 'built' => $ok ? 1 : 0, 'personalized' => true];
            if ($ok && $userId) {
                $tool = $this->db->queryOne("SELECT name FROM course_tools WHERE id = ?", [$toolId]);
                $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'course_tools', ?, ?, ?, 0, NOW())", [$userId, $wid, "\xE2\x9A\xA1 " . ($tool->name ?? 'Tool') . " ist fertig!", "Tool wurde erstellt!", "/dashboard?course={$courseId}&tab=tools"]);
            }
        } else {
            $existing = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_tools WHERE course_id = ? AND code_status = 'ready'", [$courseId]);
            if ($existing && (int)$existing->cnt > 0) { $this->db->execute("UPDATE course_generation_queue SET status = 'done', result = '{\"skipped\":\"exist\"}', finished_at = NOW() WHERE id = ?", [$task->id]); return; }
            $result = $svc->generateForCourse($courseId, $wid);
            $this->deductCredits($wid, min(3 + $result['built'], 8), 'course_tool_generation');
            if ($userId && $result['built'] > 0) {
                $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);
                $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'course_tools', ?, ?, ?, 0, NOW())", [$userId, $wid, "\xF0\x9F\x9B\xA0 Bonus-Tools!", "{$result['built']} Tools bereit!", "/dashboard?course={$courseId}&tab=tools"]);
            }
        }
        $this->db->execute("UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?", [$courseId, json_encode($result), $task->id]);
    }

    private function postProcessCourse(int $wid, int $cid, array $p): void
    {
        $ch = (int)($p['chapters'] ?? 5); $tid = $p['tier_id'] ?? CoursePricingStrategy::suggestTier($wid, $ch, (float)($p['price_suggestion'] ?? 0));
        if ($tid) { $t = $this->db->queryOne("SELECT price_eur FROM course_price_tiers WHERE id = ?", [$tid]); if ($t) $this->db->execute("UPDATE courses SET price_tier_id = ?, price = ?, access_level = 'premium' WHERE id = ?", [$tid, $t->price_eur, $cid]); }
        $this->db->execute("UPDATE course_videos SET is_free_preview = 1 WHERE course_id = ? ORDER BY sort_order ASC LIMIT 2", [$cid]);
        $this->db->execute("UPDATE courses SET free_preview_count = 2 WHERE id = ?", [$cid]);
        CourseUpsellService::setLaunchPrice($cid, 30);
        $this->db->execute("UPDATE courses SET niche = ?, target_audience = ?, course_goal = ?, generation_status = 'ready' WHERE id = ?", [$p['niche']??'', $p['target_audience']??'', $p['selling_point']??'', $cid]);
    }

    private function handleError(object $t, string $e): void { $r = (int)$t->retry_count + 1; if ($r >= (int)$t->max_retries) $this->fail($t->id, $e); else $this->db->execute("UPDATE course_generation_queue SET status = 'pending', retry_count = ?, error_message = ?, started_at = NULL WHERE id = ?", [$r, $e, $t->id]); }
    private function fail(int $id, string $e): void { $this->db->execute("UPDATE course_generation_queue SET status = 'failed', error_message = ?, finished_at = NOW() WHERE id = ?", [$e, $id]); }
    private function getCredits(int $w): int { $r = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$w]); return $r ? (int)$r->balance : 0; }
    private function deductCredits(int $w, int $a, string $f): void { $this->db->execute("UPDATE webapp_credits SET balance = balance - ? WHERE webapp_id = ?", [$a, $w]); $b = $this->getCredits($w); $this->db->insert("INSERT INTO credit_transactions (webapp_id, amount, type, feature_key, balance_after, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())", [$w, -$a, $f, $b]); }
}

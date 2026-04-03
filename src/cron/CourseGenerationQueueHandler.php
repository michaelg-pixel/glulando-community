<?php
/**
 * glulando.de — Course Generation Queue Handler v1.4
 * v1.4: + Personalisierte Tools aus dem Verkaufsgespraech
 *        Agent empfiehlt Tool → Member sagt ja → Tool wird gebaut
 * v1.3: Tools erst beim KAUF, nicht bei Erstellung
 */

namespace Glulando\Cron;

use Glulando\Core\Database;
use Glulando\Services\CourseGeneratorPipeline;
use Glulando\Services\CoursePricingStrategy;
use Glulando\Services\CourseUpsellService;
use Glulando\Services\CourseToolGeneratorService;
use Glulando\Services\TtsService;

class CourseGenerationQueueHandler
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): void
    {
        $running = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_generation_queue WHERE status = 'processing'");
        if ($running && (int)$running->cnt >= 1) return;
        $task = $this->db->queryOne("SELECT * FROM course_generation_queue WHERE status = 'pending' ORDER BY priority ASC, id ASC LIMIT 1");
        if (!$task) return;
        $this->db->execute("UPDATE course_generation_queue SET status = 'processing', started_at = NOW() WHERE id = ?", [$task->id]);
        try { $payload = json_decode($task->payload ?: '{}', true);
            match ($task->task_type) { 'blueprint' => $this->processBlueprint($task, $payload), 'tools' => $this->processTools($task, $payload), default => $this->fail($task->id, "Unbekannter Typ: {$task->task_type}") };
        } catch (\Throwable $e) { $this->handleError($task, $e->getMessage()); }
    }

    private function processBlueprint(object $task, array $payload): void
    {
        $wid = (int)$task->webapp_id; $uid = (int)($payload['user_id'] ?? 0);
        $chapters = max(3, min(60, (int)($payload['chapters'] ?? 5)));
        $vp = $payload['voice_provider'] ?? 'google';
        $tts = TtsService::create($wid, $vp); if (!$tts) { $vp = 'google'; $tts = TtsService::create($wid, 'google'); }
        if (!$tts) { $this->fail($task->id, 'Kein TTS.'); return; }
        $pl = match ($vp) { 'elevenlabs'=>12, 'cartesia'=>8, 'openai'=>9, default=>7 };
        $cr = 1 + ($chapters * $pl); $bal = $this->getCredits($wid);
        if ($bal < $cr) { $this->fail($task->id, "Credits: {$bal}/{$cr}"); return; }
        $pipe = new CourseGeneratorPipeline($wid, $uid, $vp, []); set_time_limit(900); ignore_user_abort(true);
        $result = $pipe->execute(['topic'=>$payload['title']??'Kurs','chapters'=>$chapters,'level'=>$payload['difficulty']??'beginner','niche'=>$payload['target_audience']??'']);
        if ($result['success'] && !empty($result['course_id'])) {
            $cid = (int)$result['course_id']; $this->deductCredits($wid, $cr, 'course_mass_production'); $this->postProcessCourse($wid, $cid, $payload);
            $rid = $payload['research_id'] ?? null;
            if ($rid) { $this->db->execute("UPDATE niche_research SET completed_courses = completed_courses + 1 WHERE id = ?", [$rid]); $r = $this->db->queryOne("SELECT total_courses, completed_courses FROM niche_research WHERE id = ?", [$rid]); if ($r && (int)$r->completed_courses >= (int)$r->total_courses) $this->db->execute("UPDATE niche_research SET status = 'done' WHERE id = ?", [$rid]); }
            $this->db->execute("UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?", [$cid, json_encode(['chapters' => $result['chapters_created']]), $task->id]);
        } else { $this->handleError($task, $result['error'] ?? 'Pipeline fehlgeschlagen'); }
    }

    /**
     * v1.4: Zwei Modi — personalisiert (aus Chat) oder standard (aus Kauf)
     */
    private function processTools(object $task, array $payload): void
    {
        $wid = (int)$task->webapp_id;
        $courseId = (int)($payload['course_id'] ?? 0);
        $userId = (int)($payload['user_id'] ?? 0);
        $personalized = !empty($payload['personalized']);
        $toolId = (int)($payload['tool_id'] ?? 0);
        if (!$courseId) { $this->fail($task->id, 'Keine course_id.'); return; }

        $bal = $this->getCredits($wid);
        if ($bal < 2) { $this->fail($task->id, "Credits: {$bal}/2"); return; }

        set_time_limit(300);
        $svc = new CourseToolGeneratorService();

        if ($personalized && $toolId) {
            // v1.4: PERSONALISIERTES Tool — Agent hat es im Chat vorgeschlagen
            $ok = $svc->buildTool($toolId, $wid);
            $this->deductCredits($wid, 2, 'personalized_tool');
            $result = ['ideas' => 0, 'built' => $ok ? 1 : 0, 'personalized' => true];

            if ($ok && $userId) {
                $tool = $this->db->queryOne("SELECT name FROM course_tools WHERE id = ?", [$toolId]);
                $toolName = $tool->name ?? 'Dein Tool';

                // Push: "Dein persoenliches Tool ist fertig!"
                $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'course_tools', ?, ?, ?, 0, NOW())",
                    [$userId, $wid, "\xE2\x9A\xA1 {$toolName} ist fertig!", "Dein persoenliches Tool wurde erstellt! Probier es gleich aus.", "/dashboard?course={$courseId}&tab=tools"]);

                $this->db->insert("INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_event, message, priority, created_at) VALUES (?, ?, ?, ?, 9, NOW())",
                    [$wid, $userId, "tool_built_{$toolId}", "Dein \"{$toolName}\" ist fertig! Ich hab ihn genau fuer dich gebaut. Schau ihn dir an und sag mir wie du ihn findest!"]);
            }
        } else {
            // Standard-Modus: Alle Tools fuer Kurs generieren (bei Kauf)
            $existing = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_tools WHERE course_id = ? AND code_status = 'ready'", [$courseId]);
            if ($existing && (int)$existing->cnt > 0) {
                $this->db->execute("UPDATE course_generation_queue SET status = 'done', result = '{\"skipped\":\"exist\"}', finished_at = NOW() WHERE id = ?", [$task->id]);
                return;
            }
            $result = $svc->generateForCourse($courseId, $wid);
            $this->deductCredits($wid, min(3 + $result['built'], 8), 'course_tool_generation');

            if ($userId && $result['built'] > 0) {
                $course = $this->db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);
                $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'course_tools', ?, ?, ?, 0, NOW())",
                    [$userId, $wid, "\xF0\x9F\x9B\xA0 Bonus-Tools freigeschaltet!", "{$result['built']} Tools fuer \"" . ($course->title ?? 'Kurs') . "\" sind bereit!", "/dashboard?course={$courseId}&tab=tools"]);
                $this->db->insert("INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_event, message, priority, created_at) VALUES (?, ?, ?, ?, 8, NOW())",
                    [$wid, $userId, "tools_ready_{$courseId}", "Deine Bonus-Tools sind fertig! {$result['built']} interaktive Tools warten auf dich."]);
            }
        }

        $this->db->execute("UPDATE course_generation_queue SET status = 'done', course_id = ?, result = ?, finished_at = NOW() WHERE id = ?",
            [$courseId, json_encode($result), $task->id]);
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

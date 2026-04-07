<?php
/**
 * glulando.de — Course Production Controller v1.4
 * v1.4: ETA-Fix — realistische Zeitschaetzung statt linearer Extrapolation
 * v1.3: done/failed/total Counts
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseProductionController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function queueOverview(array $params = []): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $counts = $this->db->queryOne(
            "SELECT COUNT(*) as total, SUM(status='done') as done, SUM(status='failed') as failed,
                    SUM(status='pending') as pending, SUM(status='processing') as processing
             FROM course_generation_queue WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$wid]
        );

        $tasks = $this->db->query(
            "SELECT q.id, q.status, q.payload->>'$.title' as title,
                    q.payload->>'$.chapters' as chapters, q.payload->>'$.research_id' as research_id
             FROM course_generation_queue q
             WHERE q.webapp_id = ? AND q.status IN ('pending','processing')
             ORDER BY q.status DESC, q.priority ASC, q.id ASC", [$wid]
        );

        $items = [];
        foreach ($tasks ?: [] as $t) {
            $progress = null;
            if ($t->status === 'processing') {
                $job = $this->db->queryOne(
                    "SELECT pipeline_step, pipeline_progress, pipeline_total, started_at
                     FROM content_generation_jobs WHERE webapp_id = ? AND status = 'processing'
                     ORDER BY id DESC LIMIT 1", [$wid]
                );
                if ($job) {
                    $total = (int)$job->pipeline_total;
                    $current = (int)$job->pipeline_progress;
                    $pct = $total > 0 ? round(($current / $total) * 100) : 0;
                    $chapCount = $total > 1 ? (int)(($total - 1) / 5) : (int)($t->chapters ?: 5);

                    // v1.4: Realistische ETA — ~90s pro Kapitel-Zyklus (script+tts+image+render+upload)
                    $elapsed = $job->started_at ? time() - strtotime($job->started_at) : 0;
                    if ($pct >= 20 && $elapsed > 60) {
                        // Ab 20%: lineare Extrapolation (dann zuverlaessig)
                        $estTotal = round($elapsed / ($pct / 100));
                        $etaSec = max(0, $estTotal - $elapsed);
                    } else {
                        // Unter 20%: Schaetzung basierend auf Kapitelzahl
                        $remainChaps = max(0, $chapCount - (int)(($current - 1) / 5));
                        $etaSec = $remainChaps * 90; // ~90 Sekunden pro Kapitel
                    }

                    $progress = [
                        'step' => $job->pipeline_step, 'current' => $current,
                        'total' => $total, 'percent' => $pct, 'eta_sec' => $etaSec,
                    ];
                }
            }
            $items[] = [
                'id' => (int)$t->id, 'title' => $t->title ?: 'Kurs',
                'chapters' => (int)($t->chapters ?: 5), 'status' => $t->status,
                'research_id' => (int)($t->research_id ?: 0), 'progress' => $progress,
            ];
        }

        Response::success([
            'active' => count($items), 'done' => (int)($counts->done ?? 0),
            'failed' => (int)($counts->failed ?? 0), 'total' => (int)($counts->total ?? 0),
            'pending' => (int)($counts->pending ?? 0), 'processing' => (int)($counts->processing ?? 0),
            'tasks' => $items,
        ]);
    }

    public function getStatus(array $params): void
    {
        $this->auth(); $wid = $GLOBALS['webapp_id'] ?? 0; $id = (int)($params['id'] ?? 0);
        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }
        $selected = json_decode($research->selected_courses ?: '[]', true);
        $queueItems = $this->db->query("SELECT id, course_id, task_type, status, error_message, finished_at FROM course_generation_queue WHERE webapp_id = ? AND payload->>'$.research_id' = ? ORDER BY priority, id", [$wid, (string)$id]);
        $total = count($queueItems ?: []); $done = 0; $failed = 0;
        foreach ($queueItems ?: [] as $qi) { if ($qi->status === 'done') $done++; if ($qi->status === 'failed') $failed++; }
        $courses = [];
        if ($research->status === 'producing' || $research->status === 'done') {
            $courses = $this->db->query("SELECT id, title, status, generation_status, thumbnail_url FROM courses WHERE webapp_id = ? AND niche = ? ORDER BY id DESC LIMIT 200", [$wid, $research->niche_input]);
        }
        Response::success([
            'research'=>['id'=>$research->id,'niche'=>$research->niche_input,'market'=>$research->market??'','status'=>$research->status,'total'=>$research->total_courses,'completed'=>$research->completed_courses],
            'selected'=>$selected,'queue_total'=>$total,'queue_done'=>$done,'queue_failed'=>$failed,
            'queue_percent'=>$total>0?round(($done/$total)*100):0,'courses'=>$courses?:[],'credits_balance'=>$this->getCredits($wid),
        ]);
    }

    public function startProduction(array $params): void
    {
        $user = $this->auth(); $wid = $GLOBALS['webapp_id'] ?? 0; $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: []; $vp = $input['voice_provider'] ?? 'google';
        $research = $this->db->queryOne("SELECT * FROM niche_research WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$research) { Response::error('Nicht gefunden.', 404); return; }
        if ($research->status === 'producing') { Response::error('Produktion laeuft bereits.', 422); return; }
        $selected = json_decode($research->selected_courses ?: '[]', true);
        if (empty($selected)) { Response::error('Keine Kurse ausgewaehlt.', 422); return; }
        $cpc = $this->estimateCreditsPerCourse($vp); $tc = count($selected) * $cpc; $bal = $this->getCredits($wid);
        if ($bal < $tc) { Response::error("Credits: {$bal}/{$tc}", 422); return; }
        $market = $research->market ?? ''; $queued = 0;
        foreach ($selected as $idx => $c) {
            $this->db->insert("INSERT INTO course_generation_queue (webapp_id, task_type, status, priority, payload, created_at) VALUES (?, 'blueprint', 'pending', ?, ?, NOW())",
                [$wid, 10+$idx, json_encode(['research_id'=>$id,'course_index'=>$idx,'title'=>$c['title']??'Kurs '.($idx+1),'subtitle'=>$c['subtitle']??'','target_audience'=>$c['target_audience']??'','chapters'=>$c['chapters']??5,'difficulty'=>$c['difficulty']??'beginner','niche'=>$research->niche_input,'language'=>$research->language??'de','market'=>$market,'voice_provider'=>$vp,'user_id'=>$user->sub])]);
            $queued++;
        }
        $this->db->execute("UPDATE niche_research SET status='producing', total_courses=?, completed_courses=0 WHERE id=?", [count($selected), $id]);
        Response::success(['queued'=>$queued,'credits_reserved'=>$tc,'voice_provider'=>$vp]);
    }

    public function pauseProduction(array $params): void
    { $this->auth(); $wid=$GLOBALS['webapp_id']??0; $id=(int)($params['id']??0); $this->db->execute("UPDATE course_generation_queue SET status='failed',error_message='Pausiert' WHERE webapp_id=? AND payload->>'$.research_id'=? AND status='pending'",[$wid,(string)$id]); Response::success(['paused'=>true]); }

    public function retryFailed(array $params): void
    { $this->auth(); $wid=$GLOBALS['webapp_id']??0; $id=(int)($params['id']??0); $this->db->execute("UPDATE course_generation_queue SET status='pending',retry_count=0,error_message=NULL WHERE webapp_id=? AND payload->>'$.research_id'=? AND status='failed'",[$wid,(string)$id]); Response::success(['retried'=>true]); }

    private function estimateCreditsPerCourse(string $p): int { return 1+(5*match($p){'elevenlabs'=>12,'cartesia'=>8,'openai'=>9,default=>7}); }
    private function getCredits(int $w): int { $r=$this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?",[$w]); return $r?(int)$r->balance:0; }
    private function auth(): object { $u=$GLOBALS['auth_user']??null; if(!$u){Response::error('Nicht autorisiert',401);exit;} return $u; }
}

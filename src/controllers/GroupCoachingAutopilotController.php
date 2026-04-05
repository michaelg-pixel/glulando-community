<?php
/**
 * GroupCoachingAutopilotController v4.2 — CTA-Fix + Kurs-Titel
 * v4.2: FIX CTA-Felder werden gesetzt (cta_enabled, cta_url, cta_text)
 *        FIX Kurs-Titel in target_course_title fuer Frontend
 * v4.1: + Community-Post + Sales-Kontext + Follow-up
 * v4.0: Kurs-Katalog-aware Workshop-Videos
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingPitchService;
use Glulando\Services\GcAutonomousSalesService;
use Glulando\Services\GroupCoachingLiveService;

class GroupCoachingAutopilotController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function getStatus(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne("SELECT gc_autopilot_enabled,gc_autopilot_auto_approve,gc_autopilot_max_per_week,gc_autopilot_last_run FROM community_ai_config WHERE webapp_id=?",[$wid]);
        $proposals = $this->db->query("SELECT p.*,r.status AS room_status,r.evergreen_video_url,c.title AS course_title FROM gc_autopilot_proposals p LEFT JOIN group_coaching_rooms r ON p.room_id=r.id LEFT JOIN courses c ON p.target_course_id=c.id WHERE p.webapp_id=? ORDER BY p.created_at DESC LIMIT 10",[$wid]);
        $thisWeek = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $active = $this->db->query("SELECT r.id,r.title,r.status,r.scheduled_at,r.evergreen_video_url,r.target_course_id,c.title AS course_title FROM group_coaching_rooms r LEFT JOIN courses c ON r.target_course_id=c.id WHERE r.webapp_id=? AND r.ai_generated=1 AND r.status IN('scheduled','live') ORDER BY r.scheduled_at ASC",[$wid]);
        $vq = $this->db->query("SELECT id,status,error_message FROM course_generation_queue WHERE webapp_id=? AND task_type='workshop' AND status IN('pending','processing')",[$wid]);
        $totalCourses = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM courses WHERE webapp_id=? AND status='published'",[$wid])->c??0);
        $coveredCourses = (int)($this->db->queryOne("SELECT COUNT(DISTINCT target_course_id) AS c FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND target_course_id IS NOT NULL",[$wid])->c??0);
        Response::success(['enabled'=>(bool)($cfg->gc_autopilot_enabled??0),'max_per_week'=>(int)($cfg->gc_autopilot_max_per_week??3),'last_run'=>$cfg->gc_autopilot_last_run??null,'proposals'=>$proposals,'created_this_week'=>$thisWeek,'active_sessions'=>$active,'video_queue'=>$vq,'total_courses'=>$totalCourses,'covered_courses'=>$coveredCourses]);
    }

    public function toggle(): void
    {
        $wid = $this->wid(); $d = $this->input();
        $this->db->execute("UPDATE community_ai_config SET gc_autopilot_enabled=?,gc_autopilot_auto_approve=1,gc_autopilot_max_per_week=? WHERE webapp_id=?",
            [(int)!empty($d['enabled']),min(7,max(1,(int)($d['max_per_week']??3))),$wid]);
        Response::success(['ok'=>true]);
    }

    public function generateProposal(): void
    {
        $result = self::createAndApprove($this->wid());
        $result ? Response::success($result,'Workshop wird erstellt') : Response::error('Kein passender Kurs ohne Workshop gefunden.',500);
    }

    public function approveProposal(array $params): void
    {
        $wid = $this->wid(); $pid = (int)($params['id']??0);
        $p = $this->db->queryOne("SELECT * FROM gc_autopilot_proposals WHERE id=? AND webapp_id=? AND status='pending'",[$pid,$wid]);
        if (!$p) { Response::error('Nicht gefunden',404); return; }
        Response::success(['room_id'=>self::createEvergreenRoom($this->db,$p,$wid)]);
    }

    public function rejectProposal(array $params): void
    {
        $this->db->execute("UPDATE gc_autopilot_proposals SET status='rejected' WHERE id=? AND webapp_id=?",[(int)($params['id']??0),$this->wid()]);
        Response::success(['ok'=>true]);
    }

    public static function cronCheck(): int
    {
        $db = Database::getInstance(); $count = 0;
        foreach ($db->query("SELECT webapp_id FROM community_ai_config WHERE gc_autopilot_enabled=1") as $cfg) {
            try {
                $wid = (int)$cfg->webapp_id;
                $tw = (int)($db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
                $max = (int)($db->queryOne("SELECT gc_autopilot_max_per_week FROM community_ai_config WHERE webapp_id=?",[$wid])->gc_autopilot_max_per_week??3);
                if ($tw >= $max) continue;
                if (self::createAndApprove($wid)) { $db->execute("UPDATE community_ai_config SET gc_autopilot_last_run=NOW() WHERE webapp_id=?",[$wid]); $count++; }
            } catch (\Throwable $e) { error_log("[GC-Auto] wid={$cfg->webapp_id}: ".$e->getMessage()); }
        }
        return $count;
    }

    public static function cronLifecycle(): array
    {
        $db = Database::getInstance(); $stats = ['started'=>0,'ended'=>0,'pitched'=>0,'followups'=>0];
        foreach ($db->query("SELECT id,webapp_id FROM group_coaching_rooms WHERE ai_generated=1 AND status='scheduled' AND evergreen_enabled=1 AND evergreen_video_url IS NOT NULL AND scheduled_at<=NOW()") as $r) {
            try { $db->execute("UPDATE group_coaching_rooms SET status='live',started_at=NOW() WHERE id=?",[$r->id]); (new GroupCoachingLiveService())->onGoLive($r->id); $stats['started']++; } catch (\Throwable $e) {} }
        foreach ($db->query("SELECT id,auto_pitch_enabled FROM group_coaching_rooms WHERE ai_generated=1 AND status='live' AND started_at IS NOT NULL AND DATE_ADD(started_at, INTERVAL GREATEST(duration_minutes,1440) MINUTE)<=NOW()") as $r) {
            try {
                if ($r->auto_pitch_enabled) { if ((new CoachingPitchService())->generateEndPitch($r->id)) $stats['pitched']++; }
                $db->execute("UPDATE group_coaching_rooms SET status='ended',ended_at=NOW() WHERE id=?",[$r->id]);
                try { (new \Glulando\Services\CoachingNotificationService())->onSessionEnded($r->id); } catch (\Throwable $e) {}
                try { $stats['followups'] += GcAutonomousSalesService::followUpAfterSession($r->id); } catch (\Throwable $e) { error_log("[GC-Followup] Room {$r->id}: ".$e->getMessage()); }
                $stats['ended']++;
            } catch (\Throwable $e) {} }
        return $stats;
    }

    private static function createAndApprove(int $wid): ?array
    {
        $db = Database::getInstance(); $ctrl = new self();
        $courseCatalog = $ctrl->loadFullCourseCatalog($wid);
        if (empty($courseCatalog)) return null;

        $coveredIds = array_map(fn($r) => (int)$r->target_course_id, $db->query("SELECT DISTINCT target_course_id FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND target_course_id IS NOT NULL",[$wid]));
        $uncovered = array_filter($courseCatalog, fn($c) => !in_array((int)$c['id'], $coveredIds));
        if (empty($uncovered)) $uncovered = $courseCatalog;

        $signals = $ctrl->gatherSignals($wid);
        $proposal = $ctrl->askAiForProposal($wid, $signals, array_values($uncovered));
        if (!$proposal) return null;

        $targetCourseId = $ctrl->matchCourseId($wid, $proposal['target_course'] ?? '');

        $pid = $db->insert("INSERT INTO gc_autopilot_proposals (webapp_id,title,description,ai_system_prompt,suggested_max_participants,suggested_duration_minutes,suggested_scheduled_at,pitch_text,push_text,reasoning,community_signals,target_course_id,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'approved')",
            [$wid,$proposal['title'],$proposal['description'],$proposal['system_prompt'],(int)($proposal['max_participants']??20),(int)($proposal['duration']??45),$proposal['scheduled_at']??null,$proposal['pitch_text']??'',$proposal['push_text']??'',$proposal['reasoning']??'',json_encode($signals,JSON_UNESCAPED_UNICODE),$targetCourseId]);

        $roomId = self::createEvergreenRoom($db, (object)array_merge($proposal,['id'=>$pid,'suggested_max_participants'=>(int)($proposal['max_participants']??20),'suggested_duration_minutes'=>(int)($proposal['duration']??45),'suggested_scheduled_at'=>$proposal['scheduled_at']??null,'ai_system_prompt'=>$proposal['system_prompt'],'push_text'=>$proposal['push_text']??'','target_course_id'=>$targetCourseId]), $wid);

        $db->execute("UPDATE gc_autopilot_proposals SET room_id=? WHERE id=?",[$roomId,$pid]);
        return ['proposal_id'=>$pid,'room_id'=>$roomId,'title'=>$proposal['title'],'target_course'=>$proposal['target_course']??null];
    }

    private function loadFullCourseCatalog(int $wid): array
    {
        $courses = $this->db->query("SELECT c.id, c.title, c.description, c.category, c.niche, c.target_audience, c.course_goal, c.price, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id=c.id) AS lessons, (SELECT COALESCE(SUM(duration_seconds),0) FROM course_videos cv WHERE cv.course_id=c.id) AS total_secs, (SELECT GROUP_CONCAT(cv.title ORDER BY cv.sort_order SEPARATOR ', ') FROM course_videos cv WHERE cv.course_id=c.id LIMIT 10) AS lesson_list FROM courses c WHERE c.webapp_id=? AND c.status='published' ORDER BY c.sort_order", [$wid]);
        $products = $this->db->query("SELECT ref_course_id, price_eur, benefits, pain_points, target_audience AS prod_audience, ai_pitch_hint, purchase_url FROM product_catalog WHERE webapp_id=? AND active=1 AND ref_course_id IS NOT NULL",[$wid]);
        $prodMap = []; foreach ($products as $p) $prodMap[(int)$p->ref_course_id] = $p;
        $catalog = [];
        foreach ($courses as $c) {
            $prod = $prodMap[(int)$c->id] ?? null;
            $catalog[] = ['id'=>(int)$c->id,'title'=>$c->title,'description'=>mb_substr($c->description??'',0,300),'niche'=>$c->niche,'target_audience'=>$c->target_audience?:($prod->prod_audience??''),'course_goal'=>$c->course_goal,'lessons'=>(int)$c->lessons,'duration_min'=>$c->total_secs?round($c->total_secs/60):null,'lesson_titles'=>$c->lesson_list,'price'=>$prod?(float)$prod->price_eur:($c->price?(float)$c->price:null),'benefits'=>$prod->benefits??null,'pain_points'=>$prod->pain_points??null,'pitch_hint'=>$prod->ai_pitch_hint??null,'purchase_url'=>$prod->purchase_url??null];
        }
        return $catalog;
    }

    private function matchCourseId(int $wid, string $courseRef): ?int
    {
        if (empty($courseRef)) return null;
        if (is_numeric($courseRef)) { $c = $this->db->queryOne("SELECT id FROM courses WHERE id=? AND webapp_id=?",[(int)$courseRef,$wid]); return $c?(int)$c->id:null; }
        $c = $this->db->queryOne("SELECT id FROM courses WHERE webapp_id=? AND title LIKE ? AND status='published' LIMIT 1",[$wid,'%'.mb_substr($courseRef,0,50).'%']);
        return $c?(int)$c->id:null;
    }

    /** v4.2: CTA-Felder + Kurs-Titel automatisch setzen */
    private static function createEvergreenRoom(Database $db, object $p, int $wid): int
    {
        $admin = $db->queryOne("SELECT id FROM users WHERE tenant_id=(SELECT tenant_id FROM webapps WHERE id=?) AND role='admin' LIMIT 1",[$wid]);
        $scheduledAt = $p->suggested_scheduled_at ?? date('Y-m-d\TH:i:s', strtotime('+3 days'));
        $targetCourseId = $p->target_course_id ?? null;
        $aiPrompt = $p->ai_system_prompt ?? '';

        $roomId = $db->insert(
            "INSERT INTO group_coaching_rooms (webapp_id,title,description,scheduled_at,duration_minutes,max_participants,ai_enabled,ai_provider,ai_model,ai_system_prompt,rag_enabled,voice_enabled,voice_provider,context_loading_enabled,pre_questions_enabled,reminder_enabled,waitlist_enabled,auto_pitch_enabled,ai_generated,target_course_id,evergreen_enabled,session_mode,credit_tier,status,created_by) VALUES (?,?,?,?,?,?,1,'gemini','gemini-2.5-flash-lite',?,1,0,'none',1,1,1,0,1,1,?,1,'evergreen','basic','scheduled',?)",
            [$wid,$p->title,$p->description??null,$scheduledAt,(int)($p->suggested_duration_minutes??45),(int)($p->suggested_max_participants??20),$aiPrompt,$targetCourseId,$admin->id??null]);

        // v4.2 FIX: CTA-Felder + Kurs-Titel automatisch setzen
        if ($targetCourseId) {
            $course = $db->queryOne("SELECT c.title, c.price, cpt.price_eur, pc.purchase_url FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id LEFT JOIN product_catalog pc ON pc.ref_course_id = c.id AND pc.webapp_id = c.webapp_id AND pc.active = 1 WHERE c.id = ?", [$targetCourseId]);

            if ($course) {
                $tn = $db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$wid]);
                $sub = $tn->subdomain ?? 'app';
                $checkoutUrl = $course->purchase_url ?: "https://{$sub}.glulando.de/courses/{$targetCourseId}/checkout";
                $price = (float)($course->price_eur ?: $course->price ?: 0);
                $priceStr = $price > 0 ? number_format($price, 0, ',', '.') . ' EUR' : '';
                $ctaText = $priceStr ? "Jetzt sichern — {$priceStr}" : 'Jetzt Kurs sichern';

                $db->execute(
                    "UPDATE group_coaching_rooms SET cta_enabled = 1, cta_text = ?, cta_url = ?, target_course_title = ? WHERE id = ?",
                    [$ctaText, $checkoutUrl, $course->title ?? '', $roomId]
                );
            }
        }

        // Sales-Kontext in KI-Prompt
        try {
            $salesCtx = GcAutonomousSalesService::enrichPrompt($wid, $roomId);
            if ($salesCtx) $db->execute("UPDATE group_coaching_rooms SET ai_system_prompt = CONCAT(COALESCE(ai_system_prompt,''), ?) WHERE id = ?", [$salesCtx, $roomId]);
        } catch (\Throwable $e) { error_log("[GC-Sales] Prompt: ".$e->getMessage()); }

        // Workshop-Video Queue
        $db->insert("INSERT INTO course_generation_queue (webapp_id,task_type,status,priority,payload,created_at) VALUES (?,'workshop','pending',5,?,NOW())",
            [$wid, json_encode(['room_id'=>$roomId,'title'=>$p->title,'description'=>$p->description??'','target_course_id'=>$targetCourseId,'duration_minutes'=>(int)($p->suggested_duration_minutes??45)])]);

        try { (new GroupCoachingLiveService())->onScheduled($roomId); } catch (\Throwable $e) {}
        if (!empty($p->push_text)) { try { (new \Glulando\Services\PushService())->sendToWebapp($wid,$p->title,$p->push_text,'/group-coaching/'.$roomId,'member'); } catch (\Throwable $e) {} }
        try { GcAutonomousSalesService::announceInFeed($wid, $roomId); } catch (\Throwable $e) { error_log("[GC-Announce] ".$e->getMessage()); }

        return $roomId;
    }

    private function gatherSignals(int $wid): array
    {
        $s = [];
        $s['members_total'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='member'",[$wid])->c??0);
        $s['active_7d'] = (int)($this->db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $topics = $this->db->query("SELECT content FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) ORDER BY comments_count DESC LIMIT 5",[$wid]);
        $s['top_topics'] = array_map(fn($p) => mb_substr($p->content,0,100), $topics);
        $questions = $this->db->query("SELECT content FROM chat_messages WHERE session_id IN (SELECT id FROM chat_sessions WHERE webapp_id=?) AND role='user' AND content LIKE '%?%' AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY created_at DESC LIMIT 5",[$wid]);
        $s['recent_questions'] = array_map(fn($q) => mb_substr($q->content,0,100), $questions);
        return $s;
    }

    private function askAiForProposal(int $wid, array $s, array $courses): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini',$wid);
        if (!$key) return null;
        $nextSlot = date('Y-m-d',strtotime('+3 days')).'T18:00:00';
        $courseList = '';
        foreach ($courses as $c) {
            $courseList .= "\n[KURS #{$c['id']}] {$c['title']}";
            if ($c['description']) $courseList .= "\n  Beschreibung: " . mb_substr($c['description'],0,200);
            if ($c['lessons']) $courseList .= "\n  Lektionen: {$c['lessons']}" . ($c['lesson_titles'] ? " ({$c['lesson_titles']})" : '');
            if ($c['target_audience']) $courseList .= "\n  Zielgruppe: {$c['target_audience']}";
            if ($c['pain_points']) $courseList .= "\n  Pain Points: " . mb_substr($c['pain_points'],0,150);
            if ($c['price']) $courseList .= "\n  Preis: " . number_format($c['price'],0,',','.') . " EUR";
            $courseList .= "\n";
        }
        $prompt = "Du bist der KI-Community-Agent. Erstelle einen Workshop der Members begeistert und am Ende zum KAUF eines bestimmten Kurses fuehrt.\n\nCOMMUNITY: {$s['members_total']} Members, {$s['active_7d']} aktiv\nTrending: " . implode(' | ', array_slice($s['top_topics'],0,3)) . "\nFragen: " . implode(' | ', array_slice($s['recent_questions'],0,3)) . "\n\n{$courseList}\n\nNUR JSON:\n{\"title\":\"...\",\"description\":\"2-3 Saetze\",\"system_prompt\":\"Du bist der KI-Coach...\",\"max_participants\":20,\"duration\":45,\"scheduled_at\":\"{$nextSlot}\",\"pitch_text\":\"...\",\"push_text\":\"Max 160 Zeichen\",\"reasoning\":\"...\",\"target_course\":\"Kurs-ID oder Titel\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>45,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['maxOutputTokens'=>2000,'temperature'=>0.7]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res,true)['candidates'][0]['content']['parts'][0]['text']??'';
        if (!$text) return null;
        if (preg_match('/\{[\s\S]*\}/m',$text,$m)) { $p = json_decode($m[0],true); if ($p && !empty($p['title'])) return $p; }
        return null;
    }

    private function wid(): int
    {
        $u = $GLOBALS['auth_user']??null; if (!$u) { Response::error('Auth',401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1",[$u->sub]);
        if (!$w) { Response::error('WebApp',404); exit; } return (int)$w->id;
    }
    private function input(): array { return json_decode(file_get_contents('php://input'),true)?:[]; }
}

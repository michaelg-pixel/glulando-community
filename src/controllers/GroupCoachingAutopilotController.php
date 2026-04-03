<?php
/**
 * GroupCoachingAutopilotController v2.1 — Voice-Clone Fix
 * v2.1: Voice-Config (ElevenLabs Voice ID + Provider) wird beim Auto-Create gesetzt
 * v2.0: Vollautonomer Lifecycle: Create → Announce → Start → Welcome → Pitch → End
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingPitchService;
use Glulando\Services\GroupCoachingLiveService;
use Glulando\Services\GroupCoachingEnhanceService;

class GroupCoachingAutopilotController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function getStatus(): void
    {
        $wid = $this->wid();
        $cfg = $this->db->queryOne("SELECT gc_autopilot_enabled,gc_autopilot_auto_approve,gc_autopilot_max_per_week,gc_autopilot_last_run FROM community_ai_config WHERE webapp_id=?",[$wid]);
        $proposals = $this->db->query("SELECT p.*,r.status AS room_status FROM gc_autopilot_proposals p LEFT JOIN group_coaching_rooms r ON p.room_id=r.id WHERE p.webapp_id=? ORDER BY p.created_at DESC LIMIT 10",[$wid]);
        $thisWeek = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $lifecycle = $this->db->query("SELECT id,title,status,scheduled_at,duration_minutes,voice_enabled,voice_id FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND status IN('scheduled','live') ORDER BY scheduled_at ASC",[$wid]);
        Response::success(['enabled'=>(bool)($cfg->gc_autopilot_enabled??0),'auto_approve'=>(bool)($cfg->gc_autopilot_auto_approve??1),'max_per_week'=>(int)($cfg->gc_autopilot_max_per_week??3),'last_run'=>$cfg->gc_autopilot_last_run??null,'proposals'=>$proposals,'created_this_week'=>$thisWeek,'active_sessions'=>$lifecycle]);
    }

    public function toggle(): void
    {
        $wid = $this->wid(); $d = $this->input();
        $this->db->execute("UPDATE community_ai_config SET gc_autopilot_enabled=?,gc_autopilot_auto_approve=?,gc_autopilot_max_per_week=? WHERE webapp_id=?",
            [(int)!empty($d['enabled']),(int)($d['auto_approve']??1),min(7,max(1,(int)($d['max_per_week']??3))),$wid]);
        Response::success(['ok'=>true]);
    }

    public function generateProposal(): void
    {
        $wid = $this->wid();
        $result = self::createAndApprove($wid);
        $result ? Response::success($result,'Session erstellt') : Response::error('KI konnte keinen Vorschlag erstellen.',500);
    }

    public function approveProposal(array $params): void
    {
        $wid = $this->wid(); $pid = (int)($params['id']??0);
        $p = $this->db->queryOne("SELECT * FROM gc_autopilot_proposals WHERE id=? AND webapp_id=? AND status='pending'",[$pid,$wid]);
        if (!$p) { Response::error('Nicht gefunden',404); return; }
        $roomId = self::createRoomFromProposal($this->db, $p, $wid);
        Response::success(['room_id'=>$roomId],'Session erstellt');
    }

    public function rejectProposal(array $params): void
    {
        $this->db->execute("UPDATE gc_autopilot_proposals SET status='rejected' WHERE id=? AND webapp_id=?",[(int)($params['id']??0),$this->wid()]);
        Response::success(['ok'=>true]);
    }

    // ═══ CRON: Vollautonomer Lifecycle ═══

    public static function cronCheck(): int
    {
        $db = Database::getInstance();
        $cfgs = $db->query("SELECT webapp_id FROM community_ai_config WHERE gc_autopilot_enabled=1");
        $count = 0;
        foreach ($cfgs as $cfg) {
            try {
                $wid = (int)$cfg->webapp_id;
                $thisWeek = (int)($db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_rooms WHERE webapp_id=? AND ai_generated=1 AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
                $max = (int)($db->queryOne("SELECT gc_autopilot_max_per_week FROM community_ai_config WHERE webapp_id=?",[$wid])->gc_autopilot_max_per_week??3);
                if ($thisWeek >= $max) continue;
                $ctrl = new self();
                $signals = $ctrl->gatherSignals($wid);
                if (!$ctrl->communityReady($signals)) continue;
                self::createAndApprove($wid);
                $db->execute("UPDATE community_ai_config SET gc_autopilot_last_run=NOW() WHERE webapp_id=?",[$wid]);
                $count++;
            } catch (\Throwable $e) { error_log("[GC-Auto] wid={$cfg->webapp_id}: ".$e->getMessage()); }
        }
        return $count;
    }

    public static function cronLifecycle(): array
    {
        $db = Database::getInstance();
        $stats = ['started'=>0,'ended'=>0,'pitched'=>0];

        $toStart = $db->query("SELECT id,webapp_id,title FROM group_coaching_rooms WHERE ai_generated=1 AND status='scheduled' AND scheduled_at<=NOW()");
        foreach ($toStart as $r) {
            try {
                $db->execute("UPDATE group_coaching_rooms SET status='live',started_at=NOW() WHERE id=?",[$r->id]);
                (new GroupCoachingLiveService())->onGoLive($r->id);
                try { (new GroupCoachingEnhanceService())->autoWelcome($r->id); } catch (\Throwable $e) {}
                $stats['started']++;
            } catch (\Throwable $e) { error_log("[GC-Life] start #{$r->id}: ".$e->getMessage()); }
        }

        $toEnd = $db->query("SELECT id,webapp_id,title,auto_pitch_enabled FROM group_coaching_rooms WHERE ai_generated=1 AND status='live' AND started_at IS NOT NULL AND DATE_ADD(started_at, INTERVAL duration_minutes MINUTE) <= NOW()");
        foreach ($toEnd as $r) {
            try {
                if ($r->auto_pitch_enabled) {
                    $pitch = (new CoachingPitchService())->generateEndPitch($r->id);
                    if ($pitch) $stats['pitched']++;
                }
                try { (new GroupCoachingEnhanceService())->autoWrapUp($r->id); } catch (\Throwable $e) {}
                $db->execute("UPDATE group_coaching_rooms SET status='ended',ended_at=NOW() WHERE id=?",[$r->id]);
                try { self::generateSummary($db, $r->id); } catch (\Throwable $e) {}
                try { (new \Glulando\Services\CoachingNotificationService())->onSessionEnded($r->id); } catch (\Throwable $e) {}
                $stats['ended']++;
            } catch (\Throwable $e) { error_log("[GC-Life] end #{$r->id}: ".$e->getMessage()); }
        }
        return $stats;
    }

    // ═══ INTERNE METHODEN ═══

    private static function createAndApprove(int $wid): ?array
    {
        $db = Database::getInstance();
        $ctrl = new self();
        $signals = $ctrl->gatherSignals($wid);
        $proposal = $ctrl->askAiForProposal($wid, $signals);
        if (!$proposal) return null;

        $pid = $db->insert("INSERT INTO gc_autopilot_proposals (webapp_id,title,description,ai_system_prompt,suggested_max_participants,suggested_duration_minutes,suggested_scheduled_at,pitch_text,push_text,reasoning,community_signals,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,'approved')",
            [$wid,$proposal['title'],$proposal['description'],$proposal['system_prompt'],(int)($proposal['max_participants']??10),(int)($proposal['duration']??45),$proposal['scheduled_at']??null,$proposal['pitch_text']??'',$proposal['push_text']??'',$proposal['reasoning']??'',json_encode($signals,JSON_UNESCAPED_UNICODE)]);

        $roomId = self::createRoomFromProposal($db, (object)array_merge($proposal,['id'=>$pid,'suggested_max_participants'=>(int)($proposal['max_participants']??10),'suggested_duration_minutes'=>(int)($proposal['duration']??45),'suggested_scheduled_at'=>$proposal['scheduled_at']??null,'ai_system_prompt'=>$proposal['system_prompt'],'push_text'=>$proposal['push_text']??'']), $wid);

        $db->execute("UPDATE gc_autopilot_proposals SET room_id=? WHERE id=?",[$roomId,$pid]);
        return ['proposal_id'=>$pid,'room_id'=>$roomId,'title'=>$proposal['title'],'scheduled_at'=>$proposal['scheduled_at']];
    }

    /**
     * ★ Raum erstellen — MIT Voice-Clone (ElevenLabs) aus Admin-Config
     */
    private static function createRoomFromProposal(Database $db, object $p, int $wid): int
    {
        $admin = $db->queryOne("SELECT id FROM users WHERE tenant_id=(SELECT tenant_id FROM webapps WHERE id=?) AND role='admin' LIMIT 1",[$wid]);

        // ★ Voice-Config laden: ElevenLabs Voice ID + Provider
        $voiceCfg = $db->queryOne("SELECT elevenlabs_voice_id, elevenlabs_api_key FROM webapp_api_configs WHERE webapp_id=?",[$wid]);
        $voiceId = $voiceCfg->elevenlabs_voice_id ?? null;
        $hasElevenlabs = !empty($voiceCfg->elevenlabs_api_key) && strlen($voiceCfg->elevenlabs_api_key) > 10;
        $voiceEnabled = $hasElevenlabs && $voiceId ? 1 : 0;
        $voiceProvider = $voiceEnabled ? 'elevenlabs' : 'openai_tts';

        // Fallback: wenn kein ElevenLabs, OpenAI TTS prüfen
        if (!$voiceEnabled) {
            $oaiKey = $voiceCfg->openai_api_key ?? null;
            if (!$oaiKey) {
                $oaiCfg = $db->queryOne("SELECT openai_api_key FROM webapp_api_configs WHERE webapp_id=?",[$wid]);
                $oaiKey = $oaiCfg->openai_api_key ?? null;
            }
            if ($oaiKey && strlen($oaiKey) > 10) {
                $voiceEnabled = 1;
                $voiceProvider = 'openai_tts';
                $voiceId = 'alloy'; // Default OpenAI voice
            }
        }

        // ★ Credit-Tier: smart wenn Voice aktiv, sonst basic
        $creditTier = $voiceEnabled ? 'smart' : 'basic';

        $roomId = $db->insert(
            "INSERT INTO group_coaching_rooms (webapp_id,title,description,scheduled_at,duration_minutes,max_participants,ai_enabled,ai_provider,ai_model,ai_system_prompt,rag_enabled,voice_enabled,voice_provider,voice_id,voice_auto_play,context_loading_enabled,pre_questions_enabled,reminder_enabled,waitlist_enabled,auto_pitch_enabled,ai_generated,credit_tier,status,created_by) VALUES (?,?,?,?,?,?,1,'gemini','gemini-2.0-flash',?,1,?,?,?,1,1,1,1,1,1,1,?,'scheduled',?)",
            [$wid,$p->title,$p->description??null,$p->suggested_scheduled_at,(int)($p->suggested_duration_minutes??45),(int)($p->suggested_max_participants??10),$p->ai_system_prompt??null,$voiceEnabled,$voiceProvider,$voiceId,$creditTier,$admin->id??null]);

        // Community-Post + Push
        try { (new GroupCoachingLiveService())->onScheduled($roomId); } catch (\Throwable $e) {}
        if (!empty($p->push_text)) {
            try {
                $push = new \Glulando\Services\PushService();
                $push->sendToWebapp($wid, $p->title, $p->push_text, '/group-coaching/'.$roomId, 'member');
            } catch (\Throwable $e) {}
        }
        return $roomId;
    }

    private static function generateSummary(Database $db, int $roomId): void
    {
        $room = $db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?",[$roomId]);
        if (!$room) return;
        $msgs = $db->query("SELECT m.role,m.content,u.name AS user_name FROM group_coaching_messages m LEFT JOIN users u ON m.user_id=u.id WHERE m.room_id=? AND m.moderation_status='approved' ORDER BY m.created_at ASC",[$roomId]);
        if (count($msgs) < 3) return;
        $pCount = (int)($db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM group_coaching_participants WHERE room_id=?",[$roomId])->c??0);
        $t = ''; foreach ($msgs as $m) { $t .= "[".($m->role==='assistant'?'KI':($m->user_name??'User'))."]: ".mb_substr($m->content,0,200)."\n"; }
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini',$room->webapp_id);
        if (!$key) return;
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>20,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>"Fasse diese Coaching-Session zusammen als JSON: {\"summary_text\":\"...\",\"key_topics\":[...],\"action_items\":[...]}\n\n{$t}"]]]],
                'generationConfig'=>['maxOutputTokens'=>600]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res,true)['candidates'][0]['content']['parts'][0]['text']??'';
        if (preg_match('/\{[\s\S]*\}/m',$text,$m)) {
            $parsed = json_decode($m[0],true);
            $db->insert("INSERT INTO group_coaching_summaries(room_id,summary_text,key_topics,action_items,participant_count,message_count) VALUES(?,?,?,?,?,?)",
                [$roomId,$parsed['summary_text']??$text,json_encode($parsed['key_topics']??[]),json_encode($parsed['action_items']??[]),$pCount,count($msgs)]);
        }
    }

    // ═══ Signale ═══
    private function gatherSignals(int $wid): array
    {
        $s = [];
        $s['members_total'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM users u JOIN webapps w ON w.tenant_id=u.tenant_id WHERE w.id=? AND u.role='member'",[$wid])->c??0);
        $s['active_7d'] = (int)($this->db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $s['posts_7d'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $s['avg_comments'] = round((float)($this->db->queryOne("SELECT AVG(comments_count) AS a FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->a??0),1);
        $s['chat_sessions_7d'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM chat_sessions WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY)",[$wid])->c??0);
        $s['courses'] = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM courses WHERE webapp_id=? AND status='published'",[$wid])->c??0);
        $s['last_gc'] = $this->db->queryOne("SELECT MAX(scheduled_at) AS d FROM group_coaching_rooms WHERE webapp_id=? AND status IN('scheduled','live','ended')",[$wid])->d??null;
        $s['days_since_gc'] = $s['last_gc'] ? (int)((time()-strtotime($s['last_gc']))/86400) : 999;
        $topics = $this->db->query("SELECT content FROM posts WHERE webapp_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) ORDER BY comments_count DESC LIMIT 5",[$wid]);
        $s['top_topics'] = array_map(fn($p) => mb_substr($p->content,0,100), $topics);
        $questions = $this->db->query("SELECT content FROM chat_messages WHERE session_id IN (SELECT id FROM chat_sessions WHERE webapp_id=?) AND role='user' AND content LIKE '%?%' AND created_at>=DATE_SUB(NOW(),INTERVAL 7 DAY) ORDER BY created_at DESC LIMIT 5",[$wid]);
        $s['recent_questions'] = array_map(fn($q) => mb_substr($q->content,0,100), $questions);
        $s['course_titles'] = array_map(fn($c) => $c->title, $this->db->query("SELECT title FROM courses WHERE webapp_id=? AND status='published' ORDER BY sort_order LIMIT 5",[$wid]));
        return $s;
    }

    private function communityReady(array $s): bool
    {
        if ($s['members_total'] < 2) return false;
        if ($s['days_since_gc'] < 2) return false;
        return true;
    }

    private function askAiForProposal(int $wid, array $s): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini',$wid);
        if (!$key) return null;
        $nextSlot = date('Y-m-d',strtotime('+2 days')).'T18:00:00';
        $courseTitles = !empty($s['course_titles']) ? implode(', ',$s['course_titles']) : 'keine';
        $prompt = "Du bist der KI-Community-Agent. Erstelle ein Gruppencoaching das Members begeistert UND zum Kursverkauf fuehrt.

COMMUNITY: {$s['members_total']} Members, {$s['active_7d']} aktiv, {$s['posts_7d']} Posts/Woche
Trending: ".implode(' | ',array_slice($s['top_topics'],0,3))."
Fragen: ".implode(' | ',array_slice($s['recent_questions'],0,3))."
Verfuegbare Kurse: {$courseTitles}
Tage seit letztem GC: {$s['days_since_gc']}

ZIELE: 1. Members echten Mehrwert geben 2. Natuerlich zum Kursverkauf fuehren 3. Thema passt zu Kursen

REGELN:
- Teilnehmer: min 3, max ".min(30,$s['members_total'])."
- Dauer: 30-60 Min
- System-Prompt: KI-Coach moderiert, geht auf Fragen ein, empfiehlt am Ende passenden Kurs
- Push-Text: max 160 Zeichen, Neugier + Dringlichkeit

NUR JSON: {\"title\":\"...\",\"description\":\"...\",\"system_prompt\":\"...\",\"max_participants\":N,\"duration\":N,\"scheduled_at\":\"{$nextSlot}\",\"pitch_text\":\"...\",\"push_text\":\"...\",\"reasoning\":\"...\",\"target_course\":\"...\"}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>30,
            CURLOPT_POSTFIELDS=>json_encode(['contents'=>[['parts'=>[['text'=>$prompt]]]],'generationConfig'=>['maxOutputTokens'=>1500,'temperature'=>0.8]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res,true)['candidates'][0]['content']['parts'][0]['text']??'';
        if (!$text) return null;
        if (preg_match('/\{[\s\S]*\}/m',$text,$m)) {
            $parsed = json_decode($m[0],true);
            if ($parsed && !empty($parsed['title'])) return $parsed;
        }
        return null;
    }

    private function wid(): int
    {
        $u = $GLOBALS['auth_user']??null;
        if (!$u) { Response::error('Auth',401); exit; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1",[$u->sub]);
        if (!$w) { Response::error('WebApp',404); exit; }
        return (int)$w->id;
    }
    private function input(): array { return json_decode(file_get_contents('php://input'),true)?:[]; }
}

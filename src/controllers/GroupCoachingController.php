<?php
/**
 * glulando.de — GroupCoachingController v3.1
 *
 * v3.1: HOTFIX API-Key-Lookup nutzt jetzt IntegrationKeyHelper (webapp_api_integrations
 *       AES-encrypted), Fallback auf webapp_api_configs + .env. Gemini/Claude/OpenAI/
 *       ElevenLabs-Calls liefern jetzt error_log wenn null returnt wird.
 * v3.0: HOTFIX coach_memory Spalten korrigiert (memory_key/memory_value).
 * v2.9: + evergreen_video_url im CREATE.
 * v2.8: HOTFIX processAutoTransitions kein Push.
 * v2.7: Auto-Live + Admin-Bypass in joinRoom.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Helpers\IntegrationKeyHelper;
use Glulando\Services\CoachingNotificationService;
use Glulando\Services\CreditService;
use Glulando\Services\GroupCoachingLiveService;
use Glulando\Services\GroupCoachingEnhanceService;
use Glulando\Services\GroupCoachingI18nHelper;

class GroupCoachingController
{
    private Database $db;
    private const BOOL_FIELDS = ['ai_enabled','rag_enabled','voice_enabled','voice_auto_play','context_loading_enabled','allow_direct_messages','waitlist_enabled','pre_questions_enabled','reminder_enabled','noshow_followup_enabled','cta_enabled'];
    private const CTA_FIELDS = ['cta_enabled','cta_text','cta_url','cta_delay_minutes','cta_duration_minutes','cta_style','cta_bg_color'];

    public function __construct() { $this->db = Database::getInstance(); }
    private function castBools(array &$d): void { foreach (self::BOOL_FIELDS as $f) { if (array_key_exists($f, $d)) $d[$f] = (int)(bool)$d[$f]; } }

    private function saveCtaFields(int $roomId, array $d): void
    {
        $sets = []; $bind = [];
        foreach (self::CTA_FIELDS as $f) {
            if (array_key_exists($f, $d)) { $sets[] = "$f=?"; $bind[] = $d[$f]; }
        }
        if (!empty($sets)) {
            $bind[] = $roomId;
            $this->db->execute("UPDATE group_coaching_rooms SET " . implode(',', $sets) . " WHERE id=?", $bind);
        }
    }

    private function saveMediaFields(int $roomId, array $d): void
    {
        $sets = []; $bind = [];
        if (array_key_exists('evergreen_video_url', $d)) {
            $url = $d['evergreen_video_url'] ?: null;
            $sets[] = "evergreen_video_url=?"; $bind[] = $url;
            $sets[] = "evergreen_enabled=?";   $bind[] = $url ? 1 : 0;
        }
        if (array_key_exists('evergreen_video_thumbnail', $d)) {
            $sets[] = "evergreen_video_thumbnail=?"; $bind[] = $d['evergreen_video_thumbnail'] ?: null;
        }
        if (!empty($sets)) {
            $bind[] = $roomId;
            $this->db->execute("UPDATE group_coaching_rooms SET " . implode(',', $sets) . " WHERE id=?", $bind);
        }
    }

    private function processAutoTransitions(int $webappId): void
    {
        try {
            $due = $this->db->query(
                "SELECT id FROM group_coaching_rooms
                 WHERE webapp_id = ? AND status = 'scheduled'
                 AND scheduled_at IS NOT NULL AND scheduled_at <= NOW()
                 LIMIT 10",
                [$webappId]
            );
            foreach ($due as $r) {
                $this->db->execute(
                    "UPDATE group_coaching_rooms SET status='live', started_at=NOW() WHERE id=?",
                    [$r->id]
                );
                $this->db->execute(
                    "UPDATE posts SET content = REPLACE(content, '[gc-rsvp:', '[gc-join:'), is_pinned = 1
                     WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ?",
                    [$webappId, $r->id]
                );
            }
            $this->db->execute(
                "UPDATE group_coaching_rooms SET status='ended', ended_at=NOW()
                 WHERE webapp_id = ? AND status = 'live'
                 AND COALESCE(started_at, scheduled_at) IS NOT NULL
                 AND DATE_ADD(COALESCE(started_at, scheduled_at), INTERVAL duration_minutes MINUTE) <= NOW()",
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log("GC AutoTransitions: " . $e->getMessage());
        }
    }

    public function adminListRooms(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $this->processAutoTransitions((int)$webapp->id);
        $rooms = $this->db->query("SELECT gcr.*, u.name AS created_by_name, (SELECT COUNT(*) FROM group_coaching_participants p WHERE p.room_id = gcr.id AND p.status = 'active') AS active_participants, (SELECT COUNT(*) FROM group_coaching_messages m WHERE m.room_id = gcr.id) AS total_messages, (SELECT COUNT(*) FROM group_coaching_waitlist w WHERE w.room_id = gcr.id AND w.status = 'waiting') AS waitlist_count, (SELECT COUNT(*) FROM group_coaching_pre_questions pq WHERE pq.room_id = gcr.id AND pq.status = 'open') AS pre_question_count FROM group_coaching_rooms gcr LEFT JOIN users u ON gcr.created_by = u.id WHERE gcr.webapp_id = ? ORDER BY gcr.status = 'live' DESC, gcr.scheduled_at DESC, gcr.created_at DESC", [$webapp->id]);
        Response::success(['rooms' => $rooms, 'credit_balance' => (new CreditService())->getWebappBalance($webapp->id)]);
    }

    public function adminCreateRoom(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user); $d = $this->input(); $this->castBools($d);
        if (empty($d['title'])) Response::error('Titel ist erforderlich', 422);
        $voiceId = $d['voice_id'] ?? null;
        if (!$voiceId) { $cfg = $this->db->queryOne("SELECT elevenlabs_voice_id FROM webapp_api_configs WHERE webapp_id = ?", [$webapp->id]); $voiceId = $cfg->elevenlabs_voice_id ?? null; }
        $tier = $d['credit_tier'] ?? 'basic';
        if (!in_array($tier, ['basic','smart','premium'])) $tier = 'basic';
        if ($tier !== 'basic') { $cs = new CreditService(); $cost = $cs->getCost($tier === 'premium' ? 'coaching_premium' : 'coaching_smart'); if (!$cs->webappHasCredits($webapp->id, $cost)) Response::error("Nicht genug Credits. Ben\u{00f6}tigt: {$cost}", 402); }
        $roomId = $this->db->insert("INSERT INTO group_coaching_rooms (webapp_id,title,description,thumbnail_url,scheduled_at,duration_minutes,max_participants,access_level,ai_enabled,ai_provider,ai_model,ai_system_prompt,rag_enabled,voice_enabled,voice_provider,voice_id,voice_auto_play,context_loading_enabled,context_max_memories,moderation_mode,allow_direct_messages,waitlist_enabled,pre_questions_enabled,reminder_enabled,noshow_followup_enabled,credit_tier,status,created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)", [$webapp->id,$d['title'],$d['description']??null,$d['thumbnail_url']??null,$d['scheduled_at']??null,(int)($d['duration_minutes']??60),(int)($d['max_participants']??10),$d['access_level']??'member',$d['ai_enabled']??1,$d['ai_provider']??'gemini',$d['ai_model']??'gemini-2.0-flash',$d['ai_system_prompt']??null,$d['rag_enabled']??1,$d['voice_enabled']??1,$d['voice_provider']??'elevenlabs',$voiceId,$d['voice_auto_play']??0,$d['context_loading_enabled']??1,(int)($d['context_max_memories']??10),$d['moderation_mode']??'open',$d['allow_direct_messages']??0,$d['waitlist_enabled']??1,$d['pre_questions_enabled']??1,$d['reminder_enabled']??1,$d['noshow_followup_enabled']??1,$tier,!empty($d['scheduled_at'])?'scheduled':'draft',$user->sub]);
        $this->saveCtaFields($roomId, $d);
        $this->saveMediaFields($roomId, $d);
        $notifStats = null;
        if (!empty($d['scheduled_at']) && $tier !== 'basic') { $notifStats = (new CoachingNotificationService())->onSessionCreated($roomId); }
        if (!empty($d['scheduled_at'])) { try { (new GroupCoachingLiveService())->onScheduled($roomId); } catch (\Throwable $e) {} }
        Response::success(['id'=>$roomId,'credit_tier'=>$tier,'notifications'=>$notifStats], 'Coaching-Raum erstellt', 201);
    }

    public function adminUpdateRoom(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user); $d = $this->input(); $this->castBools($d); $roomId = (int)($params['id']??0);
        if (!$this->db->queryOne("SELECT id FROM group_coaching_rooms WHERE id=? AND webapp_id=?",[$roomId,$webapp->id])) Response::error('Raum nicht gefunden',404);
        $allowed = ['title','description','thumbnail_url','scheduled_at','duration_minutes','max_participants','access_level','ai_enabled','ai_provider','ai_model','ai_system_prompt','rag_enabled','voice_enabled','voice_provider','voice_id','voice_auto_play','context_loading_enabled','context_max_memories','moderation_mode','allow_direct_messages','credit_tier','waitlist_enabled','pre_questions_enabled','reminder_enabled','noshow_followup_enabled','cta_enabled','cta_text','cta_url','cta_delay_minutes','cta_duration_minutes','cta_style','cta_bg_color','evergreen_video_url','evergreen_video_thumbnail','evergreen_enabled','session_mode','video_enabled','video_provider','video_room_name'];
        $sets=[]; $bind=[];
        foreach ($allowed as $f) { if (array_key_exists($f,$d)) { $sets[]="$f=?"; $bind[]=$d[$f]; } }
        if (empty($sets)) Response::error('Keine Aenderungen',422);
        $bind[]=$roomId; $this->db->execute("UPDATE group_coaching_rooms SET ".implode(',',$sets)." WHERE id=?",$bind);
        Response::success(null,'Raum aktualisiert');
    }

    public function adminUpdateRoomStatus(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user); $d = $this->input(); $roomId = (int)($params['id']??0);
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=? AND webapp_id=?",[$roomId,$webapp->id]);
        if (!$room) Response::error('Raum nicht gefunden',404);
        $newStatus = $d['status']??'';
        $valid = ['draft'=>['scheduled','live'],'scheduled'=>['live','draft'],'live'=>['ended'],'ended'=>['archived']];
        if (!in_array($newStatus,$valid[$room->status]??[])) Response::error("Ungueltiger Status-Wechsel",422);
        $extra = ''; if ($newStatus==='live') $extra=', started_at=NOW()'; if ($newStatus==='ended') $extra=', ended_at=NOW()';
        $this->db->execute("UPDATE group_coaching_rooms SET status=? $extra WHERE id=?",[$newStatus,$roomId]);
        if ($newStatus==='live') { try { (new GroupCoachingLiveService())->onGoLive($roomId); } catch(\Throwable $e){} }
        $notifStats = null;
        if ($newStatus==='ended') { $this->generateSummary($roomId); $notifStats=(new CoachingNotificationService())->onSessionEnded($roomId); }
        Response::success(['notifications'=>$notifStats],"Status auf '$newStatus' gesetzt");
    }

    public function adminPreQuestions(array $params): void { $this->auth(); Response::success(['questions'=>(new CoachingNotificationService())->getPreQuestions((int)($params['id']??0))]); }
    public function adminGenerateAgenda(array $params): void { $this->auth(); Response::success(['agenda'=>(new CoachingNotificationService())->generateAgendaFromQuestions((int)($params['id']??0))]); }
    public function adminCreditPreview(array $params): void { $user=$this->auth(); $webapp=$this->webapp($user); $cs=new CreditService(); Response::success(['tiers'=>['basic'=>['credits'=>0,'features'=>['Manual','No Voice']],'smart'=>['credits'=>$cs->getCost('coaching_smart'),'features'=>['TTS','AI Agenda','Reminder']],'premium'=>['credits'=>$cs->getCost('coaching_premium'),'features'=>['Voice Clone','AI Live','Transcription']]],'balance'=>$cs->getWebappBalance($webapp->id)]); }

    public function adminParticipants(array $params): void { $user=$this->auth(); $webapp=$this->webapp($user); $roomId=(int)($params['id']??0); Response::success(['participants'=>$this->db->query("SELECT p.*,u.name,u.avatar_url,uip.niche,(SELECT COUNT(*) FROM group_coaching_messages m WHERE m.room_id=p.room_id AND m.user_id=p.user_id) AS msg_count FROM group_coaching_participants p JOIN users u ON p.user_id=u.id LEFT JOIN user_intent_profiles uip ON p.user_id=uip.user_id JOIN group_coaching_rooms r ON p.room_id=r.id WHERE p.room_id=? AND r.webapp_id=? ORDER BY p.status='hand_raised' DESC,p.joined_at ASC",[$roomId,$webapp->id]),'hand_raises'=>$this->db->query("SELECT h.*,u.name FROM group_coaching_hand_raises h JOIN users u ON h.user_id=u.id WHERE h.room_id=? AND h.status='waiting' ORDER BY h.position ASC",[$roomId]),'waitlist'=>$this->db->query("SELECT w.*,u.name FROM group_coaching_waitlist w JOIN users u ON w.user_id=u.id WHERE w.room_id=? AND w.status='waiting' ORDER BY w.position ASC",[$roomId])]); }
    public function adminUpdateParticipant(array $params): void { $d=$this->input(); $roomId=(int)($params['id']??0); $userId=(int)($params['userId']??0); $status=$d['status']??''; if(!in_array($status,['active','muted','kicked'])) Response::error('Ungueltiger Status',422); $this->db->execute("UPDATE group_coaching_participants SET status=? WHERE room_id=? AND user_id=?",[$status,$roomId,$userId]); if($status==='kicked'){$this->db->insert("INSERT INTO notifications(user_id,webapp_id,type,title,message) SELECT ?,r.webapp_id,'group_coaching_kicked','Session ended','You have been removed.' FROM group_coaching_rooms r WHERE r.id=?",[$userId,$roomId]);(new CoachingNotificationService())->promoteFromWaitlist($roomId);} Response::success(null,"Status: $status"); }
    public function adminHandleHandRaise(array $params): void { $d=$this->input(); $roomId=(int)($params['id']??0); $raiseId=(int)($params['raiseId']??0); $action=$d['action']??''; if($action==='activate'){$this->db->execute("UPDATE group_coaching_hand_raises SET status='active',activated_at=NOW() WHERE id=? AND room_id=?",[$raiseId,$roomId]); $raise=$this->db->queryOne("SELECT user_id FROM group_coaching_hand_raises WHERE id=?",[$raiseId]); if($raise) $this->db->execute("UPDATE group_coaching_participants SET status='active' WHERE room_id=? AND user_id=?",[$roomId,$raise->user_id]);}elseif($action==='dismiss'){$this->db->execute("UPDATE group_coaching_hand_raises SET status='dismissed' WHERE id=? AND room_id=?",[$raiseId,$roomId]);} Response::success(null,"Hand-Raise $action"); }
    public function adminModerateMessage(array $params): void { $user=$this->auth(); $d=$this->input(); $roomId=(int)($params['id']??0); $messageId=(int)($params['messageId']??0); $status=$d['status']??''; if(!in_array($status,['approved','rejected'])) Response::error('Ungueltig',422); $this->db->execute("UPDATE group_coaching_messages SET moderation_status=?,moderated_by=? WHERE id=? AND room_id=?",[$status,$user->sub,$messageId,$roomId]); if($status==='approved'){$msg=$this->db->queryOne("SELECT * FROM group_coaching_messages WHERE id=?",[$messageId]); if($msg&&$msg->role==='user'){Response::success(['ai_response'=>$this->generateAiResponse($roomId,$msg)],"Freigegeben"); return;}} Response::success(null,"Nachricht $status"); }

    public function listAvailableRooms(array $params): void { $user=$this->auth(); $webapp=$this->webapp($user); $this->processAutoTransitions((int)$webapp->id); $userObj=$this->db->queryOne("SELECT access_level FROM users WHERE id=?",[$user->sub]); $levels="'free','member'"; if($userObj&&$userObj->access_level==='premium') $levels.=",'premium'"; Response::success(['rooms'=>$this->db->query("SELECT r.id,r.title,r.description,r.thumbnail_url,r.scheduled_at,r.duration_minutes,r.max_participants,r.status,r.voice_enabled,r.moderation_mode,r.pre_questions_enabled,r.waitlist_enabled,(SELECT COUNT(*) FROM group_coaching_participants p WHERE p.room_id=r.id AND p.status='active') AS participant_count,(SELECT 1 FROM group_coaching_participants p2 WHERE p2.room_id=r.id AND p2.user_id=?) AS is_joined,(SELECT 1 FROM group_coaching_waitlist w WHERE w.room_id=r.id AND w.user_id=? AND w.status='waiting') AS is_waitlisted FROM group_coaching_rooms r WHERE r.webapp_id=? AND r.status IN('scheduled','live') AND r.access_level IN($levels) ORDER BY r.status='live' DESC,r.scheduled_at ASC",[$user->sub,$user->sub,$webapp->id])]); }

    public function joinRoom(array $params): void {
        $user=$this->auth(); $webapp=$this->webapp($user); $roomId=(int)($params['id']??0);
        $this->processAutoTransitions((int)$webapp->id);
        $room=$this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=? AND webapp_id=?",[$roomId,$webapp->id]);
        if(!$room) Response::error('Nicht gefunden',404);
        $userRow = $this->db->queryOne("SELECT role FROM users WHERE id=?",[$user->sub]);
        $isAdmin = in_array($userRow->role ?? '', ['admin','superadmin']);
        if($room->status!=='live' && !$isAdmin) Response::error('Nicht aktiv',403);
        if($room->max_participants>0){$cnt=$this->db->queryOne("SELECT COUNT(*) AS c FROM group_coaching_participants WHERE room_id=? AND status='active'",[$roomId]); if($cnt->c>=$room->max_participants && !$isAdmin){if($room->waitlist_enabled){$result=(new CoachingNotificationService())->addToWaitlist($roomId,$user->sub); Response::success(['waitlisted'=>true,'position'=>$result['position']],'Warteliste'); return;} Response::error('Voll',403);}}
        $existing=$this->db->queryOne("SELECT id,status FROM group_coaching_participants WHERE room_id=? AND user_id=?",[$roomId,$user->sub]);
        if($existing){if($existing->status==='kicked' && !$isAdmin) Response::error('Entfernt',403); $this->db->execute("UPDATE group_coaching_participants SET status='active',left_at=NULL,last_activity_at=NOW() WHERE id=?",[$existing->id]);}
        else{$this->db->insert("INSERT INTO group_coaching_participants(room_id,user_id) VALUES(?,?)",[$roomId,$user->sub]);}
        Response::success(['room'=>$room,'messages'=>$this->loadMessages($roomId,50),'participants'=>$this->db->query("SELECT p.user_id,u.name,u.avatar_url,p.status FROM group_coaching_participants p JOIN users u ON p.user_id=u.id WHERE p.room_id=? AND p.status IN('active','hand_raised') ORDER BY p.joined_at ASC",[$roomId]),'joined'=>true,'is_admin'=>$isAdmin]);
    }

    public function leaveRoom(array $params): void { $user=$this->auth(); $roomId=(int)($params['id']??0); $this->db->execute("UPDATE group_coaching_participants SET left_at=NOW() WHERE room_id=? AND user_id=?",[$roomId,$user->sub]); $this->db->execute("UPDATE group_coaching_hand_raises SET status='dismissed' WHERE room_id=? AND user_id=? AND status='waiting'",[$roomId,$user->sub]); (new CoachingNotificationService())->promoteFromWaitlist($roomId); Response::success(null,'Left'); }
    public function submitPreQuestion(array $params): void { $user=$this->auth(); $d=$this->input(); $roomId=(int)($params['id']??0); $q=trim($d['question']??''); if(empty($q)) Response::error('Empty',422); Response::success(['id'=>(new CoachingNotificationService())->submitPreQuestion($roomId,$user->sub,$q)],'Submitted'); }
    public function getPreQuestions(array $params): void { Response::success(['questions'=>(new CoachingNotificationService())->getPreQuestions((int)($params['id']??0))]); }
    public function upvotePreQuestion(array $params): void { $this->db->execute("UPDATE group_coaching_pre_questions SET upvotes=upvotes+1 WHERE id=?",[(int)($params['questionId']??0)]); Response::success(null,'Upvote'); }
    public function joinWaitlist(array $params): void { $user=$this->auth(); Response::success((new CoachingNotificationService())->addToWaitlist((int)($params['id']??0),$user->sub)); }

    public function sendMessage(array $params): void { $user=$this->auth(); $d=$this->input(); $roomId=(int)($params['id']??0); $content=trim($d['content']??''); if(empty($content)) Response::error('Empty',422); $p=$this->db->queryOne("SELECT status FROM group_coaching_participants WHERE room_id=? AND user_id=?",[$roomId,$user->sub]); if(!$p||!in_array($p->status,['active','hand_raised'])) Response::error('Not authorized',403); $room=$this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=? AND status='live'",[$roomId]); if(!$room) Response::error('Not active',403); $mod=($room->moderation_mode==='moderated')?'pending':'approved'; $msgId=$this->db->insert("INSERT INTO group_coaching_messages(room_id,user_id,role,content,moderation_status) VALUES(?,?,'user',?,?)",[$roomId,$user->sub,$content,$mod]); $this->db->execute("UPDATE group_coaching_participants SET messages_sent=messages_sent+1,last_activity_at=NOW() WHERE room_id=? AND user_id=?",[$roomId,$user->sub]); $userMsg=$this->db->queryOne("SELECT m.*,u.name AS user_name FROM group_coaching_messages m JOIN users u ON m.user_id=u.id WHERE m.id=?",[$msgId]); if($mod==='pending'){Response::success(['message'=>$userMsg,'ai_response'=>null,'moderation'=>'pending']); return;} Response::success(['message'=>$userMsg,'ai_response'=>$room->ai_enabled?$this->generateAiResponse($roomId,$userMsg):null,'moderation'=>'approved']); }
    public function getMessages(array $params): void { Response::success(['messages'=>$this->loadMessages((int)($params['id']??0),min((int)($_GET['limit']??50),100),(int)($_GET['after_id']??0))]); }
    public function raiseHand(array $params): void { $user=$this->auth(); $d=$this->input(); $roomId=(int)($params['id']??0); if($this->db->queryOne("SELECT id FROM group_coaching_hand_raises WHERE room_id=? AND user_id=? AND status='waiting'",[$roomId,$user->sub])) Response::error('Already raised',409); $maxPos=$this->db->queryOne("SELECT COALESCE(MAX(position),0) AS p FROM group_coaching_hand_raises WHERE room_id=? AND status='waiting'",[$roomId]); $raiseId=$this->db->insert("INSERT INTO group_coaching_hand_raises(room_id,user_id,question_preview,position) VALUES(?,?,?,?)",[$roomId,$user->sub,$d['question_preview']??null,$maxPos->p+1]); $this->db->execute("UPDATE group_coaching_participants SET status='hand_raised' WHERE room_id=? AND user_id=?",[$roomId,$user->sub]); Response::success(['raise_id'=>$raiseId,'position'=>$maxPos->p+1]); }
    public function lowerHand(array $params): void { $user=$this->auth(); $roomId=(int)($params['id']??0); $this->db->execute("UPDATE group_coaching_hand_raises SET status='dismissed' WHERE room_id=? AND user_id=? AND status='waiting'",[$roomId,$user->sub]); $this->db->execute("UPDATE group_coaching_participants SET status='active' WHERE room_id=? AND user_id=?",[$roomId,$user->sub]); Response::success(null,'OK'); }

    // === KI-Agent mit RAG + Voice + User-Kontext ===

    private function generateAiResponse(int $roomId, object $userMsg): ?object
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?",[$roomId]);
        if (!$room) { error_log("GC AI: room {$roomId} not found"); return null; }
        $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id=?",[$room->webapp_id]);

        $lang = GroupCoachingI18nHelper::lang((int)$room->webapp_id);
        $labels = GroupCoachingI18nHelper::memoryLabels($lang);
        $headers = GroupCoachingI18nHelper::contextHeaders($lang);

        $userContext = ''; $ctxSnapshot = null;
        if ($room->context_loading_enabled && $userMsg->user_id) {
            try {
                $memories = $this->db->query(
                    "SELECT memory_key, memory_value FROM coach_memory
                     WHERE user_id=? AND webapp_id=?
                     ORDER BY confidence DESC, updated_at DESC LIMIT ?",
                    [$userMsg->user_id, $room->webapp_id, $room->context_max_memories]
                );
                if ($memories) {
                    foreach ($memories as $m) {
                        $label = $labels[$m->memory_key] ?? $m->memory_key;
                        $userContext .= "- {$label}: {$m->memory_value}\n";
                    }
                    $ctxSnapshot = array_map(fn($m) => ['key' => $m->memory_key, 'value' => $m->memory_value], $memories);
                }
            } catch (\Throwable $e) { error_log("GC Memory: ".$e->getMessage()); }
        }

        $ragContext = ''; $ragConfidence = null;
        if ($room->rag_enabled) {
            try {
                $enhance = new GroupCoachingEnhanceService();
                $rag = $enhance->getRagContext((int)$room->webapp_id, $userMsg->content ?? '');
                $ragContext = $rag['context'];
                $ragConfidence = $rag['confidence'];
            } catch (\Throwable $e) { error_log("GC RAG: ".$e->getMessage()); }
        }

        $recent = array_reverse($this->db->query("SELECT m.role,m.content,u.name AS user_name FROM group_coaching_messages m LEFT JOIN users u ON m.user_id=u.id WHERE m.room_id=? AND m.moderation_status='approved' ORDER BY m.created_at DESC LIMIT 20",[$roomId]));
        $parts = $this->db->query("SELECT u.name FROM group_coaching_participants p JOIN users u ON p.user_id=u.id WHERE p.room_id=? AND p.status IN('active','hand_raised')",[$roomId]);
        $userName = $this->db->queryOne("SELECT name FROM users WHERE id=?",[$userMsg->user_id])->name ?? GroupCoachingI18nHelper::participantLabel($lang);

        $partNames = implode(', ', array_map(fn($p) => $p->name, $parts));
        $sys = GroupCoachingI18nHelper::systemPrompt($lang, $room->title, $partNames, $userName);

        if ($room->ai_system_prompt) $sys .= $headers['coach_context'] . "{$room->ai_system_prompt}\n\n";
        if ($ragContext) $sys .= $ragContext . "\n\n";
        if ($userContext) $sys .= sprintf($headers['user_knowledge'], $userName) . "{$userContext}\n\n";
        $sys .= sprintf($headers['instruction'], $userName);

        $chatMsgs = [];
        foreach ($recent as $m) { $chatMsgs[] = ['role'=>$m->role==='assistant'?'assistant':'user','content'=>($m->role==='user'&&$m->user_name?"[{$m->user_name}]: ":'').$m->content]; }

        $aiText = $this->callAi($room->ai_provider, $room->ai_model, $sys, $chatMsgs, $apiCfg, (int)$room->webapp_id);
        if (!$aiText) {
            error_log("GC AI: callAi returned null for provider={$room->ai_provider} model={$room->ai_model} webapp={$room->webapp_id}");
            return null;
        }

        $aiMsgId = $this->db->insert("INSERT INTO group_coaching_messages(room_id,user_id,role,content,rag_confidence,user_context_snapshot,addressed_to_user_id) VALUES(?,NULL,'assistant',?,?,?,?)",[$roomId,$aiText,$ragConfidence,json_encode($ctxSnapshot),$userMsg->user_id]);

        if ($room->voice_enabled && $room->voice_id) {
            $voiceUrl = $this->generateVoice($aiMsgId, $roomId, $aiText, $room->voice_provider, $room->voice_id, $apiCfg, (int)$room->webapp_id);
            if ($voiceUrl) $this->db->execute("UPDATE group_coaching_messages SET voice_url=?,voice_provider=? WHERE id=?",[$voiceUrl,$room->voice_provider,$aiMsgId]);
        }
        return $this->db->queryOne("SELECT * FROM group_coaching_messages WHERE id=?",[$aiMsgId]);
    }

    /**
     * v3.1: API-Key-Resolution mit IntegrationKeyHelper (webapp_api_integrations AES-encrypted)
     * Provider-Slug-Mapping: claude → anthropic
     */
    private function resolveApiKey(string $provider, ?object $cfg, int $webappId): ?string
    {
        // 1) Aus webapp_api_integrations (verschluesselt) versuchen
        $slugMap = ['claude' => 'anthropic'];
        $slug = $slugMap[$provider] ?? $provider;
        $key = IntegrationKeyHelper::getKeySafe($slug, $webappId);
        if ($key) return $key;

        // 2) Fallback auf webapp_api_configs (legacy)
        $colMap = ['gemini'=>'gemini_api_key','claude'=>'claude_api_key','openai'=>'openai_api_key','elevenlabs'=>'elevenlabs_api_key'];
        $col = $colMap[$provider] ?? null;
        if ($col && $cfg && !empty($cfg->{$col})) return $cfg->{$col};

        // 3) .env Fallback
        $envMap = ['gemini'=>'GEMINI_API_KEY','claude'=>'ANTHROPIC_API_KEY','openai'=>'OPENAI_API_KEY','elevenlabs'=>'ELEVENLABS_API_KEY'];
        $envVar = $envMap[$provider] ?? null;
        if ($envVar) {
            $envKey = getenv($envVar);
            if ($envKey) return $envKey;
        }
        return null;
    }

    private function callAi(string $p, string $m, string $s, array $msgs, ?object $c, int $webappId): ?string
    {
        return match($p) {
            'gemini' => $this->callGemini($m, $s, $msgs, $c, $webappId),
            'claude' => $this->callClaude($m, $s, $msgs, $c, $webappId),
            'openai' => $this->callOpenAi($m, $s, $msgs, $c, $webappId),
            default  => null
        };
    }

    private function callGemini(string $model, string $sys, array $msgs, ?object $cfg, int $webappId): ?string
    {
        $key = $this->resolveApiKey('gemini', $cfg, $webappId);
        if (!$key) { error_log("GC Gemini: no API key for webapp {$webappId}"); return null; }
        $c = [];
        foreach ($msgs as $m) { $c[] = ['role'=>$m['role']==='assistant'?'model':'user','parts'=>[['text'=>$m['content']]]]; }
        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$key}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'system_instruction' => ['parts' => [['text' => $sys]]],
                'contents' => $c,
                'generationConfig' => ['maxOutputTokens' => 800, 'temperature' => 0.7]
            ]),
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code !== 200) { error_log("GC Gemini: HTTP {$code} — " . substr($raw ?: $err, 0, 300)); return null; }
        $res = json_decode($raw, true);
        $text = $res['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!$text) error_log("GC Gemini: no text in response — " . substr($raw ?: '', 0, 300));
        return $text;
    }

    private function callClaude(string $model, string $sys, array $msgs, ?object $cfg, int $webappId): ?string
    {
        $key = $this->resolveApiKey('claude', $cfg, $webappId);
        if (!$key) { error_log("GC Claude: no API key for webapp {$webappId}"); return null; }
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "x-api-key: {$key}", 'anthropic-version: 2023-06-01'],
            CURLOPT_POSTFIELDS => json_encode(['model' => $model, 'max_tokens' => 800, 'system' => $sys, 'messages' => $msgs]),
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) { error_log("GC Claude: HTTP {$code} — " . substr($raw, 0, 300)); return null; }
        $res = json_decode($raw, true);
        return $res['content'][0]['text'] ?? null;
    }

    private function callOpenAi(string $model, string $sys, array $msgs, ?object $cfg, int $webappId): ?string
    {
        $key = $this->resolveApiKey('openai', $cfg, $webappId);
        if (!$key) { error_log("GC OpenAI: no API key for webapp {$webappId}"); return null; }
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer {$key}"],
            CURLOPT_POSTFIELDS => json_encode([
                'model' => $model,
                'max_tokens' => 800,
                'messages' => array_merge([['role' => 'system', 'content' => $sys]], $msgs),
                'temperature' => 0.7
            ]),
            CURLOPT_TIMEOUT => 30,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code !== 200) { error_log("GC OpenAI: HTTP {$code} — " . substr($raw, 0, 300)); return null; }
        $res = json_decode($raw, true);
        return $res['choices'][0]['message']['content'] ?? null;
    }

    // === Voice ===
    private function generateVoice(int $msgId, int $roomId, string $text, string $provider, string $voiceId, ?object $cfg, int $webappId): ?string
    {
        $this->db->insert("INSERT INTO group_coaching_voice_queue(message_id,room_id,text_content,voice_provider,voice_id,characters_count,status) VALUES(?,?,?,?,?,?,'processing')",[$msgId,$roomId,$text,$provider,$voiceId,mb_strlen($text)]);
        try {
            $audio = null; $code = 0;
            if ($provider === 'elevenlabs') {
                $key = $this->resolveApiKey('elevenlabs', $cfg, $webappId);
                if (!$key) { error_log("GC Voice ElevenLabs: no API key"); return null; }
                $ch = curl_init("https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}");
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json',"xi-api-key: {$key}"],CURLOPT_POSTFIELDS=>json_encode(['text'=>$text,'model_id'=>'eleven_multilingual_v2','voice_settings'=>['stability'=>0.5,'similarity_boost'=>0.75,'style'=>0.3]]),CURLOPT_TIMEOUT=>60]);
                $audio = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            } elseif ($provider === 'openai_tts') {
                $key = $this->resolveApiKey('openai', $cfg, $webappId);
                if (!$key) return null;
                $ch = curl_init('https://api.openai.com/v1/audio/speech');
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json',"Authorization: Bearer {$key}"],CURLOPT_POSTFIELDS=>json_encode(['model'=>'tts-1','input'=>$text,'voice'=>'alloy','response_format'=>'mp3']),CURLOPT_TIMEOUT=>60]);
                $audio = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            }
            if ($code === 200 && $audio) {
                $dir = getenv('UPLOAD_PATH') ?: '/var/www/html/uploads/voice';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                $file = 'gc_voice_' . uniqid() . '.mp3';
                file_put_contents("{$dir}/{$file}", $audio);
                $url = (getenv('APP_URL') ?: 'https://glulando.de') . "/uploads/voice/{$file}";
                $this->db->execute("UPDATE group_coaching_voice_queue SET status='completed',audio_url=?,completed_at=NOW() WHERE message_id=?",[$url,$msgId]);
                return $url;
            }
            error_log("GC Voice {$provider}: HTTP {$code}");
        } catch (\Exception $e) { error_log("GC Voice: " . $e->getMessage()); }
        return null;
    }

    private function generateSummary(int $roomId): void
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id=?",[$roomId]);
        if (!$room) return;
        $lang = GroupCoachingI18nHelper::lang((int)$room->webapp_id);
        $sumPrompt = GroupCoachingI18nHelper::summaryPrompt($lang);
        $msgs = $this->db->query("SELECT m.role,m.content,u.name AS user_name FROM group_coaching_messages m LEFT JOIN users u ON m.user_id=u.id WHERE m.room_id=? AND m.moderation_status='approved' ORDER BY m.created_at ASC",[$roomId]);
        $pCount = $this->db->queryOne("SELECT COUNT(DISTINCT user_id) AS c FROM group_coaching_participants WHERE room_id=?",[$roomId])->c;
        $t = '';
        foreach ($msgs as $m) { $t .= "[" . ($m->role === 'assistant' ? 'AI Coach' : ($m->user_name ?? 'User')) . "]: {$m->content}\n"; }
        $apiCfg = $this->db->queryOne("SELECT * FROM webapp_api_configs WHERE webapp_id=?",[$room->webapp_id]);
        $result = $this->callAi($room->ai_provider, $room->ai_model, $sumPrompt['system'], [['role'=>'user','content'=>$sumPrompt['user']."\n\n{$t}"]], $apiCfg, (int)$room->webapp_id);
        if ($result) {
            $p = json_decode($result, true);
            $this->db->insert("INSERT INTO group_coaching_summaries(room_id,summary_text,key_topics,action_items,participant_count,message_count) VALUES(?,?,?,?,?,?)",[$roomId, $p['summary_text'] ?? $result, json_encode($p['key_topics'] ?? null), json_encode($p['action_items'] ?? null), $pCount, count($msgs)]);
        }
    }

    private function loadMessages(int $roomId,int $limit,int $afterId=0):array{$w="m.room_id=?";$b=[$roomId];if($afterId>0){$w.=" AND m.id>?";$b[]=$afterId;}$b[]=$limit;return $this->db->query("SELECT m.*,u.name AS user_name,u.avatar_url FROM group_coaching_messages m LEFT JOIN users u ON m.user_id=u.id WHERE $w AND(m.moderation_status='approved' OR m.role!='user') ORDER BY m.created_at ASC LIMIT ?",$b);}
    private function auth():object{$u=$GLOBALS['auth_user']??null;if(!$u){Response::error('Not authorized',401);exit;}return $u;}
    private function webapp(object $user):object{$w=$this->db->queryOne("SELECT w.id,w.tenant_id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1",[$user->sub]);if(!$w){Response::error('No WebApp',404);exit;}return $w;}
    private function input():array{return json_decode(file_get_contents('php://input'),true)?:[];}
}

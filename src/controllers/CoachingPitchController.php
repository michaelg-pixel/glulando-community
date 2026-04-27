<?php
/**
 * glulando.de — Coaching Pitch Controller v1.4
 * v1.4: pitchPreview prueft ai_enabled — Pitch nur wenn KI aktiv
 * v1.3: + Room duplizieren, Evergreen-Video setzen, Meeting mit Video-Daten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingPitchService;
use Glulando\Services\GroupCoachingLiveService;

class CoachingPitchController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function triggerPitch(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $result = (new CoachingPitchService())->generateEndPitch($roomId);
        $result ? Response::success($result, 'Kurs-Empfehlung gesendet!') : Response::error('Keine passenden Kurse.', 400);
    }

    public function pitchPreview(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT id,title,auto_pitch_enabled,ai_enabled,webapp_id FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }
        $courses = $this->db->query("SELECT c.id,c.title,c.price,(SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id=c.id) as lessons,p.price_eur,p.benefits,p.purchase_url FROM courses c LEFT JOIN product_catalog p ON p.ref_course_id=c.id AND p.webapp_id=c.webapp_id AND p.active=1 WHERE c.webapp_id=? AND c.status='published' ORDER BY c.sort_order", [$room->webapp_id]);
        $msgs = $this->db->queryOne("SELECT COUNT(*) as cnt FROM group_coaching_messages WHERE room_id=? AND role='user' AND moderation_status='approved'", [$roomId]);
        $canPitch = (int)($msgs->cnt ?? 0) > 0 && !empty($courses) && (bool)$room->ai_enabled;
        Response::success(['room'=>$room,'available_courses'=>$courses,'user_messages'=>(int)($msgs->cnt??0),'can_pitch'=>$canPitch]);
    }

    public function courseQuestion(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0); $d = $this->input();
        $q = trim($d['question'] ?? ''); $cid = (int)($d['course_id'] ?? 0);
        if (!$q) { Response::error('Frage fehlt.', 422); return; }
        $room = $this->db->queryOne("SELECT webapp_id FROM group_coaching_rooms WHERE id=?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }
        if (!$cid) { $last = $this->db->queryOne("SELECT product_id FROM product_recommendations WHERE webapp_id=? AND agent_key='coaching_pitch' ORDER BY recommended_at DESC LIMIT 1", [$room->webapp_id]); $cid = $last ? (int)$last->product_id : 0; }
        if (!$cid) { Response::error('Kein Kurs.', 404); return; }
        $answer = (new CoachingPitchService())->answerCourseQuestion((int)$room->webapp_id, $cid, $q);
        if (!$answer) { Response::error('Keine Antwort.', 500); return; }
        $msgId = $this->db->insert("INSERT INTO group_coaching_messages (room_id,user_id,role,content,moderation_status) VALUES (?,NULL,'assistant',?,'approved')", [$roomId,$answer]);
        Response::success(['answer'=>$answer,'message_id'=>$msgId,'course_id'=>$cid]);
    }

    public function toggleAutoPitch(array $params): void
    {
        $this->auth(); $this->db->execute("UPDATE group_coaching_rooms SET auto_pitch_enabled=? WHERE id=?", [(int)(bool)($this->input()['enabled']??true), (int)($params['id']??0)]);
        Response::success(['ok'=>true]);
    }

    /** Meeting-URL + Typ setzen */
    public function updateMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0); $d = $this->input();
        $type = $d['meeting_type'] ?? 'internal'; $url = trim($d['meeting_url'] ?? '');
        if (!in_array($type, ['internal','zoom','google_meet','teams','custom','video_chat'])) $type = 'internal';
        if ($type === 'video_chat' || ($d['video_enabled'] ?? false)) {
            $vrn = 'glulando-gc-' . $roomId . '-' . substr(md5($roomId . time()), 0, 8);
            $this->db->execute("UPDATE group_coaching_rooms SET meeting_type='video_chat',video_enabled=1,video_provider='jitsi',video_room_name=?,ai_enabled=1 WHERE id=?", [$vrn,$roomId]);
            Response::success(['meeting_type'=>'video_chat','video_enabled'=>true,'video_room_name'=>$vrn]); return;
        }
        if ($type !== 'internal' && empty($url)) { Response::error('Link fehlt.', 422); return; }
        $ai = $type !== 'internal' ? ',ai_enabled=0' : '';
        $this->db->execute("UPDATE group_coaching_rooms SET meeting_type=?,meeting_url=?,video_enabled=0{$ai} WHERE id=?", [$type,$type==='internal'?null:$url,$roomId]);
        Response::success(['meeting_type'=>$type,'meeting_url'=>$url]);
    }

    /** Meeting-Daten laden (inkl. Video + Evergreen) */
    public function getMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $r = $this->db->queryOne("SELECT id,title,status,ai_enabled,meeting_type,meeting_url,video_enabled,video_provider,video_room_name,evergreen_video_url,evergreen_video_thumbnail,evergreen_enabled,session_mode,scheduled_at,duration_minutes FROM group_coaching_rooms WHERE id=?", [$roomId]);
        if (!$r) { Response::error('Nicht gefunden', 404); return; }
        $labels = ['internal'=>'KI-Chat','zoom'=>'Zoom','google_meet'=>'Google Meet','teams'=>'Teams','custom'=>'Link','video_chat'=>'Video + KI-Chat'];
        Response::success([
            'room_id'=>(int)$r->id, 'title'=>$r->title, 'status'=>$r->status,
            'meeting_type'=>$r->meeting_type??'internal', 'meeting_type_label'=>$labels[$r->meeting_type??'internal']??'',
            'meeting_url'=>$r->meeting_url, 'ai_enabled'=>(bool)$r->ai_enabled,
            'video_enabled'=>(bool)$r->video_enabled, 'video_provider'=>$r->video_provider??'jitsi',
            'video_room_name'=>$r->video_room_name,
            'evergreen_video_url'=>$r->evergreen_video_url, 'evergreen_video_thumbnail'=>$r->evergreen_video_thumbnail,
            'evergreen_enabled'=>(bool)$r->evergreen_enabled, 'session_mode'=>$r->session_mode??'live_ki',
            'is_external'=>!in_array($r->meeting_type??'internal',['internal','video_chat']),
            'scheduled_at'=>$r->scheduled_at, 'duration_minutes'=>(int)$r->duration_minutes,
        ]);
    }

    /** ★ Room duplizieren (fuer Evergreen-Wiederholung) */
    public function duplicateRoom(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $d = $this->input(); $newDate = $d['scheduled_at'] ?? null;
        $svc = new GroupCoachingLiveService();
        $newId = $svc->duplicateRoom($roomId, $newDate);
        if (!$newId) { Response::error('Duplizierung fehlgeschlagen.', 500); return; }
        Response::success(['new_room_id' => $newId, 'scheduled_at' => $newDate], 'Raum dupliziert!');
    }

    /** ★ Evergreen-Video setzen */
    public function setEvergreen(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $d = $this->input();
        $videoUrl = trim($d['video_url'] ?? '');
        $thumbnail = trim($d['thumbnail'] ?? '');
        $enabled = (int)(bool)($d['enabled'] ?? true);

        if ($enabled && empty($videoUrl)) { Response::error('Video-URL fehlt.', 422); return; }

        $this->db->execute(
            "UPDATE group_coaching_rooms SET evergreen_video_url=?, evergreen_video_thumbnail=?, evergreen_enabled=?, session_mode=?, ai_enabled=1 WHERE id=?",
            [$videoUrl ?: null, $thumbnail ?: null, $enabled, $enabled ? 'evergreen' : 'live_ki', $roomId]
        );

        Response::success(['evergreen_enabled' => (bool)$enabled, 'session_mode' => $enabled ? 'evergreen' : 'live_ki']);
    }

    private function auth(): object { $u=$GLOBALS['auth_user']??null; if(!$u){Response::error('Auth',401);exit;} return $u; }
    private function input(): array { return json_decode(file_get_contents('php://input'),true)?:[]; }
}

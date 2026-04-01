<?php
/**
 * glulando.de — Coaching Pitch Controller v1.2
 * v1.2: + Video-Room (Jitsi/Daily) erstellen + Meeting-Daten mit video_enabled
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingPitchService;

class CoachingPitchController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function triggerPitch(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }
        $result = (new CoachingPitchService())->generateEndPitch($roomId);
        $result ? Response::success($result, 'Kurs-Empfehlung gesendet!') : Response::error('Keine passenden Kurse.', 400);
    }

    public function pitchPreview(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }
        $courses = $this->db->query("SELECT c.id, c.title, c.description, c.price, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as lessons, p.price_eur, p.benefits, p.purchase_url FROM courses c LEFT JOIN product_catalog p ON p.ref_course_id = c.id AND p.webapp_id = c.webapp_id AND p.active = 1 WHERE c.webapp_id = ? AND c.status = 'published' ORDER BY c.sort_order ASC", [$room->webapp_id]);
        $msgCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM group_coaching_messages WHERE room_id = ? AND role = 'user' AND moderation_status = 'approved'", [$roomId]);
        Response::success(['room'=>['id'=>$room->id,'title'=>$room->title,'auto_pitch_enabled'=>(bool)$room->auto_pitch_enabled],'available_courses'=>$courses,'user_messages'=>(int)($msgCount->cnt??0),'can_pitch'=>(int)($msgCount->cnt??0)>0&&!empty($courses)]);
    }

    public function courseQuestion(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0); $input = $this->input();
        $question = trim($input['question'] ?? ''); $courseId = (int)($input['course_id'] ?? 0);
        if (empty($question)) { Response::error('Frage fehlt.', 422); return; }
        $room = $this->db->queryOne("SELECT webapp_id FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }
        if (!$courseId) { $last = $this->db->queryOne("SELECT product_id FROM product_recommendations WHERE webapp_id = ? AND agent_key = 'coaching_pitch' ORDER BY recommended_at DESC LIMIT 1", [$room->webapp_id]); $courseId = $last ? (int)$last->product_id : 0; }
        if (!$courseId) { Response::error('Kein Kurs.', 404); return; }
        $answer = (new CoachingPitchService())->answerCourseQuestion((int)$room->webapp_id, $courseId, $question);
        if (!$answer) { Response::error('Keine Antwort.', 500); return; }
        $msgId = $this->db->insert("INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status) VALUES (?, NULL, 'assistant', ?, 'approved')", [$roomId, $answer]);
        Response::success(['answer'=>$answer,'message_id'=>$msgId,'course_id'=>$courseId]);
    }

    public function toggleAutoPitch(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $this->db->execute("UPDATE group_coaching_rooms SET auto_pitch_enabled = ? WHERE id = ?", [(int)(bool)($this->input()['enabled'] ?? true), $roomId]);
        Response::success(['ok' => true]);
    }

    /** Meeting-URL + Typ setzen */
    public function updateMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0); $input = $this->input();
        $type = $input['meeting_type'] ?? 'internal';
        $url = trim($input['meeting_url'] ?? '');
        $videoEnabled = (int)(bool)($input['video_enabled'] ?? false);

        if (!in_array($type, ['internal','zoom','google_meet','teams','custom','video_chat'])) $type = 'internal';

        // Video + KI-Chat Modus
        if ($type === 'video_chat' || $videoEnabled) {
            $videoRoomName = 'glulando-gc-' . $roomId . '-' . substr(md5($roomId . time()), 0, 8);
            $this->db->execute(
                "UPDATE group_coaching_rooms SET meeting_type = 'video_chat', video_enabled = 1, video_provider = 'jitsi', video_room_name = ?, ai_enabled = 1 WHERE id = ?",
                [$videoRoomName, $roomId]
            );
            Response::success(['meeting_type'=>'video_chat','video_enabled'=>true,'video_room_name'=>$videoRoomName,'ai_enabled'=>true]);
            return;
        }

        // Externe Meetings (Zoom, GMeet, etc.)
        if ($type !== 'internal' && empty($url)) { Response::error('Link fehlt.', 422); return; }
        $aiUpdate = $type !== 'internal' ? ', ai_enabled = 0' : '';
        $this->db->execute("UPDATE group_coaching_rooms SET meeting_type = ?, meeting_url = ?, video_enabled = 0 {$aiUpdate} WHERE id = ?", [$type, $type === 'internal' ? null : $url, $roomId]);
        Response::success(['meeting_type'=>$type,'meeting_url'=>$url]);
    }

    /** ★ Meeting-Daten laden (inkl. Video-Room) */
    public function getMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne(
            "SELECT id, title, status, ai_enabled, meeting_type, meeting_url, video_enabled, video_provider, video_room_name, scheduled_at, duration_minutes FROM group_coaching_rooms WHERE id = ?",
            [$roomId]
        );
        if (!$room) { Response::error('Nicht gefunden', 404); return; }

        $labels = ['internal'=>'KI-Coaching (Chat)','zoom'=>'Zoom','google_meet'=>'Google Meet','teams'=>'Teams','custom'=>'Externer Link','video_chat'=>'Video + KI-Chat'];
        Response::success([
            'room_id' => (int)$room->id,
            'title' => $room->title,
            'status' => $room->status,
            'meeting_type' => $room->meeting_type ?? 'internal',
            'meeting_type_label' => $labels[$room->meeting_type ?? 'internal'] ?? 'Meeting',
            'meeting_url' => $room->meeting_url,
            'ai_enabled' => (bool)$room->ai_enabled,
            'video_enabled' => (bool)$room->video_enabled,
            'video_provider' => $room->video_provider ?? 'jitsi',
            'video_room_name' => $room->video_room_name,
            'is_external' => !in_array($room->meeting_type ?? 'internal', ['internal', 'video_chat']),
            'scheduled_at' => $room->scheduled_at,
            'duration_minutes' => (int)$room->duration_minutes,
        ]);
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Auth', 401); exit; } return $u; }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

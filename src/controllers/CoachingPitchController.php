<?php
/**
 * glulando.de — Coaching Pitch Controller v1.1
 * v1.1: + Meeting-URL (Zoom/GMeet/Teams) + Room-Daten fuer Member
 *
 * POST /group-coaching/{id}/pitch           — Pitch manuell
 * POST /group-coaching/{id}/course-question — Kurs-Frage
 * GET  /group-coaching/{id}/pitch-preview   — Vorschau
 * PATCH /group-coaching/{id}/auto-pitch     — Toggle
 * PATCH /group-coaching/{id}/meeting        — Meeting-URL setzen
 * GET  /group-coaching/{id}/meeting         — Meeting-Daten laden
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
        $courses = $this->db->query("SELECT c.id, c.title, c.description, c.category, c.price, (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as lessons, p.price_eur, p.benefits, p.purchase_url FROM courses c LEFT JOIN product_catalog p ON p.ref_course_id = c.id AND p.webapp_id = c.webapp_id AND p.active = 1 WHERE c.webapp_id = ? AND c.status = 'published' ORDER BY c.sort_order ASC", [$room->webapp_id]);
        $msgCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM group_coaching_messages WHERE room_id = ? AND role = 'user' AND moderation_status = 'approved'", [$roomId]);
        Response::success(['room' => ['id'=>$room->id,'title'=>$room->title,'status'=>$room->status,'auto_pitch_enabled'=>(bool)$room->auto_pitch_enabled], 'available_courses'=>$courses, 'user_messages'=>(int)($msgCount->cnt??0), 'can_pitch'=>(int)($msgCount->cnt??0)>0&&!empty($courses)]);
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
        Response::success(['answer'=>$answer, 'message_id'=>$msgId, 'course_id'=>$courseId]);
    }

    public function toggleAutoPitch(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $enabled = (int)(bool)($this->input()['enabled'] ?? true);
        $this->db->execute("UPDATE group_coaching_rooms SET auto_pitch_enabled = ? WHERE id = ?", [$enabled, $roomId]);
        Response::success(['auto_pitch_enabled' => (bool)$enabled]);
    }

    /** ★ Meeting-URL + Typ setzen (Zoom, Google Meet, Teams, etc.) */
    public function updateMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $input = $this->input();
        $type = $input['meeting_type'] ?? 'internal';
        $url = trim($input['meeting_url'] ?? '');

        if (!in_array($type, ['internal','zoom','google_meet','teams','custom'])) $type = 'internal';
        if ($type !== 'internal' && empty($url)) { Response::error('Meeting-Link fehlt.', 422); return; }
        if ($type !== 'internal' && !filter_var($url, FILTER_VALIDATE_URL)) { Response::error('Ung\u{00FC}ltiger Link.', 422); return; }

        // Bei externem Meeting: KI automatisch deaktivieren
        $aiUpdate = '';
        if ($type !== 'internal') $aiUpdate = ', ai_enabled = 0';

        $this->db->execute("UPDATE group_coaching_rooms SET meeting_type = ?, meeting_url = ? {$aiUpdate} WHERE id = ?", [$type, $type === 'internal' ? null : $url, $roomId]);

        Response::success(['meeting_type' => $type, 'meeting_url' => $url, 'ai_disabled' => $type !== 'internal']);
    }

    /** ★ Meeting-Daten laden (fuer Member-Ansicht) */
    public function getMeeting(array $params): void
    {
        $this->auth(); $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT id, title, status, ai_enabled, meeting_type, meeting_url, scheduled_at, duration_minutes FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }

        $labels = ['internal'=>'KI-Coaching (Chat)', 'zoom'=>'Zoom Meeting', 'google_meet'=>'Google Meet', 'teams'=>'Microsoft Teams', 'custom'=>'Externer Link'];
        Response::success([
            'room_id' => (int)$room->id,
            'title' => $room->title,
            'status' => $room->status,
            'meeting_type' => $room->meeting_type ?? 'internal',
            'meeting_type_label' => $labels[$room->meeting_type ?? 'internal'] ?? 'Meeting',
            'meeting_url' => $room->meeting_url,
            'ai_enabled' => (bool)$room->ai_enabled,
            'is_external' => ($room->meeting_type ?? 'internal') !== 'internal',
            'scheduled_at' => $room->scheduled_at,
            'duration_minutes' => (int)$room->duration_minutes,
        ]);
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Auth', 401); exit; } return $u; }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

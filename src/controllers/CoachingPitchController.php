<?php
/**
 * glulando.de — Coaching Pitch Controller v1.0
 * Patch fuer GroupCoachingController: Auto-Pitch + Kurs-Fragen
 *
 * POST /admin/group-coaching/{id}/pitch       — Pitch manuell ausloesen
 * POST /group-coaching/{id}/course-question   — Member fragt zum empfohlenen Kurs
 * GET  /admin/group-coaching/{id}/pitch-preview — Vorschau was gepitcht wird
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingPitchService;

class CoachingPitchController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Admin: Pitch manuell ausloesen (oder wird automatisch bei Session-Ende aufgerufen) */
    public function triggerPitch(array $params): void
    {
        $user = $this->auth();
        $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }

        $svc = new CoachingPitchService();
        $result = $svc->generateEndPitch($roomId);

        if (!$result) {
            Response::error('Pitch konnte nicht generiert werden (keine passenden Kurse oder keine Nachrichten).', 400);
            return;
        }

        Response::success($result, 'Kurs-Empfehlung gesendet!');
    }

    /** Admin: Vorschau — welche Kurse wuerden empfohlen? */
    public function pitchPreview(array $params): void
    {
        $this->auth();
        $roomId = (int)($params['id'] ?? 0);
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }

        // Kurse laden die zur Session passen wuerden
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.description, c.category, c.price, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as lessons,
                    p.price_eur, p.benefits, p.target_audience, p.purchase_url
             FROM courses c
             LEFT JOIN product_catalog p ON p.ref_course_id = c.id AND p.webapp_id = c.webapp_id AND p.active = 1
             WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.sort_order ASC",
            [$room->webapp_id]
        );

        // Session-Themen
        $messageCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM group_coaching_messages WHERE room_id = ? AND role = 'user' AND moderation_status = 'approved'",
            [$roomId]
        );

        Response::success([
            'room' => ['id' => $room->id, 'title' => $room->title, 'status' => $room->status, 'auto_pitch_enabled' => (bool)$room->auto_pitch_enabled],
            'available_courses' => $courses,
            'user_messages' => (int)($messageCount->cnt ?? 0),
            'can_pitch' => (int)($messageCount->cnt ?? 0) > 0 && !empty($courses),
        ]);
    }

    /** Member: Frage zu einem empfohlenen Kurs stellen */
    public function courseQuestion(array $params): void
    {
        $user = $this->auth();
        $roomId = (int)($params['id'] ?? 0);
        $input = $this->input();
        $question = trim($input['question'] ?? '');
        $courseId = (int)($input['course_id'] ?? 0);

        if (empty($question)) { Response::error('Frage fehlt.', 422); return; }

        $room = $this->db->queryOne("SELECT webapp_id FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) { Response::error('Nicht gefunden', 404); return; }

        // Wenn keine course_id: aus der letzten Empfehlung holen
        if (!$courseId) {
            $lastRec = $this->db->queryOne(
                "SELECT product_id FROM product_recommendations WHERE webapp_id = ? AND agent_key = 'coaching_pitch' ORDER BY recommended_at DESC LIMIT 1",
                [$room->webapp_id]
            );
            $courseId = $lastRec ? (int)$lastRec->product_id : 0;
        }

        if (!$courseId) { Response::error('Kein Kurs in der Empfehlung.', 404); return; }

        $svc = new CoachingPitchService();
        $answer = $svc->answerCourseQuestion((int)$room->webapp_id, $courseId, $question);

        if (!$answer) { Response::error('Konnte keine Antwort generieren.', 500); return; }

        // Antwort als Nachricht im Room speichern
        $msgId = $this->db->insert(
            "INSERT INTO group_coaching_messages (room_id, user_id, role, content, moderation_status) VALUES (?, NULL, 'assistant', ?, 'approved')",
            [$roomId, $answer]
        );

        Response::success([
            'answer' => $answer,
            'message_id' => $msgId,
            'course_id' => $courseId,
        ]);
    }

    /** Toggle: Auto-Pitch ein/ausschalten */
    public function toggleAutoPitch(array $params): void
    {
        $this->auth();
        $roomId = (int)($params['id'] ?? 0);
        $input = $this->input();
        $enabled = (int)(bool)($input['enabled'] ?? true);

        $this->db->execute("UPDATE group_coaching_rooms SET auto_pitch_enabled = ? WHERE id = ?", [$enabled, $roomId]);
        Response::success(['auto_pitch_enabled' => (bool)$enabled]);
    }

    // ═══ Helpers ═══
    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
    private function input(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}

<?php
/**
 * GroupCoachingExtController v1.2
 * v1.2: + adminUpdateMedia (dedizierter Endpoint für Cover + Promo-Video)
 *        Wird vom Frontend nach dem Create aufgerufen — eliminiert Race-Condition
 *        mit dem allgemeinen PATCH-Endpoint
 * v1.1: + adminDelete (Räume vollständig löschen mit Cascade)
 * v1.0: Direkt-Nachrichten + KI-AutoPilot (Welcome, Progress, WrapUp)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GroupCoachingEnhanceService;

class GroupCoachingExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ★ v1.2: Cover-Bild + Promo-Video setzen (idempotent)
    // ═══════════════════════════════════════════════════════════

    public function adminUpdateMedia(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);
        $d      = $this->input();

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        $sets = []; $bind = [];
        if (array_key_exists('thumbnail_url', $d)) {
            $sets[] = 'thumbnail_url = ?';
            $bind[] = $d['thumbnail_url'] ?: null;
        }
        if (array_key_exists('evergreen_video_url', $d)) {
            $sets[] = 'evergreen_video_url = ?';
            $bind[] = $d['evergreen_video_url'] ?: null;
            $sets[] = 'evergreen_enabled = ?';
            $bind[] = !empty($d['evergreen_video_url']) ? 1 : 0;
        }
        if (array_key_exists('evergreen_video_thumbnail', $d)) {
            $sets[] = 'evergreen_video_thumbnail = ?';
            $bind[] = $d['evergreen_video_thumbnail'] ?: null;
        }

        if (empty($sets)) Response::error('Keine Media-Felder \u{00fc}bergeben', 422);

        $bind[] = $roomId;
        $this->db->execute(
            'UPDATE group_coaching_rooms SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $bind
        );

        // Verknüpften Community-Post mit Media synchronisieren (gc-community-post.js liest aus rsvp-status)
        // → kein direkter Post-Update nötig, das passiert clientseitig

        $updated = $this->db->queryOne(
            "SELECT id, thumbnail_url, evergreen_video_url, evergreen_video_thumbnail, evergreen_enabled
             FROM group_coaching_rooms WHERE id = ?",
            [$roomId]
        );

        Response::success(['room' => $updated], 'Cover-Medien aktualisiert');
    }

    // ═══════════════════════════════════════════════════════════
    // COACH: Direkt-Nachrichten im Raum
    // ═══════════════════════════════════════════════════════════

    public function adminSendMessage(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $content = trim($d['content'] ?? '');
        if (empty($content)) Response::error('Nachricht darf nicht leer sein', 422);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->sendCoachMessage($roomId, $user->sub, $content);

        $aiResponse = null;
        if (!empty($d['trigger_ai']) && $room->ai_enabled) {
            $aiResponse = $svc->autoProgress($roomId, $content);
        }

        Response::success(['message' => $msg, 'ai_response' => $aiResponse]);
    }

    // ═══════════════════════════════════════════════════════════
    // KI-AUTOPILOT: Session-Steuerung
    // ═══════════════════════════════════════════════════════════

    public function adminAutoWelcome(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoWelcome($roomId);

        if (!$msg) Response::error('KI konnte keine Begr\u{00fc}\u{00df}ung generieren', 500);
        Response::success(['message' => $msg], 'Session er\u{00f6}ffnet');
    }

    public function adminAutoProgress(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $d      = $this->input();
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $topic = trim($d['topic'] ?? '');
        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoProgress($roomId, $topic ?: null);

        if (!$msg) Response::error('KI konnte keinen \u{00dc}bergang generieren', 500);
        Response::success(['message' => $msg]);
    }

    public function adminAutoWrapUp(array $params): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ? AND status = 'live'",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden oder nicht live', 404);

        $svc = new GroupCoachingEnhanceService();
        $msg = $svc->autoWrapUp($roomId);

        if (!$msg) Response::error('KI konnte keinen Abschluss generieren', 500);
        Response::success(['message' => $msg], 'Session wird abgeschlossen');
    }

    // ═══════════════════════════════════════════════════════════
    // v1.1: Raum-Lösch-Funktion (Cascade über alle GC-Tabellen)
    // ═══════════════════════════════════════════════════════════

    public function adminDelete(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id, status, title FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        if ($room->status === 'live') {
            Response::error('Live-Session kann nicht gel\u{00f6}scht werden — bitte erst beenden', 422);
        }

        $this->db->execute("DELETE FROM group_coaching_messages       WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_participants   WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_hand_raises    WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_pre_questions  WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_waitlist       WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_reminders      WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_voice_queue    WHERE room_id = ?", [$roomId]);
        $this->db->execute("DELETE FROM group_coaching_summaries      WHERE room_id = ?", [$roomId]);

        try { $this->db->execute("DELETE FROM group_coaching_bookings WHERE room_id = ?", [$roomId]); } catch (\Throwable $e) {}

        $this->db->execute("DELETE FROM posts WHERE webapp_id = ? AND linked_type = 'coaching' AND linked_id = ?", [$webapp->id, $roomId]);
        $this->db->execute("DELETE FROM group_coaching_rooms WHERE id = ?", [$roomId]);

        Response::success(null, 'Raum gel\u{00f6}scht');
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers
    // ═══════════════════════════════════════════════════════════

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp', 404); exit; }
        return $w;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

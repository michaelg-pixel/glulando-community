<?php
/**
 * GroupCoachingMeetingController v1.1
 *
 * v1.1: rsvpStatus liefert thumbnail_url + evergreen_video_url für Community-Card
 * v1.0: Meeting-Daten + RSVP-Funktionen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GroupCoachingLiveService;

class GroupCoachingMeetingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /group-coaching/{id}/meeting → Video/Evergreen-Konfig */
    public function meeting(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT video_enabled, video_provider, video_room_name,
                    evergreen_enabled, evergreen_video_url, evergreen_video_thumbnail,
                    meeting_type, meeting_url, session_mode, status, voice_auto_play
             FROM group_coaching_rooms
             WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        Response::success([
            'video_enabled'             => (int)($room->video_enabled ?? 0),
            'video_provider'            => $room->video_provider,
            'video_room_name'           => $room->video_room_name,
            'evergreen_enabled'         => (int)($room->evergreen_enabled ?? 0),
            'evergreen_video_url'       => $room->evergreen_video_url,
            'evergreen_video_thumbnail' => $room->evergreen_video_thumbnail,
            'meeting_type'              => $room->meeting_type,
            'meeting_url'               => $room->meeting_url,
            'session_mode'              => $room->session_mode,
            'status'                    => $room->status,
            'voice_auto_play'           => (int)($room->voice_auto_play ?? 0),
        ]);
    }

    /** GET /group-coaching/{id}/rsvp-status → Status + Counter + Media */
    public function rsvpStatus(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT id, status, max_participants, scheduled_at, title,
                    thumbnail_url, evergreen_video_url, evergreen_video_thumbnail
             FROM group_coaching_rooms
             WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        );
        if (!$room) Response::error('Raum nicht gefunden', 404);

        $cnt = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM group_coaching_participants
             WHERE room_id = ? AND status IN ('registered','active')",
            [$roomId]
        );
        $reg = $this->db->queryOne(
            "SELECT id, status FROM group_coaching_participants
             WHERE room_id = ? AND user_id = ? AND status IN ('registered','active')",
            [$roomId, $user->sub]
        );

        Response::success([
            'room_status'              => $room->status,
            'room_title'               => $room->title,
            'scheduled_at'             => $room->scheduled_at,
            'max_participants'         => (int)$room->max_participants,
            'participant_count'        => (int)($cnt->c ?? 0),
            'registered'               => (bool)$reg,
            'thumbnail_url'            => $room->thumbnail_url,
            'evergreen_video_url'      => $room->evergreen_video_url,
            'evergreen_video_thumbnail'=> $room->evergreen_video_thumbnail,
        ]);
    }

    /** POST /group-coaching/{id}/register → Platz reservieren */
    public function register(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        if (!$this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        )) Response::error('Raum nicht gefunden', 404);

        $result = (new GroupCoachingLiveService())->register($roomId, $user->sub);
        if (empty($result['success'])) {
            Response::error($result['error'] ?? 'Fehler', 400);
        }
        Response::success($result, $result['waitlisted'] ?? false ? 'Auf Warteliste' : 'Angemeldet');
    }

    /** DELETE /group-coaching/{id}/register → Abmelden */
    public function unregister(array $params = []): void
    {
        $user   = $this->auth();
        $webapp = $this->webapp($user);
        $roomId = (int)($params['id'] ?? 0);

        if (!$this->db->queryOne(
            "SELECT id FROM group_coaching_rooms WHERE id = ? AND webapp_id = ?",
            [$roomId, $webapp->id]
        )) Response::error('Raum nicht gefunden', 404);

        (new GroupCoachingLiveService())->unregister($roomId, $user->sub);
        Response::success(null, 'Abgemeldet');
    }

    // ═══ Helpers ═══

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp', 404); exit; }
        return $w;
    }
}

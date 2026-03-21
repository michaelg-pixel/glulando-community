<?php
/**
 * glulando.de — Buddy Controller v1.0
 * Member-facing: Buddy-Vorschlaege abrufen + akzeptieren/ablehnen.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\BuddyMatchService;

class BuddyController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /bubble/buddies — Pending Buddy-Vorschlaege */
    public function pending(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $svc = new BuddyMatchService();
        $suggestions = $svc->getPendingSuggestions($wid, $user->sub);

        Response::success(['buddies' => $suggestions]);
    }

    /** POST /bubble/buddies/{id}/respond — Akzeptieren/Ablehnen */
    public function respond(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }

        $matchId = (int)($params['id'] ?? 0);
        if (!$matchId) { Response::error('Match-ID fehlt.', 422); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $response = $input['response'] ?? '';
        if (!in_array($response, ['accepted', 'rejected'])) {
            Response::error('response muss "accepted" oder "rejected" sein.', 422);
            return;
        }

        $svc = new BuddyMatchService();
        $ok = $svc->respond($matchId, $user->sub, $response);

        if (!$ok) { Response::error('Match nicht gefunden oder bereits beantwortet.', 404); return; }

        // Bei Akzeptanz: DM-Chat erstellen
        if ($response === 'accepted') {
            $match = $this->db->queryOne("SELECT user_a_id, user_b_id FROM buddy_matches WHERE id = ?", [$matchId]);
            if ($match) {
                $buddyId = ($match->user_a_id == $user->sub) ? $match->user_b_id : $match->user_a_id;
                // Pruefen ob DM-Chat schon existiert
                $existing = $this->db->queryOne(
                    "SELECT cr.id FROM chat_rooms cr
                     JOIN chat_room_members m1 ON m1.room_id = cr.id AND m1.user_id = ?
                     JOIN chat_room_members m2 ON m2.room_id = cr.id AND m2.user_id = ?
                     WHERE cr.webapp_id = ? AND cr.type = 'dm' LIMIT 1",
                    [$user->sub, $buddyId, $wid]
                );

                if (!$existing) {
                    try {
                        $roomId = $this->db->insert(
                            "INSERT INTO chat_rooms (webapp_id, type, created_by, created_at) VALUES (?, 'dm', ?, NOW())",
                            [$wid, $user->sub]
                        );
                        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $user->sub]);
                        $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $buddyId]);
                    } catch (\Exception $e) {}
                }
            }
        }

        Response::success(['status' => $response]);
    }
}

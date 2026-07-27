<?php
/**
 * glulando — ChatRoom Invite Controller v1.2
 * v1.2: + discover() / joinPublic() — oeffentliche Gruppen (is_public=1) finden und beitreten.
 * v1.1: Beitritt ueber Invite-Link vergibt dem Gruppen-Ersteller Punkte
 *       (Earn-Rule 'group_invite', fail-silent).
 * v1.0: Invite-Link generieren + Join via Token
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class ChatRoomInviteController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /chat-rooms/{id}/invite-link — Token generieren (Owner/Admin) */
    public function generateLink(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $roomId = (int) ($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT cr.* FROM chat_rooms cr
             JOIN chat_room_members crm ON crm.room_id = cr.id AND crm.user_id = ?
             WHERE cr.id = ? AND cr.webapp_id = ? AND cr.is_active = 1 AND cr.type = 'group'",
            [$u->sub, $roomId, $wid]
        );
        if (!$room) {
            Response::error('Gruppe nicht gefunden.', 404);
            return;
        }

        $membership = $this->db->queryOne(
            "SELECT role FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $u->sub]
        );
        if (!in_array($membership->role ?? '', ['owner', 'admin'])) {
            Response::error('Nur Owner/Admin duerfen Einlade-Links erstellen.', 403);
            return;
        }

        if ($room->invite_token) {
            $token = $room->invite_token;
        } else {
            $token = bin2hex(random_bytes(16));
            $this->db->execute("UPDATE chat_rooms SET invite_token = ? WHERE id = ?", [$token, $roomId]);
        }

        Response::success(['token' => $token, 'link' => $this->link($wid, $token)]);
    }

    /** POST /chat-rooms/{id}/revoke-invite — Token loeschen */
    public function revokeLink(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $roomId = (int) ($params['id'] ?? 0);

        $membership = $this->db->queryOne(
            "SELECT crm.role FROM chat_room_members crm
             JOIN chat_rooms cr ON cr.id = crm.room_id
             WHERE crm.room_id = ? AND crm.user_id = ? AND cr.webapp_id = ? AND cr.type = 'group'",
            [$roomId, $u->sub, $wid]
        );
        if (!in_array($membership->role ?? '', ['owner', 'admin'])) {
            Response::error('Keine Berechtigung.', 403);
            return;
        }

        $this->db->execute("UPDATE chat_rooms SET invite_token = NULL WHERE id = ?", [$roomId]);
        Response::success(null, 'Einlade-Link deaktiviert.');
    }

    /** POST /chat-rooms/join/{token} — Beitreten via Invite-Link */
    public function joinViaToken(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $token = $params['id'] ?? '';

        if (strlen($token) < 16) { Response::error('Ungueltiger Einlade-Link.', 422); return; }

        $room = $this->db->queryOne(
            "SELECT * FROM chat_rooms WHERE invite_token = ? AND webapp_id = ? AND is_active = 1 AND type = 'group'",
            [$token, $wid]
        );
        if (!$room) { Response::error('Einlade-Link ungueltig oder abgelaufen.', 404); return; }

        $res = $this->joinRoom($room, (int) $u->sub);
        if (isset($res['error'])) { Response::error($res['error'], $res['code']); return; }

        if (!$res['already']) {
            // v1.1: Punkte fuer den Gruppen-Ersteller (fail-silent)
            $this->awardInviter($wid, (int) $room->created_by, (int) $u->sub);
        }

        Response::success(
            ['room_id' => $room->id, 'already_member' => $res['already']],
            $res['already'] ? 'Du bist bereits Mitglied.' : 'Willkommen in der Gruppe!'
        );
    }

    /** GET /chat-rooms/discover — oeffentliche Gruppen des Tenants */
    public function discover(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();

        $rows = $this->db->query(
            "SELECT cr.id, cr.name, cr.description, cr.avatar_emoji, cr.avatar_url, cr.max_members,
                    cr.last_message_at,
                    (SELECT COUNT(*) FROM chat_room_members cm WHERE cm.room_id = cr.id) AS member_count,
                    (SELECT COUNT(*) FROM chat_room_members cm2 WHERE cm2.room_id = cr.id AND cm2.user_id = ?) AS is_member
             FROM chat_rooms cr
             WHERE cr.webapp_id = ? AND cr.type = 'group' AND cr.is_active = 1 AND cr.is_public = 1
             ORDER BY is_member ASC, member_count DESC, cr.last_message_at DESC
             LIMIT 50",
            [$u->sub, $wid]
        );

        $out = array_map(fn($r) => [
            'id'           => (int) $r->id,
            'name'         => $r->name,
            'description'  => $r->description,
            'emoji'        => $r->avatar_emoji,
            'avatar_url'   => $r->avatar_url,
            'member_count' => (int) $r->member_count,
            'max_members'  => (int) $r->max_members,
            'is_member'    => ((int) $r->is_member) > 0,
            'is_full'      => ((int) $r->member_count) >= ((int) $r->max_members),
        ], $rows);

        Response::success(['groups' => $out]);
    }

    /** POST /chat-rooms/{id}/join-public — oeffentlicher Gruppe beitreten */
    public function joinPublic(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $roomId = (int) ($params['id'] ?? 0);

        $room = $this->db->queryOne(
            "SELECT * FROM chat_rooms WHERE id = ? AND webapp_id = ? AND type = 'group' AND is_active = 1 AND is_public = 1",
            [$roomId, $wid]
        );
        if (!$room) { Response::error('Gruppe nicht gefunden oder nicht oeffentlich.', 404); return; }

        $res = $this->joinRoom($room, (int) $u->sub);
        if (isset($res['error'])) { Response::error($res['error'], $res['code']); return; }

        Response::success(
            ['room_id' => $room->id, 'already_member' => $res['already']],
            $res['already'] ? 'Du bist bereits Mitglied.' : 'Beigetreten!'
        );
    }

    // ── Helpers ──

    /** @return array{already?:bool,error?:string,code?:int} */
    private function joinRoom(object $room, int $userId): array
    {
        $already = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$room->id, $userId]
        );
        if ($already) return ['already' => true];

        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM chat_room_members WHERE room_id = ?", [$room->id]);
        if ((int) ($count->c ?? 0) >= (int) $room->max_members) {
            return ['error' => 'Gruppe ist voll (' . (int) $room->max_members . ' Mitglieder).', 'code' => 422];
        }

        $this->db->insert(
            "INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?, ?, 'member')",
            [$room->id, $userId]
        );

        $name = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$userId]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?, ?, ?, 'system')",
            [$room->id, $userId, ($name->name ?? 'Jemand') . ' ist der Gruppe beigetreten']
        );
        $this->db->execute("UPDATE chat_rooms SET last_message_at = NOW() WHERE id = ?", [$room->id]);

        return ['already' => false];
    }

    private function awardInviter(int $wid, int $inviterId, int $joinerId): void
    {
        if ($inviterId <= 0 || $inviterId === $joinerId) return;
        try {
            (new GamificationService())->award($wid, $inviterId, 'group_invite');
        } catch (\Throwable $e) {
            error_log('group_invite award: ' . $e->getMessage());
        }
    }

    private function link(int $wid, string $token): string
    {
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $host = ($webapp->subdomain ?? '') ? $webapp->subdomain . '.glulando.de' : 'glulando.de';
        return 'https://' . $host . '/messages/join/' . $token;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function webappId(): int
    {
        $wid = (int) ($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) { Response::error('Keine WebApp.', 400); exit; }
        return $wid;
    }
}

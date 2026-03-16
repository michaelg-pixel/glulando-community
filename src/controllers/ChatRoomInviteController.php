<?php
/**
 * glulando — ChatRoom Invite Controller v1.0
 * Invite-Link generieren + Join via Token
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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

        // Existierenden Token wiederverwenden oder neuen generieren
        if ($room->invite_token) {
            $token = $room->invite_token;
        } else {
            $token = bin2hex(random_bytes(16));
            $this->db->execute(
                "UPDATE chat_rooms SET invite_token = ? WHERE id = ?",
                [$token, $roomId]
            );
        }

        // Domain ermitteln
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $host = ($webapp->subdomain ?? '') ? $webapp->subdomain . '.glulando.de' : 'glulando.de';
        $link = 'https://' . $host . '/messages/join/' . $token;

        Response::success(['token' => $token, 'link' => $link]);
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

    /** POST /chat-rooms/join/{token} — Beitreten via Invite-Link (auth required) */
    public function joinViaToken(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->webappId();
        $token = $params['id'] ?? '';

        if (strlen($token) < 16) {
            Response::error('Ungueltiger Einlade-Link.', 422);
            return;
        }

        $room = $this->db->queryOne(
            "SELECT * FROM chat_rooms WHERE invite_token = ? AND webapp_id = ? AND is_active = 1 AND type = 'group'",
            [$token, $wid]
        );
        if (!$room) {
            Response::error('Einlade-Link ungueltig oder abgelaufen.', 404);
            return;
        }

        // Schon Mitglied?
        $already = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$room->id, $u->sub]
        );
        if ($already) {
            Response::success(['room_id' => $room->id, 'already_member' => true], 'Du bist bereits Mitglied.');
            return;
        }

        // Max Members pruefen
        $count = $this->db->queryOne("SELECT COUNT(*) as c FROM chat_room_members WHERE room_id = ?", [$room->id]);
        if ((int) ($count->c ?? 0) >= $room->max_members) {
            Response::error('Gruppe ist voll (' . $room->max_members . ' Mitglieder).', 422);
            return;
        }

        // Beitreten
        $this->db->insert(
            "INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?, ?, 'member')",
            [$room->id, $u->sub]
        );

        $userName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$u->sub]);
        $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?, ?, ?, 'system')",
            [$room->id, $u->sub, ($userName->name ?? 'Jemand') . ' ist ueber Einlade-Link beigetreten']
        );

        Response::success(['room_id' => $room->id, 'already_member' => false], 'Willkommen in der Gruppe!');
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

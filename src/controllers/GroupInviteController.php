<?php
/**
 * glulando — GroupInviteController v1.0
 * Mitglieder laden andere per Profil in Gruppen ein.
 * 3 Follow-Up Push Notifications, Stop bei Accept/Decline.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PushService;

class GroupInviteController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /group-invitations/my-groups — Gruppen des Users (fuer Invite-Picker) */
    public function myGroups(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->wid();
        $groups = $this->db->query(
            "SELECT cr.id, cr.name, cr.avatar_emoji, cr.invite_token,
                    (SELECT COUNT(*) FROM chat_room_members WHERE room_id = cr.id) as cnt
             FROM chat_rooms cr
             JOIN chat_room_members crm ON crm.room_id = cr.id AND crm.user_id = ?
             WHERE cr.webapp_id = ? AND cr.type = 'group' AND cr.is_active = 1
               AND crm.role IN ('owner','admin')
             ORDER BY cr.name",
            [$u->sub, $wid]
        );
        Response::success(['groups' => $groups]);
    }

    /** POST /group-invitations — Einladung erstellen + erste Push senden */
    public function create(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->wid();
        $in = $this->input();
        $roomId = (int)($in['room_id'] ?? 0);
        $inviteeId = (int)($in['invitee_id'] ?? 0);

        if (!$roomId || !$inviteeId) {
            Response::error('room_id und invitee_id erforderlich.', 422);
            return;
        }
        if ($inviteeId === (int)$u->sub) {
            Response::error('Du kannst dich nicht selbst einladen.', 422);
            return;
        }

        // Pruefen: User ist Owner/Admin der Gruppe
        $mem = $this->db->queryOne(
            "SELECT crm.role FROM chat_room_members crm
             JOIN chat_rooms cr ON cr.id = crm.room_id
             WHERE crm.room_id = ? AND crm.user_id = ? AND cr.webapp_id = ? AND cr.type = 'group' AND cr.is_active = 1",
            [$roomId, $u->sub, $wid]
        );
        if (!$mem || !in_array($mem->role, ['owner', 'admin'])) {
            Response::error('Nur Owner/Admin duerfen einladen.', 403);
            return;
        }

        // Pruefen: Invitee existiert im gleichen Tenant
        $tid = (int)($u->tid ?? 0);
        $invitee = $this->db->queryOne(
            "SELECT id, name FROM users WHERE id = ? AND tenant_id = ?",
            [$inviteeId, $tid]
        );
        if (!$invitee) {
            Response::error('Benutzer nicht gefunden.', 404);
            return;
        }

        // Schon Mitglied?
        $already = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$roomId, $inviteeId]
        );
        if ($already) {
            Response::error('Bereits Mitglied dieser Gruppe.', 422);
            return;
        }

        // Existierende pending-Einladung?
        $existing = $this->db->queryOne(
            "SELECT id FROM group_invitations WHERE room_id = ? AND invitee_id = ? AND status = 'pending'",
            [$roomId, $inviteeId]
        );
        if ($existing) {
            Response::error('Einladung bereits gesendet.', 422);
            return;
        }

        // Reset bei declined (erneut einladen erlauben)
        $this->db->execute(
            "DELETE FROM group_invitations WHERE room_id = ? AND invitee_id = ? AND status = 'declined'",
            [$roomId, $inviteeId]
        );

        // Einladung erstellen — naechster Follow-Up in 24h
        $nextFu = date('Y-m-d H:i:s', strtotime('+24 hours'));
        $this->db->insert(
            "INSERT INTO group_invitations (room_id, inviter_id, invitee_id, webapp_id, status, follow_ups_sent, next_follow_up_at)
             VALUES (?,?,?,?,'pending',0,?)",
            [$roomId, $u->sub, $inviteeId, $wid, $nextFu]
        );

        // Invite-Token sicherstellen
        $room = $this->db->queryOne("SELECT name, invite_token FROM chat_rooms WHERE id = ?", [$roomId]);
        $token = $room->invite_token;
        if (!$token) {
            $token = bin2hex(random_bytes(16));
            $this->db->execute("UPDATE chat_rooms SET invite_token = ? WHERE id = ?", [$token, $roomId]);
        }

        // Erste Push senden
        $senderName = $this->db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$u->sub]);
        $sName = $senderName->first_name ?: $senderName->name ?: 'Jemand';
        $this->sendInvitePush($inviteeId, $wid, $sName, $room->name ?? 'Gruppe', $token, $roomId);

        // In-App Notification
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link)
             VALUES (?,?,'group_invite',?,?,?)",
            [$inviteeId, $wid, 'Gruppeneinladung',
             $sName . ' laedt dich in "' . ($room->name ?? 'Gruppe') . '" ein',
             '/messages/join/' . $token]
        );

        Response::success(['sent' => true], 'Einladung gesendet!');
    }

    /** POST /group-invitations/{id}/accept */
    public function accept(array $params = []): void
    {
        $u = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $inv = $this->db->queryOne(
            "SELECT * FROM group_invitations WHERE id = ? AND invitee_id = ? AND status = 'pending'",
            [$id, $u->sub]
        );
        if (!$inv) {
            Response::error('Einladung nicht gefunden.', 404);
            return;
        }

        // Beitreten
        $already = $this->db->queryOne(
            "SELECT id FROM chat_room_members WHERE room_id = ? AND user_id = ?",
            [$inv->room_id, $u->sub]
        );
        if (!$already) {
            $this->db->insert(
                "INSERT INTO chat_room_members (room_id, user_id, role) VALUES (?,?,'member')",
                [$inv->room_id, $u->sub]
            );
            $uName = $this->db->queryOne("SELECT name FROM users WHERE id = ?", [$u->sub]);
            $this->db->insert(
                "INSERT INTO chat_room_messages (room_id, sender_id, content, message_type) VALUES (?,?,?,'system')",
                [$inv->room_id, $u->sub, ($uName->name ?? 'Jemand') . ' ist beigetreten']
            );
        }

        $this->db->execute(
            "UPDATE group_invitations SET status = 'accepted', responded_at = NOW() WHERE id = ?",
            [$id]
        );

        Response::success(['room_id' => $inv->room_id], 'Beigetreten!');
    }

    /** POST /group-invitations/{id}/decline */
    public function decline(array $params = []): void
    {
        $u = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $inv = $this->db->queryOne(
            "SELECT * FROM group_invitations WHERE id = ? AND invitee_id = ? AND status = 'pending'",
            [$id, $u->sub]
        );
        if (!$inv) {
            Response::error('Einladung nicht gefunden.', 404);
            return;
        }

        $this->db->execute(
            "UPDATE group_invitations SET status = 'declined', responded_at = NOW() WHERE id = ?",
            [$id]
        );

        Response::success(null, 'Einladung abgelehnt.');
    }

    /** GET /group-invitations/pending — offene Einladungen des Users */
    public function pending(array $params = []): void
    {
        $u = $this->auth();
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT gi.id, gi.room_id, gi.created_at,
                    cr.name as room_name, cr.avatar_emoji, cr.invite_token,
                    iu.name as inviter_name, iu.first_name as inviter_first, iu.avatar_url as inviter_avatar
             FROM group_invitations gi
             JOIN chat_rooms cr ON cr.id = gi.room_id
             JOIN users iu ON iu.id = gi.inviter_id
             WHERE gi.invitee_id = ? AND gi.webapp_id = ? AND gi.status = 'pending'
             ORDER BY gi.created_at DESC",
            [$u->sub, $wid]
        );
        Response::success(['invitations' => $rows]);
    }

    /** Cron: Follow-Up Push senden (aufgerufen via run.php) */
    public static function processFollowUps(): void
    {
        $db = Database::getInstance();
        $push = new PushService();

        $pending = $db->query(
            "SELECT gi.*, cr.name as room_name, cr.invite_token,
                    u.name as inviter_name, u.first_name as inviter_first
             FROM group_invitations gi
             JOIN chat_rooms cr ON cr.id = gi.room_id
             JOIN users u ON u.id = gi.inviter_id
             WHERE gi.status = 'pending'
               AND gi.follow_ups_sent < 3
               AND gi.next_follow_up_at IS NOT NULL
               AND gi.next_follow_up_at <= NOW()"
        );

        foreach ($pending as $inv) {
            $num = (int)$inv->follow_ups_sent + 1;
            $sName = $inv->inviter_first ?: $inv->inviter_name ?: 'Jemand';
            $rName = $inv->room_name ?: 'Gruppe';
            $token = $inv->invite_token;

            $msgs = [
                1 => $sName . ' wartet auf deine Antwort fuer "' . $rName . '"',
                2 => 'Letzte Erinnerung: ' . $sName . ' hat dich in "' . $rName . '" eingeladen',
                3 => 'Finale Erinnerung: Einladung zu "' . $rName . '" laeuft bald ab',
            ];

            $host = 'glulando.de';
            $webapp = $db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$inv->webapp_id]);
            if ($webapp && $webapp->subdomain) $host = $webapp->subdomain . '.glulando.de';

            $joinUrl = 'https://' . $host . '/messages/join/' . $token;
            $declineUrl = 'https://' . $host . '/group-invite-decline/' . $inv->id;

            $payload = [
                'title' => 'Gruppeneinladung',
                'body'  => $msgs[$num] ?? $msgs[3],
                'url'   => $joinUrl,
                'tag'   => 'group-invite-' . $inv->room_id . '-' . $inv->invitee_id,
                'actions'    => [
                    ['action' => 'join', 'title' => 'Beitreten'],
                    ['action' => 'decline', 'title' => 'Ablehnen'],
                ],
                'actionUrls' => [
                    'join'    => $joinUrl,
                    'decline' => $declineUrl,
                ],
            ];

            $push->sendToUser((int)$inv->invitee_id, (int)$inv->webapp_id, $payload);

            $nextFu = $num < 3 ? date('Y-m-d H:i:s', strtotime('+24 hours')) : null;
            $db->execute(
                "UPDATE group_invitations SET follow_ups_sent = ?, next_follow_up_at = ? WHERE id = ?",
                [$num, $nextFu, $inv->id]
            );
        }
    }

    // ── Helpers ──

    private function sendInvitePush(int $uid, int $wid, string $sName, string $rName, string $token, int $roomId): void
    {
        $push = new PushService();
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$wid]);
        $host = ($webapp->subdomain ?? '') ? $webapp->subdomain . '.glulando.de' : 'glulando.de';
        $joinUrl = 'https://' . $host . '/messages/join/' . $token;

        // Decline-URL: wird im Frontend per API gehandelt
        $inv = $this->db->queryOne(
            "SELECT id FROM group_invitations WHERE room_id = ? AND invitee_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1",
            [$roomId, $uid]
        );
        $declineUrl = 'https://' . $host . '/group-invite-decline/' . ($inv->id ?? 0);

        $payload = [
            'title'      => $sName . ' laedt dich ein!',
            'body'       => 'Tritt der Gruppe "' . $rName . '" bei!',
            'url'        => $joinUrl,
            'tag'        => 'group-invite-' . $roomId . '-' . $uid,
            'actions'    => [
                ['action' => 'join', 'title' => 'Beitreten'],
                ['action' => 'decline', 'title' => 'Ablehnen'],
            ],
            'actionUrls' => [
                'join'    => $joinUrl,
                'decline' => $declineUrl,
            ],
        ];
        $push->sendToUser($uid, $wid, $payload);
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) { Response::error('Keine WebApp.', 400); exit; }
        return $wid;
    }

    private function input(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

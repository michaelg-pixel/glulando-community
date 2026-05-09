<?php
/**
 * glulando.de — Coach DM Controller
 * Member nutzt einen coach_dm_voucher: erstellt einen DM-Chatroom mit dem Tenant-Admin
 * (oder findet einen existierenden), sendet dort eine Nachricht mit Priority-Marker
 * und konsumiert den Voucher.
 *
 * Endpoints:
 *  GET   /api/v1/coach-dm/status   — Voucher verfuegbar? + Coach-Info
 *  POST  /api/v1/coach-dm/send     — Nachricht abschicken (verbraucht Voucher)
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CoachDmController
{
    private Database $db;
    private const MAX_MSG_LENGTH = 1500;

    public function __construct() { $this->db = Database::getInstance(); }

    // ─── Status: Voucher? + Coach-Daten ────────────────────
    public function status(array $params): void
    {
        [$user, $webapp] = $this->auth();

        $voucher = $this->db->queryOne(
            "SELECT id FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'coach_dm_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );

        $coach = $this->resolveCoach((int)$webapp->tenant_id, (int)$user->sub);

        Response::success([
            'has_voucher' => !!$voucher,
            'coach' => $coach,
        ]);
    }

    // ─── Senden ────────────────────────────────────────────
    public function send(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $input = $this->json();
        $message = trim((string)($input['message'] ?? ''));
        if ($message === '')                    Response::error('Nachricht darf nicht leer sein.', 422);
        if (mb_strlen($message) > self::MAX_MSG_LENGTH) Response::error('Max ' . self::MAX_MSG_LENGTH . ' Zeichen.', 422);

        // Voucher pruefen
        $voucher = $this->db->queryOne(
            "SELECT id, meta FROM user_perks
             WHERE user_id = ? AND webapp_id = ? AND perk_type = 'coach_dm_voucher'
               AND consumed_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             ORDER BY created_at ASC LIMIT 1",
            [$user->sub, $webapp->id]
        );
        if (!$voucher) Response::error('Kein DM-Gutschein verfuegbar.', 422);

        // Coach finden
        $coach = $this->resolveCoach((int)$webapp->tenant_id, (int)$user->sub);
        if (!$coach || empty($coach['id'])) Response::error('Coach nicht gefunden.', 404);
        $coachId = (int)$coach['id'];

        // DM-Chatroom finden oder anlegen
        $roomId = $this->findOrCreateDmRoom((int)$user->sub, $coachId, (int)$webapp->id);
        if (!$roomId) Response::error('DM konnte nicht erstellt werden.', 500);

        // Priority-Marker als Prefix in der Nachricht (sichtbar fuer Coach)
        $prefixedMessage = "\u{2B50} [Priority-DM aus Punkte-Einloesung]\n\n" . $message;

        $messageId = $this->db->insert(
            "INSERT INTO chat_room_messages (room_id, user_id, content, message_type, created_at)
             VALUES (?, ?, ?, 'text', NOW())",
            [$roomId, $user->sub, $prefixedMessage]
        );

        // Voucher konsumieren — Meta sicher PHP-seitig mergen
        $meta = is_string($voucher->meta) ? (json_decode($voucher->meta, true) ?: []) : ($voucher->meta ?: []);
        $meta['room_id'] = $roomId;
        $meta['message_id'] = $messageId;
        $this->db->execute(
            "UPDATE user_perks SET consumed_at = NOW(), meta = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $voucher->id]
        );

        // Notification fuer Coach (nutzt nur vorhandene Spalten)
        try {
            $this->db->insert(
                "INSERT INTO notifications (webapp_id, user_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'coach_dm_priority', ?, ?, ?, 0, NOW())",
                [
                    $webapp->id, $coachId,
                    "\u{2B50} Priority-DM von einem Member",
                    mb_substr($message, 0, 180) . (mb_strlen($message) > 180 ? '…' : ''),
                    '/chat-rooms/' . $roomId,
                ]
            );
        } catch (\Throwable $e) { /* schemas can vary */ }

        Response::success([
            'room_id'    => $roomId,
            'message_id' => $messageId,
        ], 'Nachricht gesendet — der Coach bekommt sie mit hoher Prioritaet.');
    }

    // ─── Helpers ───────────────────────────────────────────
    private function resolveCoach(int $tenantId, int $excludeUserId): ?array
    {
        $row = $this->db->queryOne(
            "SELECT id, name, avatar_url FROM users
             WHERE tenant_id = ? AND role IN ('admin','superadmin') AND id <> ?
             ORDER BY (role = 'admin') DESC, id ASC LIMIT 1",
            [$tenantId, $excludeUserId]
        );
        if (!$row) return null;
        return [
            'id'     => (int)$row->id,
            'name'   => $row->name,
            'avatar' => $row->avatar_url ?? null,
        ];
    }

    private function findOrCreateDmRoom(int $memberId, int $coachId, int $webappId): ?int
    {
        $existing = $this->db->queryOne(
            "SELECT cr.id FROM chat_rooms cr
             JOIN chat_room_members m1 ON m1.room_id = cr.id AND m1.user_id = ?
             JOIN chat_room_members m2 ON m2.room_id = cr.id AND m2.user_id = ?
             WHERE cr.type = 'dm' AND cr.webapp_id = ?
             LIMIT 1",
            [$memberId, $coachId, $webappId]
        );
        if ($existing) return (int)$existing->id;

        try {
            $roomId = (int)$this->db->insert(
                "INSERT INTO chat_rooms (webapp_id, name, type, created_by, created_at)
                 VALUES (?, '', 'dm', ?, NOW())",
                [$webappId, $memberId]
            );
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $memberId]);
            $this->db->insert("INSERT INTO chat_room_members (room_id, user_id, joined_at) VALUES (?, ?, NOW())", [$roomId, $coachId]);
            return $roomId;
        } catch (\Throwable $e) {
            error_log('[CoachDm] room create failed: ' . $e->getMessage());
            return null;
        }
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

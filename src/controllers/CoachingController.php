<?php
/**
 * glulando.de — Coaching Controller v1.1
 * UPDATE 04.03.2026: KI-Agent Auto-Reply via CoachingAiService
 *
 * 1:1 Coaching-Room: Chat zwischen Coach (Admin/KI) und Member.
 * Wenn coaching_agent_config.agent_enabled = 1, antwortet die KI
 * automatisch auf Member-Nachrichten.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CoachingAiService;

class CoachingController
{
    private Database $db;

    private const MSG_LIMIT = 50;
    private const MAX_MSG_LENGTH = 5000;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Sessions verwalten
    // ═══════════════════════════════════════════════════════════

    public function adminSessions(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $status = $_GET['status'] ?? null;
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 20;
        $offset = ($page - 1) * $limit;

        $where  = "cs.webapp_id = ? AND cs.coach_id = ?";
        $bind   = [$webapp->id, $user->sub];

        if ($status && in_array($status, ['scheduled', 'active', 'completed', 'cancelled'])) {
            $where .= " AND cs.status = ?";
            $bind[] = $status;
        }

        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM coaching_sessions cs WHERE {$where}", $bind);

        $sessions = $this->db->query(
            "SELECT cs.*, u.name as member_name, u.email as member_email, u.avatar_url as member_avatar,
                    (SELECT COUNT(*) FROM coaching_messages cm WHERE cm.session_id = cs.id AND cm.is_read = 0 AND cm.sender_id != ?) as unread
             FROM coaching_sessions cs JOIN users u ON u.id = cs.member_id
             WHERE {$where} ORDER BY cs.updated_at DESC LIMIT ? OFFSET ?",
            array_merge([$user->sub], $bind, [$limit, $offset])
        );

        $items = array_map(fn($s) => [
            'id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'notes' => $s->notes,
            'unread' => (int) $s->unread,
            'member' => ['id' => $s->member_id, 'name' => $s->member_name, 'email' => $s->member_email, 'avatar' => $s->member_avatar],
            'started_at' => $s->started_at, 'ended_at' => $s->ended_at, 'created_at' => $s->created_at, 'updated_at' => $s->updated_at,
        ], $sessions);

        Response::success(['sessions' => $items, 'pagination' => ['page' => $page, 'total' => (int) $total->cnt, 'pages' => ceil((int) $total->cnt / $limit)]]);
    }

    public function adminCreateSession(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input  = $this->getJsonInput();

        $memberId  = (int) ($input['member_id'] ?? 0);
        $title     = trim($input['title'] ?? '');
        $bookingId = !empty($input['booking_id']) ? (int) $input['booking_id'] : null;

        if (!$memberId) { Response::error('member_id ist erforderlich.', 422); }

        $member = $this->db->queryOne(
            "SELECT u.id, u.name FROM users u WHERE u.id = ? AND u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)",
            [$memberId, $webapp->id]
        );
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); }

        if (empty($title)) { $title = 'Coaching mit ' . ($member->name ?? 'Member'); }

        $sessionId = $this->db->insert(
            "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, booking_id, title, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())",
            [$webapp->id, $user->sub, $memberId, $bookingId, $title]
        );

        $this->db->insert("INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, ?, 'system', NOW())",
            [$sessionId, $user->sub, "Coaching-Session gestartet"]);

        // KI-Begrüßung senden wenn Agent aktiv
        $aiService = new CoachingAiService();
        $agentConfig = $aiService->getAgentConfig((int)$webapp->id);
        if ($agentConfig && !empty($agentConfig->greeting_message)) {
            $this->db->insert(
                "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, created_at) VALUES (?, ?, ?, 'text', 1, NOW())",
                [$sessionId, $user->sub, $agentConfig->greeting_message]
            );
        }

        Response::success(['session_id' => $sessionId, 'title' => $title], 'Coaching-Session erstellt.', 201);
    }

    public function adminShowSession(array $params): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) ($params['id'] ?? 0);

        $session = $this->db->queryOne(
            "SELECT cs.*, u.name as member_name, u.email as member_email, u.avatar_url as member_avatar
             FROM coaching_sessions cs JOIN users u ON u.id = cs.member_id
             WHERE cs.id = ? AND cs.webapp_id = ? AND cs.coach_id = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $messages = $this->getMessages($sessionId);
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);

        Response::success(['session' => $this->formatSession($session), 'messages' => $messages]);
    }

    public function adminUpdateSession(array $params): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $input     = $this->getJsonInput();
        $sessionId = (int) ($params['id'] ?? 0);

        $session = $this->db->queryOne("SELECT id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND coach_id = ?", [$sessionId, $webapp->id, $user->sub]);
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $updates = []; $bind = [];
        if (isset($input['title']))  { $updates[] = "title = ?";  $bind[] = trim($input['title']); }
        if (isset($input['notes']))  { $updates[] = "notes = ?";  $bind[] = trim($input['notes']); }
        if (isset($input['status']) && in_array($input['status'], ['scheduled', 'active', 'completed', 'cancelled'])) {
            $updates[] = "status = ?"; $bind[] = $input['status'];
            if ($input['status'] === 'completed') { $updates[] = "ended_at = NOW()"; }
            if ($input['status'] === 'active')    { $updates[] = "started_at = COALESCE(started_at, NOW())"; }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); }

        $bind[] = $sessionId;
        $this->db->execute("UPDATE coaching_sessions SET " . implode(', ', $updates) . " WHERE id = ?", $bind);
        Response::success(null, 'Session aktualisiert.');
    }

    public function adminSendMessage(array $params): void { $this->sendMessage($params, 'admin'); }

    public function adminEndSession(array $params): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) ($params['id'] ?? 0);

        $session = $this->db->queryOne("SELECT id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND coach_id = ?", [$sessionId, $webapp->id, $user->sub]);
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $this->db->execute("UPDATE coaching_sessions SET status = 'completed', ended_at = NOW() WHERE id = ?", [$sessionId]);
        $this->db->insert("INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, 'Session beendet', 'system', NOW())", [$sessionId, $user->sub]);
        Response::success(null, 'Session beendet.');
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: Sessions
    // ═══════════════════════════════════════════════════════════

    public function memberSessions(array $params): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $sessions = $this->db->query(
            "SELECT cs.*, u.name as coach_name, u.avatar_url as coach_avatar,
                    (SELECT COUNT(*) FROM coaching_messages cm WHERE cm.session_id = cs.id AND cm.is_read = 0 AND cm.sender_id != ?) as unread
             FROM coaching_sessions cs JOIN users u ON u.id = cs.coach_id
             WHERE cs.webapp_id = ? AND cs.member_id = ? ORDER BY cs.updated_at DESC",
            [$user->sub, $webapp->id, $user->sub]
        );

        $items = array_map(fn($s) => [
            'id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'unread' => (int) $s->unread,
            'coach' => ['id' => $s->coach_id, 'name' => $s->coach_name, 'avatar' => $s->coach_avatar],
            'started_at' => $s->started_at, 'ended_at' => $s->ended_at, 'created_at' => $s->created_at, 'updated_at' => $s->updated_at,
        ], $sessions);

        Response::success(['sessions' => $items]);
    }

    public function memberShowSession(array $params): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) ($params['id'] ?? 0);

        $session = $this->db->queryOne(
            "SELECT cs.*, u.name as coach_name, u.email as coach_email, u.avatar_url as coach_avatar
             FROM coaching_sessions cs JOIN users u ON u.id = cs.coach_id
             WHERE cs.id = ? AND cs.webapp_id = ? AND cs.member_id = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); }

        $messages = $this->getMessages($sessionId);
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);

        Response::success([
            'session' => [
                'id' => $session->id, 'title' => $session->title, 'status' => $session->status, 'notes' => null,
                'coach' => ['id' => $session->coach_id, 'name' => $session->coach_name, 'avatar' => $session->coach_avatar],
                'started_at' => $session->started_at, 'ended_at' => $session->ended_at,
            ],
            'messages' => $messages,
        ]);
    }

    public function memberSendMessage(array $params): void { $this->sendMessage($params, 'member'); }

    public function memberMarkRead(array $params): void
    {
        $user      = $this->getAuthUser();
        $sessionId = (int) ($params['id'] ?? 0);
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);
        Response::success(null, 'Gelesen.');
    }

    // ═══════════════════════════════════════════════════════════
    // SHARED: Nachricht senden + KI-Auto-Reply
    // ═══════════════════════════════════════════════════════════

    private function sendMessage(array $params, string $role): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $input     = $this->getJsonInput();
        $sessionId = (int) ($params['id'] ?? 0);

        $checkField = ($role === 'admin') ? 'coach_id' : 'member_id';
        $session = $this->db->queryOne(
            "SELECT id, status, coach_id, member_id, webapp_id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND {$checkField} = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); }
        if ($session->status === 'completed' || $session->status === 'cancelled') { Response::error('Session ist bereits beendet.', 422); }

        $content     = trim($input['content'] ?? '');
        $messageType = $input['message_type'] ?? 'text';
        $mediaUrl    = $input['media_url'] ?? null;

        if (!in_array($messageType, ['text', 'image', 'voice', 'file'])) { $messageType = 'text'; }
        if (empty($content) && empty($mediaUrl)) { Response::error('Nachricht oder Medium erforderlich.', 422); }
        if (mb_strlen($content) > self::MAX_MSG_LENGTH) { Response::error('Nachricht zu lang (max ' . self::MAX_MSG_LENGTH . ' Zeichen).', 422); }

        $msgId = $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, media_url, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
            [$sessionId, $user->sub, $content ?: null, $messageType, $mediaUrl]
        );

        if ($session->status === 'scheduled') {
            $this->db->execute("UPDATE coaching_sessions SET status = 'active', started_at = COALESCE(started_at, NOW()) WHERE id = ?", [$sessionId]);
        }
        $this->db->execute("UPDATE coaching_sessions SET updated_at = NOW() WHERE id = ?", [$sessionId]);

        $msg = $this->db->queryOne(
            "SELECT cm.*, u.name as sender_name, u.avatar_url as sender_avatar, u.role as sender_role
             FROM coaching_messages cm JOIN users u ON u.id = cm.sender_id WHERE cm.id = ?", [$msgId]
        );

        $responseData = ['message' => $this->formatMessage($msg, $user->sub)];

        // ── KI-Auto-Reply wenn Member schreibt und Agent aktiv ──
        if ($role === 'member' && $messageType === 'text' && !empty($content)) {
            try {
                $aiService = new CoachingAiService();
                $agentConfig = $aiService->getAgentConfig((int)$session->webapp_id);

                if ($agentConfig) {
                    $aiResult = $aiService->generateReply(
                        $sessionId,
                        (int)$session->webapp_id,
                        (int)$session->coach_id,
                        $content,
                        $agentConfig
                    );

                    // KI-Antwort laden und mitliefern
                    $aiMsg = $this->db->queryOne(
                        "SELECT cm.*, u.name as sender_name, u.avatar_url as sender_avatar, u.role as sender_role
                         FROM coaching_messages cm JOIN users u ON u.id = cm.sender_id WHERE cm.id = ?",
                        [$aiResult['message_id']]
                    );
                    if ($aiMsg) {
                        $formatted = $this->formatMessage($aiMsg, $user->sub);
                        $formatted['is_ai'] = true;
                        $responseData['ai_reply'] = $formatted;
                    }
                }
            } catch (\Throwable $e) {
                error_log("CoachingController: KI-Reply Fehler: " . $e->getMessage());
                $responseData['ai_error'] = 'KI-Antwort konnte nicht generiert werden.';
            }
        }

        Response::success($responseData, 'Nachricht gesendet.', 201);
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function getMessages(int $sessionId): array
    {
        $before = $_GET['before'] ?? null;
        $limit  = min((int) ($_GET['limit'] ?? self::MSG_LIMIT), 100);

        $where = "cm.session_id = ?"; $bind = [$sessionId];
        if ($before) { $where .= " AND cm.id < ?"; $bind[] = (int) $before; }
        $bind[] = $limit;

        $rows = $this->db->query(
            "SELECT cm.*, u.name as sender_name, u.avatar_url as sender_avatar, u.role as sender_role
             FROM coaching_messages cm JOIN users u ON u.id = cm.sender_id
             WHERE {$where} ORDER BY cm.created_at ASC LIMIT ?", $bind
        );

        $userId = ($GLOBALS['auth_user'] ?? null)?->sub;
        return array_map(fn($m) => $this->formatMessage($m, $userId), $rows);
    }

    private function formatMessage(object $m, ?int $currentUserId): array
    {
        return [
            'id' => $m->id, 'content' => $m->content, 'message_type' => $m->message_type,
            'media_url' => $m->media_url, 'is_mine' => (int) $m->sender_id === $currentUserId,
            'is_read' => (bool) $m->is_read, 'is_ai' => (bool) ($m->is_ai_generated ?? false),
            'sender' => ['id' => $m->sender_id, 'name' => $m->sender_name, 'avatar' => $m->sender_avatar, 'role' => $m->sender_role],
            'created_at' => $m->created_at,
        ];
    }

    private function formatSession(object $s): array
    {
        return [
            'id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'notes' => $s->notes,
            'member' => ['id' => $s->member_id, 'name' => $s->member_name, 'email' => $s->member_email, 'avatar' => $s->member_avatar],
            'started_at' => $s->started_at, 'ended_at' => $s->ended_at, 'created_at' => $s->created_at, 'updated_at' => $s->updated_at,
        ];
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

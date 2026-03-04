<?php
/**
 * glulando.de — Coaching Controller v1.3
 * FIX 04.03.2026: Router-kompatible Methoden-Signaturen (string $id statt array $params)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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
    // ADMIN: Sessions
    // ═══════════════════════════════════════════════════════════

    public function adminSessions(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $status = $_GET['status'] ?? null;
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 20;
        $offset = ($page - 1) * $limit;

        $where = "cs.webapp_id = ? AND cs.coach_id = ?";
        $bind  = [$webapp->id, $user->sub];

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
            'id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'notes' => $s->notes ?? null,
            'unread' => (int) ($s->unread ?? 0),
            'member' => ['id' => $s->member_id, 'name' => $s->member_name ?? '', 'email' => $s->member_email ?? '', 'avatar' => $s->member_avatar ?? null],
            'started_at' => $s->started_at ?? null, 'ended_at' => $s->ended_at ?? null,
            'created_at' => $s->created_at, 'updated_at' => $s->updated_at,
        ], $sessions);

        Response::success(['sessions' => $items, 'pagination' => [
            'page' => $page, 'total' => (int) ($total->cnt ?? 0),
            'pages' => max(1, ceil((int) ($total->cnt ?? 0) / $limit)),
        ]]);
    }

    public function adminCreateSession(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input  = $this->getJsonInput();

        $memberId  = (int) ($input['member_id'] ?? 0);
        $title     = trim($input['title'] ?? '');
        $bookingId = !empty($input['booking_id']) ? (int) $input['booking_id'] : null;

        if (!$memberId) { Response::error('member_id ist erforderlich.', 422); return; }

        $member = $this->db->queryOne(
            "SELECT u.id, u.name FROM users u WHERE u.id = ? AND u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)",
            [$memberId, $webapp->id]
        );
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        if (empty($title)) { $title = 'Coaching mit ' . ($member->name ?? 'Member'); }

        $sessionId = $this->db->insert(
            "INSERT INTO coaching_sessions (webapp_id, coach_id, member_id, booking_id, title, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', NOW())",
            [$webapp->id, $user->sub, $memberId, $bookingId, $title]
        );

        $this->db->insert(
            "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, 'Coaching-Session gestartet', 'system', NOW())",
            [$sessionId, $user->sub]
        );

        // KI-Begrüßung (crash-safe)
        try {
            $agentCfg = $this->db->queryOne("SELECT greeting_message FROM coaching_agent_config WHERE webapp_id = ? AND agent_enabled = 1", [$webapp->id]);
            if ($agentCfg && !empty($agentCfg->greeting_message)) {
                $this->db->insert(
                    "INSERT INTO coaching_messages (session_id, sender_id, content, message_type, is_ai_generated, created_at) VALUES (?, ?, ?, 'text', 1, NOW())",
                    [$sessionId, $user->sub, $agentCfg->greeting_message]
                );
            }
        } catch (\Throwable $e) {
            error_log("Coaching greeting error: " . $e->getMessage());
        }

        Response::success(['session_id' => $sessionId, 'title' => $title], 'Session erstellt.', 201);
    }

    public function adminShowSession(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) $id;

        $session = $this->db->queryOne(
            "SELECT cs.*, u.name as member_name, u.email as member_email, u.avatar_url as member_avatar
             FROM coaching_sessions cs JOIN users u ON u.id = cs.member_id
             WHERE cs.id = ? AND cs.webapp_id = ? AND cs.coach_id = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); return; }

        $messages = $this->getMessages($sessionId);
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);

        Response::success(['session' => $this->formatSession($session), 'messages' => $messages]);
    }

    public function adminUpdateSession(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $input     = $this->getJsonInput();
        $sessionId = (int) $id;

        $session = $this->db->queryOne("SELECT id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND coach_id = ?", [$sessionId, $webapp->id, $user->sub]);
        if (!$session) { Response::error('Session nicht gefunden.', 404); return; }

        $updates = []; $bind = [];
        if (isset($input['title']))  { $updates[] = "title = ?"; $bind[] = trim($input['title']); }
        if (isset($input['notes']))  { $updates[] = "notes = ?"; $bind[] = trim($input['notes']); }
        if (isset($input['status']) && in_array($input['status'], ['scheduled', 'active', 'completed', 'cancelled'])) {
            $updates[] = "status = ?"; $bind[] = $input['status'];
            if ($input['status'] === 'completed') $updates[] = "ended_at = NOW()";
            if ($input['status'] === 'active') $updates[] = "started_at = COALESCE(started_at, NOW())";
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }

        $bind[] = $sessionId;
        $this->db->execute("UPDATE coaching_sessions SET " . implode(', ', $updates) . " WHERE id = ?", $bind);
        Response::success(null, 'Session aktualisiert.');
    }

    public function adminSendMessage(string $id = ''): void
    {
        $this->sendMessage((int) $id, 'admin');
    }

    public function adminEndSession(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) $id;

        $session = $this->db->queryOne("SELECT id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND coach_id = ?", [$sessionId, $webapp->id, $user->sub]);
        if (!$session) { Response::error('Session nicht gefunden.', 404); return; }

        $this->db->execute("UPDATE coaching_sessions SET status = 'completed', ended_at = NOW() WHERE id = ?", [$sessionId]);
        $this->db->insert("INSERT INTO coaching_messages (session_id, sender_id, content, message_type, created_at) VALUES (?, ?, 'Session beendet', 'system', NOW())", [$sessionId, $user->sub]);
        Response::success(null, 'Session beendet.');
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: Sessions
    // ═══════════════════════════════════════════════════════════

    public function memberSessions(array $params = []): void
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
            'id' => $s->id, 'title' => $s->title, 'status' => $s->status, 'unread' => (int) ($s->unread ?? 0),
            'coach' => ['id' => $s->coach_id, 'name' => $s->coach_name ?? '', 'avatar' => $s->coach_avatar ?? null],
            'started_at' => $s->started_at ?? null, 'ended_at' => $s->ended_at ?? null,
            'created_at' => $s->created_at, 'updated_at' => $s->updated_at,
        ], $sessions);

        Response::success(['sessions' => $items]);
    }

    public function memberShowSession(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebApp($user);
        $sessionId = (int) $id;

        $session = $this->db->queryOne(
            "SELECT cs.*, u.name as coach_name, u.email as coach_email, u.avatar_url as coach_avatar
             FROM coaching_sessions cs JOIN users u ON u.id = cs.coach_id
             WHERE cs.id = ? AND cs.webapp_id = ? AND cs.member_id = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); return; }

        $messages = $this->getMessages($sessionId);
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);

        Response::success([
            'session' => [
                'id' => $session->id, 'title' => $session->title, 'status' => $session->status, 'notes' => null,
                'coach' => ['id' => $session->coach_id, 'name' => $session->coach_name ?? '', 'avatar' => $session->coach_avatar ?? null],
                'started_at' => $session->started_at ?? null, 'ended_at' => $session->ended_at ?? null,
            ],
            'messages' => $messages,
        ]);
    }

    public function memberSendMessage(string $id = ''): void
    {
        $this->sendMessage((int) $id, 'member');
    }

    public function memberMarkRead(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $sessionId = (int) $id;
        $this->db->execute("UPDATE coaching_messages SET is_read = 1 WHERE session_id = ? AND sender_id != ? AND is_read = 0", [$sessionId, $user->sub]);
        Response::success(null, 'Gelesen.');
    }

    // ═══════════════════════════════════════════════════════════
    // SHARED: Nachricht senden + KI-Auto-Reply
    // ═══════════════════════════════════════════════════════════

    private function sendMessage(int $sessionId, string $role): void
    {
        $user   = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input  = $this->getJsonInput();

        $checkField = ($role === 'admin') ? 'coach_id' : 'member_id';
        $session = $this->db->queryOne(
            "SELECT id, status, coach_id, member_id, webapp_id FROM coaching_sessions WHERE id = ? AND webapp_id = ? AND {$checkField} = ?",
            [$sessionId, $webapp->id, $user->sub]
        );
        if (!$session) { Response::error('Session nicht gefunden.', 404); return; }
        if (in_array($session->status, ['completed', 'cancelled'])) { Response::error('Session ist bereits beendet.', 422); return; }

        $content     = trim($input['content'] ?? '');
        $messageType = $input['message_type'] ?? 'text';
        $mediaUrl    = $input['media_url'] ?? null;

        if (!in_array($messageType, ['text', 'image', 'voice', 'file'])) $messageType = 'text';
        if (empty($content) && empty($mediaUrl)) { Response::error('Nachricht oder Medium erforderlich.', 422); return; }
        if (mb_strlen($content) > self::MAX_MSG_LENGTH) { Response::error('Nachricht zu lang.', 422); return; }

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

        // KI-Auto-Reply (nur Member, nur Text, crash-safe)
        if ($role === 'member' && $messageType === 'text' && !empty($content)) {
            try {
                $aiService = new \Glulando\Services\CoachingAiService();
                $agentConfig = $aiService->getAgentConfig((int) $session->webapp_id);
                if ($agentConfig) {
                    $aiResult = $aiService->generateReply($sessionId, (int) $session->webapp_id, (int) $session->coach_id, $content, $agentConfig);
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
                error_log("Coaching AI error: " . $e->getMessage());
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

        $where = "cm.session_id = ?";
        $bind  = [$sessionId];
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
            'id' => $m->id, 'content' => $m->content ?? '', 'message_type' => $m->message_type ?? 'text',
            'media_url' => $m->media_url ?? null, 'is_mine' => ((int) ($m->sender_id ?? 0)) === $currentUserId,
            'is_read' => (bool) ($m->is_read ?? false), 'is_ai' => (bool) ($m->is_ai_generated ?? false),
            'sender' => ['id' => $m->sender_id ?? 0, 'name' => $m->sender_name ?? '', 'avatar' => $m->sender_avatar ?? null, 'role' => $m->sender_role ?? ''],
            'created_at' => $m->created_at ?? null,
        ];
    }

    private function formatSession(object $s): array
    {
        return [
            'id' => $s->id, 'title' => $s->title ?? '', 'status' => $s->status ?? '', 'notes' => $s->notes ?? null,
            'member' => ['id' => $s->member_id ?? 0, 'name' => $s->member_name ?? '', 'email' => $s->member_email ?? '', 'avatar' => $s->member_avatar ?? null],
            'started_at' => $s->started_at ?? null, 'ended_at' => $s->ended_at ?? null,
            'created_at' => $s->created_at ?? null, 'updated_at' => $s->updated_at ?? null,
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

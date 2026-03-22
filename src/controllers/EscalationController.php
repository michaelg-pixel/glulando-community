<?php
/**
 * glulando.de — Escalation Controller v1.0
 * Admin-API fuer KI-zu-Mensch Eskalationen.
 * Zeigt offene Eskalationen, erlaubt direktes Antworten im Chat.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AgentEscalationService;

class EscalationController
{
    private Database $db;
    private AgentEscalationService $escalation;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->escalation = new AgentEscalationService();
    }

    /** GET /api/v1/admin/escalations — Alle offenen Eskalationen */
    public function index(array $params = []): void
    {
        [$user, $wid] = $this->authAdmin();
        $escalations = $this->escalation->getOpen($wid);

        // Messages JSON decodieren
        foreach ($escalations as &$e) {
            $e->last_messages = json_decode($e->last_messages, true) ?? [];
            $e->time_ago = $this->timeAgo($e->created_at);
        }

        Response::success(['escalations' => $escalations]);
    }

    /** GET /api/v1/admin/escalations/{id} — Detail + Chat */
    public function detail(array $params = []): void
    {
        [$user, $wid] = $this->authAdmin();
        $id = (int) ($params['id'] ?? 0);
        if (!$id) Response::error('ID erforderlich.', 422);

        $esc = $this->escalation->getDetail($id, $wid);
        if (!$esc) Response::error('Nicht gefunden.', 404);

        $esc->last_messages = json_decode($esc->last_messages, true) ?? [];

        // Voller Chat-Verlauf der Session
        $chat = $this->db->query(
            "SELECT cm.content, cm.is_ai_generated, cm.sentiment, cm.created_at,
                    u.name as sender_name
             FROM coaching_messages cm
             JOIN users u ON u.id = cm.sender_id
             WHERE cm.session_id = ? ORDER BY cm.created_at ASC LIMIT 50",
            [$esc->session_id]
        );

        // Member-Infos
        $member = $this->db->queryOne(
            "SELECT name, email, avatar_url, last_login_at FROM users WHERE id = ?",
            [$esc->user_id]
        );

        Response::success([
            'escalation' => $esc,
            'chat'       => $chat,
            'member'     => $member,
        ]);
    }

    /** POST /api/v1/admin/escalations/{id}/respond — Admin antwortet */
    public function respond(array $params = []): void
    {
        [$user, $wid] = $this->authAdmin();
        $id = (int) ($params['id'] ?? 0);
        $input = $this->json();
        $message = trim($input['message'] ?? '');

        if (!$id) Response::error('ID erforderlich.', 422);
        if (!$message) Response::error('Nachricht erforderlich.', 422);

        $esc = $this->escalation->getDetail($id, $wid);
        if (!$esc) Response::error('Nicht gefunden.', 404);

        $this->escalation->respond($id, $wid, $user->sub, $message, $esc->session_id);

        // Push an Member
        try {
            $push = new \Glulando\Services\PushService();
            $push->send($esc->user_id, $wid, 'Dein Coach hat geantwortet!', $message, '/coaching');
        } catch (\Throwable $e) {
            // Push ist optional
        }

        Response::success(null, 'Antwort gesendet.');
    }

    /** PATCH /api/v1/admin/escalations/{id}/status — Status aendern */
    public function updateStatus(array $params = []): void
    {
        [$user, $wid] = $this->authAdmin();
        $id = (int) ($params['id'] ?? 0);
        $input = $this->json();
        $status = $input['status'] ?? '';

        $allowed = ['in_progress', 'resolved', 'dismissed'];
        if (!in_array($status, $allowed)) Response::error('Ungueltiger Status.', 422);

        $this->escalation->updateStatus($id, $wid, $status);
        Response::success(null, 'Status aktualisiert.');
    }

    /** GET /api/v1/admin/escalations/stats — Uebersicht */
    public function stats(array $params = []): void
    {
        [$user, $wid] = $this->authAdmin();

        $open = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_escalations WHERE webapp_id = ? AND status IN ('pending','notified')", [$wid]
        );
        $inProgress = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_escalations WHERE webapp_id = ? AND status = 'in_progress'", [$wid]
        );
        $resolved30d = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM agent_escalations WHERE webapp_id = ? AND status = 'resolved' AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]
        );
        $avgResponse = $this->db->queryOne(
            "SELECT AVG(TIMESTAMPDIFF(MINUTE, admin_notified_at, admin_responded_at)) as avg_min
             FROM agent_escalations WHERE webapp_id = ? AND admin_responded_at IS NOT NULL AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]
        );

        Response::success([
            'open'              => (int) $open->cnt,
            'in_progress'       => (int) $inProgress->cnt,
            'resolved_30d'      => (int) $resolved30d->cnt,
            'avg_response_min'  => round((float) ($avgResponse->avg_min ?? 0), 1),
        ]);
    }

    // ── Helpers ──

    private function authAdmin(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); exit; }

        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) {
            $webapp = $this->db->queryOne(
                "SELECT w.id FROM webapps w WHERE w.user_id = ? AND w.status = 'active' LIMIT 1",
                [$user->sub]
            );
            $wid = $webapp->id ?? null;
        }
        if (!$wid) { Response::error('Keine WebApp.', 404); exit; }

        // Admin-Check
        $role = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!$role || !in_array($role->role, ['admin', 'superadmin'])) {
            Response::error('Nur fuer Admins.', 403);
            exit;
        }

        return [$user, (int) $wid];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function timeAgo(string $datetime): string
    {
        $diff = time() - strtotime($datetime);
        if ($diff < 60) return 'gerade eben';
        if ($diff < 3600) return (int) ($diff / 60) . ' Min';
        if ($diff < 86400) return (int) ($diff / 3600) . ' Std';
        return (int) ($diff / 86400) . ' Tage';
    }
}

<?php
/**
 * glulando.de — Platform Support Controller v1.0
 *
 * Admin-Käufer (Tenant-Admin) kann ein Ticket an SuperAdmin Michael öffnen.
 * Tickets werden auf webapp_id=1 (Plattform-Tenant) angelegt → SupportService
 * erkennt isPlatformSupport() und nutzt GlulandoKnowledgeBase als System-Prompt.
 * KI antwortet delayed via support-ai-cron (~20 Min, fühlt sich menschlich an).
 * Bei Eskalation: Push + Email an SuperAdmin (siehe SupportService::escalateTicket).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PlatformSupportController
{
    private const PLATFORM_WEBAPP_ID = 1;
    private const AI_DELAY_MIN = 18;
    private const AI_DELAY_MAX = 24;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Admin erstellt Plattform-Ticket */
    public function createTicket(array $params = []): void
    {
        $userId = (int) ($GLOBALS['user_id'] ?? 0);
        if ($userId <= 0) { Response::error('Nicht authentifiziert.', 401); return; }
        if (!$this->ensureAdmin($userId)) { Response::error('Nur Admins.', 403); return; }

        $data    = json_decode(file_get_contents('php://input'), true) ?: [];
        $subject = trim($data['subject'] ?? '');
        $message = trim($data['message'] ?? '');
        $category = $data['category'] ?? 'general';

        if (empty($message)) { Response::error('Nachricht erforderlich.', 422); return; }

        $valid = ['technical','billing','content','account','general'];
        if (!in_array($category, $valid)) $category = 'general';

        if (empty($subject)) {
            $subject = mb_substr($message, 0, 80) . (mb_strlen($message) > 80 ? '...' : '');
        }
        $subject = $this->prefixWithTenant($userId, $subject);

        $this->db->query(
            "INSERT INTO support_tickets
               (webapp_id, user_id, subject, category, status, priority,
                assigned_to, message_count, last_message_at, is_read_by_admin)
             VALUES (?, ?, ?, ?, 'open', 'normal', 'ai', 1, NOW(), FALSE)",
            [self::PLATFORM_WEBAPP_ID, $userId, $subject, $category]
        );
        $ticketId = $this->db->lastInsertId();

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type)
             VALUES (?, 'user', ?, ?, 'text')",
            [$ticketId, $userId, $message]
        );

        $delay = random_int(self::AI_DELAY_MIN, self::AI_DELAY_MAX);
        $this->db->query(
            "UPDATE support_tickets SET ai_response_due_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?",
            [$delay, $ticketId]
        );

        Response::success([
            'ticket_id' => (int) $ticketId,
            'message'   => "Ticket erstellt. Wir melden uns in K\u{FC}rze bei dir.",
        ], 201);
    }

    /** Admin sieht eigene Plattform-Tickets */
    public function myTickets(array $params = []): void
    {
        $userId = (int) ($GLOBALS['user_id'] ?? 0);
        if (!$this->ensureAdmin($userId)) { Response::error('Nur Admins.', 403); return; }

        $tickets = $this->db->query(
            "SELECT id, subject, category, status, priority, assigned_to,
                    message_count, is_read_by_user, created_at, updated_at, last_message_at
             FROM support_tickets
             WHERE webapp_id = ? AND user_id = ?
             ORDER BY last_message_at DESC
             LIMIT 100",
            [self::PLATFORM_WEBAPP_ID, $userId]
        );
        Response::success(['tickets' => $tickets]);
    }

    /** Admin öffnet Detail eines eigenen Plattform-Tickets */
    public function showTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = (int) ($GLOBALS['user_id'] ?? 0);
        if (!$this->ensureAdmin($userId)) { Response::error('Nur Admins.', 403); return; }

        $ticket = $this->db->query(
            "SELECT * FROM support_tickets
             WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$id, $userId, self::PLATFORM_WEBAPP_ID]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $messages = $this->db->query(
            "SELECT id, sender_type, message, media_type, created_at
             FROM support_messages
             WHERE ticket_id = ? AND is_internal = FALSE
             ORDER BY created_at ASC",
            [$id]
        );
        $this->db->query("UPDATE support_tickets SET is_read_by_user = TRUE WHERE id = ?", [$id]);

        Response::success(['ticket' => $ticket[0], 'messages' => $messages]);
    }

    /** Admin antwortet auf eigenes Plattform-Ticket */
    public function sendMessage(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = (int) ($GLOBALS['user_id'] ?? 0);
        if (!$this->ensureAdmin($userId)) { Response::error('Nur Admins.', 403); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $message = trim($data['message'] ?? '');
        if (empty($message)) { Response::error('Nachricht erforderlich.', 422); return; }

        $ticket = $this->db->query(
            "SELECT * FROM support_tickets
             WHERE id = ? AND user_id = ? AND webapp_id = ? AND status NOT IN ('closed')",
            [$id, $userId, self::PLATFORM_WEBAPP_ID]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden oder geschlossen.', 404); return; }

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type)
             VALUES (?, 'user', ?, ?, 'text')",
            [$id, $userId, $message]
        );

        $newCount = ((int)($ticket[0]->message_count ?? 0)) + 1;

        if ($ticket[0]->assigned_to === 'ai') {
            $delay = random_int(self::AI_DELAY_MIN, self::AI_DELAY_MAX);
            $this->db->query(
                "UPDATE support_tickets SET
                    message_count = ?, last_message_at = NOW(), is_read_by_admin = FALSE,
                    ai_response_due_at = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                    status = CASE WHEN status = 'resolved' THEN 'open' ELSE status END
                 WHERE id = ?",
                [$newCount, $delay, $id]
            );
        } else {
            $this->db->query(
                "UPDATE support_tickets SET message_count = ?, last_message_at = NOW(), is_read_by_admin = FALSE,
                    status = CASE WHEN status = 'resolved' THEN 'open' ELSE status END
                 WHERE id = ?",
                [$newCount, $id]
            );
        }
        Response::success(['message' => 'Nachricht gesendet.']);
    }

    /** Admin schließt eigenes Plattform-Ticket */
    public function closeTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = (int) ($GLOBALS['user_id'] ?? 0);
        if (!$this->ensureAdmin($userId)) { Response::error('Nur Admins.', 403); return; }

        $ticket = $this->db->query(
            "SELECT id FROM support_tickets WHERE id = ? AND user_id = ? AND webapp_id = ?",
            [$id, $userId, self::PLATFORM_WEBAPP_ID]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $this->db->query("UPDATE support_tickets SET status = 'closed', closed_at = NOW() WHERE id = ?", [$id]);
        Response::success(['message' => 'Ticket geschlossen.']);
    }

    // ─── helpers ──────────────────────────────────────────

    private function ensureAdmin(int $userId): bool
    {
        if ($userId <= 0) return false;
        $row = $this->db->queryOne(
            "SELECT role FROM users WHERE id = ?", [$userId]
        );
        $role = $row->role ?? '';
        return in_array($role, ['admin','superadmin'], true);
    }

    private function prefixWithTenant(int $userId, string $subject): string
    {
        try {
            $row = $this->db->queryOne(
                "SELECT t.name FROM users u
                 LEFT JOIN tenants t ON t.id = u.tenant_id
                 WHERE u.id = ? LIMIT 1",
                [$userId]
            );
            $name = trim((string)($row->name ?? ''));
            if ($name !== '') return "[{$name}] {$subject}";
        } catch (\Throwable $e) {}
        return $subject;
    }
}

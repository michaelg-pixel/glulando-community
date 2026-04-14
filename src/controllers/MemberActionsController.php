<?php
/**
 * glulando.de - Member Actions Controller v1.1
 * v1.1: + updateGamification (Admin kann Badges vergeben)
 * v1.0: Credits anpassen, Passwort reset, Notizen, Quick-Mail
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberActionsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getMember(int $id): ?object
    {
        return $this->db->queryOne(
            "SELECT id, email, name, first_name, last_name, access_level, status
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')",
            [$id, $GLOBALS['tenant_id']]
        );
    }

    public function adjustCredits(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $body = json_decode(file_get_contents('php://input'), true);
        $amount = (int)($body['amount'] ?? 0);
        $reason = trim($body['reason'] ?? '');
        $wid = $GLOBALS['webapp_id'];

        if ($amount === 0) { Response::error('Betrag darf nicht 0 sein.'); return; }
        if (!$reason) { Response::error('Grund erforderlich.'); return; }

        $member = $this->getMember($id);
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $this->db->execute(
            "INSERT IGNORE INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, 0, 0, 0)",
            [$id, $wid]
        );

        if ($amount > 0) {
            $this->db->execute(
                "UPDATE user_credits SET balance = balance + ?, total_purchased = total_purchased + ? WHERE user_id = ? AND webapp_id = ?",
                [$amount, $amount, $id, $wid]
            );
        } else {
            $this->db->execute(
                "UPDATE user_credits SET balance = GREATEST(0, balance + ?), total_used = total_used + ? WHERE user_id = ? AND webapp_id = ?",
                [$amount, abs($amount), $id, $wid]
            );
        }

        $bal = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?", [$id, $wid]);

        $this->db->execute(
            "INSERT INTO credit_transactions (webapp_id, user_id, type, amount, description, balance_after) VALUES (?, ?, 'admin_adjustment', ?, ?, ?)",
            [$wid, $id, $amount, 'Admin: ' . $reason, (int)($bal->balance ?? 0)]
        );

        Response::success(['new_balance' => (int)($bal->balance ?? 0)]);
    }

    public function resetPassword(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $member = $this->getMember($id);
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $tempPw = substr(str_shuffle('abcdefghkmnpqrstuvwxyz23456789'), 0, 10);
        $hash = password_hash($tempPw, PASSWORD_BCRYPT);

        $this->db->execute("UPDATE users SET password = ? WHERE id = ?", [$hash, $id]);

        $sent = false;
        try {
            $mailer = new \Glulando\Services\MailService();
            $mailer->send($member->email, 'Dein neues Passwort', "Hallo " . ($member->first_name ?: $member->name) . ",\n\nDein neues Passwort: $tempPw\n\nBitte aendere es nach dem Login.\n\nViele Gruesse");
            $sent = true;
        } catch (\Throwable $e) {}

        Response::success(['temp_password' => $tempPw, 'email_sent' => $sent, 'email' => $member->email]);
    }

    public function getNotes(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $this->ensureNotesTable();
        $notes = $this->db->query(
            "SELECT id, note, created_by_name, created_at FROM member_notes WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 50",
            [$id, $wid]
        );
        Response::success(['notes' => $notes]);
    }

    public function addNote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $body = json_decode(file_get_contents('php://input'), true);
        $note = trim($body['note'] ?? '');
        $wid = $GLOBALS['webapp_id'];

        if (!$note) { Response::error('Notiz darf nicht leer sein.'); return; }
        if (!$this->getMember($id)) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $this->ensureNotesTable();
        $admin = $GLOBALS['current_user'] ?? null;
        $adminName = $admin->first_name ?? $admin->name ?? 'Admin';

        $this->db->execute(
            "INSERT INTO member_notes (user_id, webapp_id, note, created_by, created_by_name) VALUES (?, ?, ?, ?, ?)",
            [$id, $wid, $note, $admin->id ?? 0, $adminName]
        );
        Response::success(['saved' => true]);
    }

    public function deleteNote(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $noteId = (int)($params['noteId'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $this->ensureNotesTable();
        $this->db->execute("DELETE FROM member_notes WHERE id = ? AND user_id = ? AND webapp_id = ?", [$noteId, $id, $wid]);
        Response::success(['deleted' => true]);
    }

    public function sendMail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $body = json_decode(file_get_contents('php://input'), true);
        $subject = trim($body['subject'] ?? '');
        $message = trim($body['message'] ?? '');

        if (!$subject || !$message) { Response::error('Betreff und Nachricht erforderlich.'); return; }

        $member = $this->getMember($id);
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        try {
            $mailer = new \Glulando\Services\MailService();
            $mailer->send($member->email, $subject, $message);
            Response::success(['sent' => true, 'email' => $member->email]);
        } catch (\Throwable $e) {
            Response::error('E-Mail konnte nicht gesendet werden: ' . $e->getMessage());
        }
    }

    /**
     * PATCH /admin/members/{id}/gamification
     * Body: { badges_earned: JSON string }
     */
    public function updateGamification(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $body = json_decode(file_get_contents('php://input'), true);

        if (!$this->getMember($id)) { Response::error('Mitglied nicht gefunden.', 404); return; }

        // Ensure row exists
        $exists = $this->db->queryOne(
            "SELECT user_id FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$exists) {
            $this->db->execute(
                "INSERT INTO user_gamification (user_id, webapp_id, xp_total, level, level_name, badges_earned) VALUES (?, ?, 0, 1, 'Einsteiger', '[]')",
                [$id, $wid]
            );
        }

        $fields = []; $vals = [];
        if (isset($body['badges_earned'])) {
            $fields[] = "badges_earned = ?";
            $vals[] = is_string($body['badges_earned']) ? $body['badges_earned'] : json_encode($body['badges_earned']);
        }
        if (isset($body['xp_total'])) { $fields[] = "xp_total = ?"; $vals[] = (int)$body['xp_total']; }
        if (isset($body['level'])) { $fields[] = "level = ?"; $vals[] = (int)$body['level']; }
        if (isset($body['level_name'])) { $fields[] = "level_name = ?"; $vals[] = $body['level_name']; }

        if (empty($fields)) { Response::error('Keine Daten.', 422); return; }

        $vals[] = $id; $vals[] = $wid;
        $this->db->execute(
            "UPDATE user_gamification SET " . implode(', ', $fields) . " WHERE user_id = ? AND webapp_id = ?",
            $vals
        );
        Response::success(['updated' => true]);
    }

    private function ensureNotesTable(): void
    {
        static $checked = false;
        if ($checked) return;
        $checked = true;
        $exists = $this->db->queryOne(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'member_notes'"
        );
        if ($exists) return;
        $this->db->execute("
            CREATE TABLE member_notes (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                user_id BIGINT NOT NULL,
                webapp_id BIGINT NOT NULL,
                note TEXT NOT NULL,
                created_by BIGINT DEFAULT 0,
                created_by_name VARCHAR(100) DEFAULT 'Admin',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user_webapp (user_id, webapp_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
}

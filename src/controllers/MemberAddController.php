<?php
/**
 * glulando — Member Add Enhanced Controller v1.0
 * Erweiterte addMemberInfo (mit Communities) + addMember (mit Membership + Push)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;
use Glulando\Services\AutoresponderService;

class MemberAddController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/members/add-info
     * Gibt Communities-Liste + Default-Credits zurueck
     */
    public function addMemberInfo(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $role = $GLOBALS['auth_user']->role ?? '';
        $userId = $GLOBALS['auth_user']->sub ?? 0;

        $webapp = $this->db->queryOne(
            "SELECT subdomain, free_credits_on_signup FROM webapps WHERE id = ?",
            [$webappId]
        );

        // Communities laden
        if ($role === 'superadmin') {
            $communities = $this->db->query(
                "SELECT id, name, emoji, subdomain FROM webapps WHERE status = 'active' ORDER BY id ASC"
            );
        } else {
            $communities = $this->db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain
                 FROM webapps w
                 JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
                 WHERE ucm.user_id = ? AND ucm.role = 'moderator' AND w.status = 'active'
                 ORDER BY w.id ASC",
                [$userId]
            );
        }

        Response::success([
            'subdomain' => $webapp->subdomain ?? '',
            'default_credits' => (int) ($webapp->free_credits_on_signup ?? 10),
            'communities' => $communities ?: [],
        ]);
    }

    /**
     * POST /api/v1/admin/members
     * Mitglied anlegen mit Community-Membership + Push-Notification
     */
    public function addMember(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $email = trim($data['email'] ?? '');
        $firstName = trim($data['first_name'] ?? '');
        $lastName = trim($data['last_name'] ?? '');
        $level = $data['access_level'] ?? 'free';
        $name = trim($firstName . ' ' . $lastName);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $targetWebappId = (int) ($data['target_webapp_id'] ?? 0);

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Gueltige Email-Adresse erforderlich.', 422);
            return;
        }
        if (empty($firstName)) {
            Response::error('Vorname erforderlich.', 422);
            return;
        }

        // Target Community bestimmen
        if ($targetWebappId) {
            $targetWa = $this->db->queryOne(
                "SELECT id, tenant_id, subdomain, free_credits_on_signup FROM webapps WHERE id = ? AND status = 'active'",
                [$targetWebappId]
            );
            if ($targetWa) {
                $tenantId = (int) $targetWa->tenant_id;
                $webappId = (int) $targetWa->id;
            }
        }

        $existing = $this->db->queryOne(
            "SELECT id FROM users WHERE email = ? AND tenant_id = ?",
            [$email, $tenantId]
        );
        if ($existing) {
            Response::error('Diese Email ist bereits registriert.', 409);
            return;
        }

        $tempPassword = bin2hex(random_bytes(8));
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, email_verified_at, tos_accepted_at, registration_ip, active_webapp_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'member', ?, 'active', NOW(), NOW(), ?, ?, NOW())",
            [$tenantId, $email, password_hash($tempPassword, PASSWORD_BCRYPT), $name, $firstName, $lastName, $level, $ip, $webappId]
        );

        if (!$userId) {
            Response::error('Fehler beim Anlegen.', 500);
            return;
        }

        // Community-Membership anlegen
        $this->db->insert(
            "INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())",
            [$userId, $webappId]
        );
        $this->db->execute(
            "UPDATE webapps SET members_count = members_count + 1 WHERE id = ?",
            [$webappId]
        );

        // Credits vergeben
        $webapp = $this->db->queryOne("SELECT free_credits_on_signup, subdomain FROM webapps WHERE id = ?", [$webappId]);
        $defaultCredits = (int) ($webapp->free_credits_on_signup ?? 10);
        $initialCredits = isset($data['initial_credits']) ? max(0, (int) $data['initial_credits']) : $defaultCredits;

        if ($initialCredits > 0) {
            $this->db->execute(
                "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, ?, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + ?",
                [$userId, $webappId, $initialCredits, $initialCredits]
            );
            $this->db->execute(
                "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, created_at) VALUES (?, ?, ?, 'bonus', 'Start-Credits bei Registrierung', NOW())",
                [$userId, $webappId, $initialCredits]
            );
        }

        // Push-Notification in DB anlegen (wird beim naechsten Besuch angezeigt)
        $this->db->execute(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'welcome', ?, ?, '/community', 0, NOW())",
            [$userId, $webappId, 'Willkommen!', "Du wurdest zur Community eingeladen. Dein Passwort: {$tempPassword}"]
        );

        // E-Mail trotzdem senden (Fallback mit Zugangsdaten)
        $loginUrl = 'https://' . ($webapp->subdomain ? $webapp->subdomain . '.glulando.de' : 'glulando.de') . '/login';
        try {
            $mailService = new MailService();
            $mailService->sendByType('member_credentials', $email, $firstName ?: $name, [
                'temp_password' => $tempPassword,
                'login_url' => $loginUrl,
            ], $webappId);
        } catch (\Exception $e) {
            error_log("Member credentials email failed: " . $e->getMessage());
        }

        try { (new AutoresponderService())->subscribe($webappId, $email, $firstName ?: $name); } catch (\Exception $e) {}

        Response::success([
            'member_id' => $userId,
            'temp_password' => $tempPassword,
            'credits_granted' => $initialCredits,
            'webapp_id' => $webappId,
            'message' => 'Mitglied hinzugefuegt.',
        ], 201);
    }
}

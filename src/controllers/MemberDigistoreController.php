<?php
/**
 * glulando.de — Member Digistore24 Webhook Controller v2.0
 * v2.0: + Credit-Paket-Kauf via DS24 (Credits automatisch gutschreiben)
 *
 * Handelt B2C-Kaeufe: Member kauft Kurs/Produkt/Credits eines Admins via Digistore24.
 * POST /api/v1/webhooks/digistore24/member
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\MailService;

class MemberDigistoreController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function memberWebhook(array $params = []): void
    {
        $data = $_POST;
        $webappId = $GLOBALS['webapp_id'] ?? 0;

        if (!$webappId) {
            error_log('[MemberDS24] Kein webapp_id');
            Response::error('Tenant nicht erkannt.', 400);
            return;
        }

        if (!$this->verifyIpn($data, $webappId)) {
            error_log("[MemberDS24] Ungueltige IPN-Signatur fuer webapp {$webappId}");
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $event = $data['event'] ?? '';
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';

        error_log("[MemberDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Webapp: {$webappId}");

        // Duplikat-Check
        if ($orderId) {
            $dup = $this->db->queryOne(
                "SELECT id FROM audit_log WHERE action = 'member_ds24_ipn' AND entity_id = ? AND old_value = ?",
                [$webappId, $orderId]
            );
            if ($dup) { Response::success(['message' => 'Already processed']); return; }
        }

        match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($data, $webappId),
            'refund' => $this->handleRefund($data, $webappId),
            default => error_log("[MemberDS24] Unbehandelter Event: {$event}"),
        };

        // Audit
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address) VALUES (0, 'member_ds24_ipn', 'order', ?, ?, ?, ?)",
            [$webappId, $orderId, json_encode(['event'=>$event,'product_id'=>$productId,'email'=>$email]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        Response::success(['message' => 'OK']);
    }

    private function handlePayment(array $data, int $webappId): void
    {
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        $firstName = $data['address_first_name'] ?? '';
        $lastName = $data['address_last_name'] ?? '';
        $orderId = $data['order_id'] ?? '';

        if (empty($email) || empty($productId)) return;

        // === CREDIT-PAKET PRUEFEN (Prio 1) ===
        $creditPkg = $this->db->queryOne(
            "SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1",
            [$productId, $webappId]
        );

        if ($creditPkg) {
            $this->handleCreditPurchase($creditPkg, $email, $webappId, $orderId, $firstName, $lastName);
            return;
        }

        // === KURS-ZUGANG (bestehende Logik) ===
        $course = $this->db->queryOne(
            "SELECT id, title, access_level FROM courses WHERE webapp_id = ? AND digistore_product_id = ? AND status = 'published'",
            [$webappId, $productId]
        );

        $mapping = null;
        if (!$course) {
            $mapping = $this->db->queryOne(
                "SELECT * FROM digistore_product_mappings WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1",
                [$webappId, $productId]
            );
        }

        if (!$course && !$mapping) {
            error_log("[MemberDS24] Unbekanntes Produkt {$productId} fuer webapp {$webappId}");
            return;
        }

        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $tenantId = (int)$webapp->tenant_id;

        $user = $this->db->queryOne("SELECT * FROM users WHERE email = ? AND tenant_id = ?", [$email, $tenantId]);
        $tempPassword = null;
        $isNewUser = false;

        if (!$user) {
            $isNewUser = true;
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            $accessLevel = $course ? $course->access_level : ($mapping->access_level ?? 'member');
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', ?, 'active', 'api', NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, $accessLevel]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName, 'access_level' => $accessLevel];
        } else {
            $targetLevel = $course ? $course->access_level : ($mapping->access_level ?? 'member');
            $levelOrder = ['free' => 0, 'member' => 1, 'premium' => 2];
            if (($levelOrder[$targetLevel] ?? 1) > ($levelOrder[$user->access_level ?? 'free'] ?? 0)) {
                $this->db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$targetLevel, $user->id]);
            }
        }

        if ($course) {
            $this->db->execute(
                "INSERT IGNORE INTO product_user_purchases (webapp_id, user_id, product_id, source, purchased_at) VALUES (?, ?, ?, 'digistore24', NOW())",
                [$webappId, $user->id, $course->id]
            );
        }

        $this->sendAccessEmail($user, $webapp, $course, $tempPassword, $isNewUser);
        error_log("[MemberDS24] Zugang: User {$user->id}, Kurs " . ($course->id ?? 'mapping') . ", Webapp {$webappId}");
    }

    /**
     * Credit-Paket-Kauf via DS24 abwickeln
     */
    private function handleCreditPurchase(object $pkg, string $email, int $webappId, string $orderId, string $firstName, string $lastName): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;

        $user = $this->db->queryOne("SELECT id, name FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);

        if (!$user) {
            // Neuen User anlegen
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'api', NOW(), NOW())",
                [$webapp->tenant_id, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName]
            );

            // Zugangsdaten-Mail
            $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
            try {
                $mail = new MailService();
                $mail->send($email, "Dein Zugang zu {$webapp->name}", "Hallo {$fullName},\n\nwillkommen! Dein Zugang + {$pkg->credits} Credits wurden freigeschaltet.\n\nLogin: https://{$host}/login\nE-Mail: {$email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$webapp->name}");
            } catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
        } else {
            $userId = $user->id;
        }

        // Credits gutschreiben
        $credits = new CreditService();
        $credits->add($userId, $webappId, (int) $pkg->credits, 'purchase',
            "Digistore24: {$pkg->credits} Credits ({$pkg->name}, Order: {$orderId})"
        );

        error_log("[MemberDS24] Credits: +{$pkg->credits} fuer User {$userId}, Webapp {$webappId}, Order {$orderId}");
    }

    private function handleRefund(array $data, int $webappId): void
    {
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        if (empty($email)) return;

        // Credit-Paket Refund: Credits abziehen
        $creditPkg = $this->db->queryOne(
            "SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1",
            [$productId, $webappId]
        );

        $webapp = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $user = $this->db->queryOne("SELECT id FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);
        if (!$user) return;

        if ($creditPkg) {
            $credits = new CreditService();
            $credits->deduct($user->id, $webappId, (int) $creditPkg->credits, 'refund',
                "Digistore24 Refund: -{$creditPkg->credits} Credits ({$creditPkg->name})"
            );
            error_log("[MemberDS24] Refund Credits: -{$creditPkg->credits} User {$user->id}");
            return;
        }

        // Kurs-Refund (bestehende Logik)
        $course = $this->db->queryOne("SELECT id FROM courses WHERE webapp_id = ? AND digistore_product_id = ?", [$webappId, $productId]);
        if ($course) {
            $this->db->execute("DELETE FROM product_user_purchases WHERE webapp_id = ? AND user_id = ? AND product_id = ?", [$webappId, $user->id, $course->id]);
        }
        $remaining = $this->db->queryOne("SELECT COUNT(*) as cnt FROM product_user_purchases WHERE webapp_id = ? AND user_id = ?", [$webappId, $user->id]);
        if (((int)($remaining->cnt ?? 0)) === 0) {
            $this->db->execute("UPDATE users SET access_level = 'free' WHERE id = ?", [$user->id]);
        }
        error_log("[MemberDS24] Refund: User {$user->id}, Product {$productId}");
    }

    private function sendAccessEmail(object $user, object $webapp, ?object $course, ?string $tempPassword, bool $isNew): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $loginUrl = "https://{$host}/login";
        $courseName = $course->title ?? ($webapp->name ?? 'Mitgliederbereich');

        if ($isNew && $tempPassword) {
            $subject = "Dein Zugang zu: {$courseName}";
            $body = "Hallo {$user->name},\n\nwillkommen! Dein Zugang wurde freigeschaltet.\n\nLogin-URL: {$loginUrl}\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$webapp->name}";
        } else {
            $subject = "Neuer Kurs freigeschaltet: {$courseName}";
            $body = "Hallo {$user->name},\n\ndein Zugang zum Kurs \"{$courseName}\" wurde freigeschaltet!\n\nLogin: {$loginUrl}\n\n{$webapp->name}";
        }

        try { (new MailService())->send($user->email, $subject, $body); }
        catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
    }

    private function verifyIpn(array $data, int $webappId): bool
    {
        $ipnPassword = '';
        try {
            $row = $this->db->queryOne("SELECT api_value FROM webapp_api_integrations WHERE webapp_id = ? AND slug = 'digistore24_ipn'", [$webappId]);
            if ($row && !empty($row->api_value)) {
                $ipnPassword = \Glulando\Services\EncryptionService::decrypt($row->api_value);
            }
        } catch (\Throwable $e) {}
        if (empty($ipnPassword)) $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';
        if (empty($ipnPassword)) return true;

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);
        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }

    private function generatePassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $pw = '';
        for ($i = 0; $i < 10; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)];
        return $pw;
    }
}

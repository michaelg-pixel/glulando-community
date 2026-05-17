<?php
/**
 * glulando.de - PlatformCourseService v1.1 (2026-05-17)
 *
 * v1.1: + Bugfix: MailService korrekt importiert (war fatal error)
 *       + Bugfix: hasAccess matched zusaetzlich via Email -> Cross-Tenant-Zugriff
 * v1.0: Initial
 *
 * Service-Klasse fuer Plattform-Kurse-Logik (globale Kurse).
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Services\MailService;

class PlatformCourseService
{
    private Database $db;
    private const MASTER_WEBAPP_ID = 1; // Haupt-Glulando-Webapp fuer User-Anlage

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function isPlatformCourseProduct(string $productId): bool
    {
        if (empty($productId)) return false;
        $row = $this->db->queryOne(
            "SELECT 1 AS x FROM platform_courses
             WHERE digistore_product_id = ? AND status = 'published' LIMIT 1",
            [$productId]
        );
        return !!$row;
    }

    public function findByProductId(string $productId): ?object
    {
        return $this->db->queryOne(
            "SELECT * FROM platform_courses
             WHERE digistore_product_id = ? LIMIT 1",
            [$productId]
        );
    }

    /**
     * Enrollment + User-Anlage nach DS24-IPN.
     * Falls User mit dieser Email schon existiert: Enrollment-Update.
     *
     * @return int|null enrollment_id
     */
    public function enrollFromIpn(
        string $email,
        string $productId,
        string $orderId,
        string $firstName = '',
        string $lastName  = ''
    ): ?int {
        $email = strtolower(trim($email));
        if (empty($email)) return null;

        $course = $this->findByProductId($productId);
        if (!$course) {
            error_log("[PlatformCourse] enrollFromIpn: Kurs nicht gefunden fuer Produkt {$productId}");
            return null;
        }

        // User-Lookup: Existiert er bereits irgendwo?
        $user = $this->db->queryOne(
            "SELECT id, tenant_id, name FROM users WHERE email = ? ORDER BY id ASC LIMIT 1",
            [$email]
        );
        $userId = $user ? (int)$user->id : null;
        $tempPassword = null;
        $masterWebapp = null;
        $isNewUser = false;

        // Wenn kein User: Anlage in Master-Webapp
        if (!$userId) {
            $masterWebapp = $this->db->queryOne(
                "SELECT id, tenant_id, subdomain, name FROM webapps WHERE id = ?",
                [self::MASTER_WEBAPP_ID]
            );
            if (!$masterWebapp) {
                error_log("[PlatformCourse] Master-Webapp ID " . self::MASTER_WEBAPP_ID . " nicht gefunden");
                return null;
            }
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Plattform-Kunde';

            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name,
                                    role, access_level, status, signup_source_type,
                                    signup_source_id, email_verified_at, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active',
                         'platform_course', ?, NOW(), NOW())",
                [
                    (int)$masterWebapp->tenant_id, $email,
                    password_hash($tempPassword, PASSWORD_ARGON2ID),
                    $fullName, $firstName, $lastName, $orderId
                ]
            );
            $isNewUser = true;
        }

        $billingType = $course->billing_type ?: 'one_time';
        $nextBilling = $this->calculateNextBilling($billingType);

        // Existing Enrollment fuer diesen Kurs+User?
        $existing = $this->db->queryOne(
            "SELECT id FROM platform_course_enrollments
             WHERE platform_course_id = ? AND (user_id = ? OR email = ?)
             ORDER BY id DESC LIMIT 1",
            [$course->id, $userId, $email]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE platform_course_enrollments
                 SET user_id = ?, status = 'active',
                     billing_type = ?, subscription_status = ?,
                     next_billing_at = ?, last_payment_at = NOW(),
                     order_id = ?, digistore_product_id = ?
                 WHERE id = ?",
                [
                    $userId, $billingType,
                    in_array($billingType, ['monthly','yearly'], true) ? 'active' : null,
                    $nextBilling, $orderId, $productId, $existing->id
                ]
            );
            $enrollmentId = (int)$existing->id;
        } else {
            $enrollmentId = $this->db->insert(
                "INSERT INTO platform_course_enrollments
                    (platform_course_id, user_id, email, webapp_id, source, status,
                     billing_type, subscription_status, next_billing_at, last_payment_at,
                     order_id, digistore_product_id)
                 VALUES (?, ?, ?, ?, 'digistore24', 'active', ?, ?, ?, NOW(), ?, ?)",
                [
                    $course->id, $userId, $email,
                    $masterWebapp ? (int)$masterWebapp->id : null,
                    $billingType,
                    in_array($billingType, ['monthly','yearly'], true) ? 'active' : null,
                    $nextBilling, $orderId, $productId
                ]
            );
        }

        // Welcome-Mail nur bei neuem User mit Passwort, oder Zugangs-Mail bei existing User
        try {
            $this->sendWelcomeMail($email, $firstName, $lastName, $course, $tempPassword, $isNewUser);
        } catch (\Throwable $e) {
            error_log("[PlatformCourse] Welcome-Mail-Fehler: " . $e->getMessage());
        }

        error_log("[PlatformCourse] Enrollment #{$enrollmentId}: User {$userId}, Kurs {$course->id} ({$course->title})");
        return $enrollmentId;
    }

    public function recordPayment(string $orderId, string $billingType): void
    {
        if (empty($orderId) || $billingType === 'one_time' || $billingType === 'lifetime') {
            $this->db->execute(
                "UPDATE platform_course_enrollments
                 SET last_payment_at = NOW(), billing_type = ?
                 WHERE order_id = ?",
                [$billingType, $orderId]
            );
            return;
        }
        $next = $this->calculateNextBilling($billingType);
        $this->db->execute(
            "UPDATE platform_course_enrollments
             SET subscription_status = 'active', status = 'active',
                 billing_type = ?, last_payment_at = NOW(), next_billing_at = ?
             WHERE order_id = ?",
            [$billingType, $next, $orderId]
        );
    }

    public function cancelSubscription(string $orderId): void
    {
        if (empty($orderId)) return;
        $this->db->execute(
            "UPDATE platform_course_enrollments
             SET subscription_status = 'cancelled', cancelled_at = NOW()
             WHERE order_id = ? AND subscription_status = 'active'",
            [$orderId]
        );
    }

    public function markPastDue(string $orderId): void
    {
        if (empty($orderId)) return;
        $this->db->execute(
            "UPDATE platform_course_enrollments
             SET subscription_status = 'past_due'
             WHERE order_id = ?",
            [$orderId]
        );
    }

    public function revoke(string $orderId): void
    {
        if (empty($orderId)) return;
        $this->db->execute(
            "UPDATE platform_course_enrollments
             SET status = 'revoked', subscription_status = 'expired'
             WHERE order_id = ?",
            [$orderId]
        );
    }

    public function expireOverdue(): int
    {
        $rows = $this->db->query(
            "SELECT id FROM platform_course_enrollments
             WHERE status = 'active'
               AND (
                 (subscription_status = 'cancelled' AND next_billing_at < NOW())
                 OR (subscription_status = 'past_due' AND last_payment_at < DATE_SUB(NOW(), INTERVAL 3 DAY))
               )"
        );
        $count = 0;
        foreach ($rows as $r) {
            $this->db->execute(
                "UPDATE platform_course_enrollments
                 SET status = 'revoked', subscription_status = 'expired'
                 WHERE id = ?",
                [$r->id]
            );
            $count++;
        }
        return $count;
    }

    /**
     * v1.1: Cross-Tenant-faehig.
     * Pruefung erfolgt zusaetzlich via Email - so dass User auch in anderen
     * Tenants auf den globalen Kurs zugreifen kann (gleicher Email-Account).
     */
    public function hasAccess(int $userId, int $courseId): bool
    {
        if ($userId <= 0 || $courseId <= 0) return false;

        // User-Email holen fuer Cross-Tenant-Lookup
        $u = $this->db->queryOne("SELECT email FROM users WHERE id = ? LIMIT 1", [$userId]);
        if (!$u) return false;
        $email = strtolower(trim((string)$u->email));

        $row = $this->db->queryOne(
            "SELECT id FROM platform_course_enrollments
             WHERE platform_course_id = ? AND status = 'active'
               AND (user_id = ? OR email = ?)
             LIMIT 1",
            [$courseId, $userId, $email]
        );
        return !!$row;
    }

    private function calculateNextBilling(string $billingType): ?string
    {
        if (!in_array($billingType, ['monthly','yearly'], true)) return null;
        $interval = $billingType === 'yearly' ? '+365 days' : '+30 days';
        return date('Y-m-d H:i:s', strtotime($interval));
    }

    private function generatePassword(): string
    {
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $pw = '';
        for ($i = 0; $i < 10; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)];
        return $pw;
    }

    private function sendWelcomeMail(
        string $email, string $firstName, string $lastName,
        object $course, ?string $tempPassword, bool $isNewUser = false
    ): void {
        $name     = trim("{$firstName} {$lastName}") ?: 'Hallo';
        $loginUrl = "https://glulando.de/login";

        if ($isNewUser && $tempPassword) {
            $subject = "Dein Zugang zu: {$course->title}";
            $body  = "Hallo {$name},\n\n";
            $body .= "willkommen! Dein Zugang zum Kurs \"{$course->title}\" wurde freigeschaltet.\n\n";
            $body .= "Login: {$loginUrl}\nE-Mail: {$email}\nPasswort: {$tempPassword}\n\n";
            $body .= "Bitte aendere dein Passwort nach dem ersten Login.\n\n";
            $body .= "Dein Glulando-Team";
        } else {
            $subject = "Neuer Kurs freigeschaltet: {$course->title}";
            $body  = "Hallo {$name},\n\n";
            $body .= "wir haben dir den Kurs \"{$course->title}\" freigeschaltet. ";
            $body .= "Du kannst ihn ab sofort in deinem Glulando-Account ansehen.\n\n";
            $body .= "Login: {$loginUrl}\n\n";
            $body .= "Dein Glulando-Team";
        }

        $bodyHtml = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));

        (new MailService())->send($email, $name, $subject, $bodyHtml, $body);
    }
}

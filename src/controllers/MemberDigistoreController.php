<?php
/**
 * glulando.de — Member Digistore24 Webhook Controller v3.5
 * v3.5 05.05.2026: handleRefund (Community-Access-Branch) sendet jetzt eine
 *       Refund-Bestaetigungsmail an den Member ueber sendCommunityRefundMail().
 *       Bisher war der Suspend stilles UPDATE — Member bekam keine direkte
 *       Info von glulando, nur die DS24-Refund-Bestaetigung.
 * v3.4: + Community-Access-Match (Lite Pay-First-Flow)
 *       Wenn product_id auf webapp_access_settings.member_digistore_product_id
 *       matcht und member_paid_enabled=1, wird der User automatisch als
 *       'member' angelegt (oder reaktiviert bei Refund) und bekommt eine
 *       Welcome-Mail mit Login-Daten. Kein Course/Mapping noetig.
 * v3.3: handleRefund triggert RefundDisputeService::disputeAdminProductRefund
 *       am Anfang (vor Revoke-Logik) fuer automatische §356 Abs. 5 BGB
 *       Einspruchs-Mail an Admin-Owner (TO) + Digistore24-Support (BCC).
 * v3.2: + Affiliate-Attribution-Log
 * v3.1: + Option A Delegation-Weiche (Platform-Feature-Produkte)
 * v3.0: Dedup-Key um product_id erweitert
 * v2.9: FIX IPN-Passphrase aus webapp_api_configs.digistore_ipn_password
 *
 * POST /api/v1/webhooks/digistore24/member
 * POST /webhooks/digistore24  (alias)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;
use Glulando\Services\MailService;
use Glulando\Services\ProductDeliveryService;
use Glulando\Services\DigistoreTrackingService;
use Glulando\Services\LearningPathPaymentHandler;
use Glulando\Services\EncryptionService;
use Glulando\Services\RefundDisputeService;
use Glulando\Helpers\DigistoreCheckoutHelper;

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
        if (!$webappId) { error_log('[MemberDS24] Kein webapp_id'); Response::error('Tenant nicht erkannt.', 400); return; }
        if (!$this->verifyIpn($data, $webappId)) { error_log("[MemberDS24] Ungueltige IPN-Signatur"); Response::error('Ungueltige Signatur.', 403); return; }

        $productIdEarly = (string)($data['product_id'] ?? '');
        if ($productIdEarly) {
            $platformCtrl = new PlatformDigistoreController();
            if ($platformCtrl->isPlatformFeatureProduct($productIdEarly)) {
                $result = $platformCtrl->handleDelegated($data);
                error_log("[MemberDS24] \u{2192} PlatformDS24 delegated: " . json_encode($result));
                Response::success($result + ['message' => 'OK (delegated to platform)']);
                return;
            }
        }

        $event = $data['event'] ?? '';
        $email = trim($data['email'] ?? '');
        $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';
        $isUpgrade = !empty($data['is_upgrade']) || !empty($data['upsell']);

        error_log("[MemberDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Webapp: {$webappId}" . ($isUpgrade ? ' [UPSELL]' : ''));

        $dedupKey = "{$event}:{$orderId}:{$productId}";
        if ($orderId) {
            $dup = $this->db->queryOne("SELECT id FROM audit_log WHERE action = 'member_ds24_ipn' AND entity_id = ? AND old_value = ?", [$webappId, $dedupKey]);
            if ($dup) { Response::success(['message' => 'Already processed']); return; }
        }

        match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($data, $webappId),
            'refund' => $this->handleRefund($data, $webappId),
            default => error_log("[MemberDS24] Unbehandelter Event: {$event}"),
        };

        if (in_array($event, ['payment', 'subscription_payment'], true)) {
            $urlAffiliate  = trim((string)($data['affiliate'] ?? ''));
            $emailFallback = DigistoreCheckoutHelper::matchByEmail($email);
            if ($urlAffiliate || $emailFallback) {
                $mismatch = ($urlAffiliate && $emailFallback && strcasecmp($urlAffiliate, $emailFallback) !== 0) ? ' MISMATCH' : '';
                error_log(sprintf('[MemberDS24] Affiliate-Attribution Order=%s Product=%s URL=%s Fallback=%s%s', $orderId, $productId, $urlAffiliate ?: '-', $emailFallback ?: '-', $mismatch));
            }
        }

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address) VALUES (0, 'member_ds24_ipn', 'order', ?, ?, ?, ?)",
            [$webappId, $dedupKey, json_encode(['event'=>$event,'product_id'=>$productId,'email'=>$email,'upsell'=>$isUpgrade]), $_SERVER['REMOTE_ADDR'] ?? '']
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

        $custom = $data['custom'] ?? '';

        if (str_starts_with($custom, 'lp_')) {
            if (LearningPathPaymentHandler::handleDigistorePayment($data, $webappId)) return;
        }

        if (str_starts_with($custom, 'booking_')) {
            $bookingId = (int)substr($custom, 8);
            if ($bookingId > 0) {
                BookingCheckoutController::confirmPaidBooking($bookingId);
                error_log("[MemberDS24] Booking #{$bookingId} confirmed via Digistore24");
                return;
            }
        }

        $creditPkg = $this->db->queryOne(
            "SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1",
            [$productId, $webappId]
        );
        if ($creditPkg) { $this->handleCreditPurchase($creditPkg, $email, $webappId, $orderId, $firstName, $lastName); return; }

        $tier = $this->db->queryOne(
            "SELECT id, name, price_eur FROM course_price_tiers WHERE digistore_product_id = ? AND webapp_id = ? AND active = 1",
            [$productId, $webappId]
        );
        if ($tier && str_starts_with($custom, 'course_')) {
            $courseId = (int)substr($custom, 7);
            $course = $this->db->queryOne(
                "SELECT id, title, access_level FROM courses WHERE id = ? AND webapp_id = ? AND status = 'published'",
                [$courseId, $webappId]
            );
            if ($course) {
                error_log("[MemberDS24] Tier-Kauf: Tier '{$tier->name}' ({$tier->price_eur} EUR), Kurs #{$courseId}");
                $this->enrollMember($email, $firstName, $lastName, $orderId, $course, $webappId);
                return;
            }
            error_log("[MemberDS24] Tier-Kauf: Kurs #{$courseId} nicht gefunden fuer Webapp {$webappId}");
        }

        $course = $this->db->queryOne("SELECT id, title, access_level FROM courses WHERE webapp_id = ? AND digistore_product_id = ? AND status = 'published'", [$webappId, $productId]);
        $mapping = null;
        if (!$course) { $mapping = $this->db->queryOne("SELECT * FROM digistore_product_mappings WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1", [$webappId, $productId]); }

        // v3.4: Community-Access-Match (Lite Pay-First-Flow)
        if (!$course && !$mapping) {
            $accessSettings = $this->db->queryOne(
                "SELECT id FROM webapp_access_settings
                 WHERE webapp_id = ? AND member_paid_enabled = 1 AND member_digistore_product_id = ?",
                [$webappId, $productId]
            );
            if ($accessSettings) {
                $this->enrollCommunityMember($email, $firstName, $lastName, $orderId, $webappId);
                return;
            }
            error_log("[MemberDS24] Unbekanntes Produkt {$productId}");
            return;
        }

        $this->enrollMember($email, $firstName, $lastName, $orderId, $course, $webappId, $mapping);
    }

    private function enrollMember(string $email, string $firstName, string $lastName, string $orderId, ?object $course, int $webappId, ?object $mapping = null): void
    {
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
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, signup_source_id, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', ?, 'active', 'digistore24', ?, NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, $accessLevel, $orderId]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName, 'access_level' => $accessLevel];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) { error_log("[MemberDS24] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            $targetLevel = $course ? $course->access_level : ($mapping->access_level ?? 'member');
            $levelOrder = ['free' => 0, 'member' => 1, 'premium' => 2];
            if (($levelOrder[$targetLevel] ?? 1) > ($levelOrder[$user->access_level ?? 'free'] ?? 0)) {
                $this->db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$targetLevel, $user->id]);
            }
        }

        if ($course) { (new ProductDeliveryService())->enrollCourse((int)$user->id, (int)$course->id, $webappId, 'digistore24', $orderId); }
        $this->sendAccessEmail($user, $webapp, $course, $tempPassword, $isNewUser);
        error_log("[MemberDS24] Zugang: User {$user->id}, Kurs " . ($course->id ?? 'mapping') . ", Webapp {$webappId}");
    }

    /**
     * v3.4: Community-Member-Anlage nach DS24-Kauf (Lite Pay-First-Flow).
     * Anders als enrollMember: kein Course/Mapping noetig, einfach Standard-Member.
     */
    private function enrollCommunityMember(string $email, string $firstName, string $lastName, string $orderId, int $webappId): void
    {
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

            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, signup_source_id, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', ?, NOW(), NOW())",
                [$tenantId, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, $orderId]
            );
            $user = (object)['id' => $userId, 'email' => $email, 'name' => $fullName];

            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) { error_log("[MemberDS24] Delivery-Confirm Fehler: " . $e->getMessage()); }
        } else {
            // Reaktiviert ggf. einen vorher per Refund suspendierten User
            $this->db->execute("UPDATE users SET status = 'active' WHERE id = ? AND status != 'active'", [$user->id]);
        }

        $this->sendCommunityWelcomeMail($user, $webapp, $tempPassword, $isNewUser);
        error_log("[MemberDS24] Community-Access: User {$user->id}, Webapp {$webappId}, Order {$orderId}" . ($isNewUser ? ' [NEW]' : ' [REACTIVATED]'));
    }

    private function handleCreditPurchase(object $pkg, string $email, int $webappId, string $orderId, string $firstName, string $lastName): void
    {
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        $user = $this->db->queryOne("SELECT id, name FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);
        if (!$user) {
            $tempPassword = $this->generatePassword();
            $fullName = trim("{$firstName} {$lastName}") ?: 'Neues Mitglied';
            $userId = $this->db->insert(
                "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, signup_source_id, email_verified_at, created_at) VALUES (?, ?, ?, ?, ?, ?, 'member', 'member', 'active', 'digistore24', ?, NOW(), NOW())",
                [$webapp->tenant_id, $email, password_hash($tempPassword, PASSWORD_ARGON2ID), $fullName, $firstName, $lastName, $orderId]
            );
            try { DigistoreTrackingService::confirmDelivery($orderId, $webappId); } catch (\Throwable $e) {}
            $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
            try { (new MailService())->send($email, "Dein Zugang zu {$webapp->name}", "Hallo {$fullName},\n\nwillkommen! Dein Zugang + {$pkg->credits} Credits wurden freigeschaltet.\n\nLogin: https://{$host}/login\nE-Mail: {$email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$webapp->name}");
            } catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
        } else { $userId = $user->id; }
        (new CreditService())->add($userId, $webappId, (int) $pkg->credits, 'purchase', "Digistore24: {$pkg->credits} Credits ({$pkg->name}, Order: {$orderId})");
        error_log("[MemberDS24] Credits: +{$pkg->credits} fuer User {$userId}, Webapp {$webappId}");
    }

    private function handleRefund(array $data, int $webappId): void
    {
        $email = trim($data['email'] ?? ''); $productId = $data['product_id'] ?? '';
        $orderId = $data['order_id'] ?? '';
        $custom = $data['custom'] ?? '';
        if (empty($email)) return;

        if (!empty($orderId)) {
            try {
                (new RefundDisputeService())->disputeAdminProductRefund($orderId, $webappId, $email, $custom, $productId);
            } catch (\Throwable $e) {
                error_log('[MemberDS24] Auto-Dispute Fehler: ' . $e->getMessage());
            }
        }

        if (str_starts_with($custom, 'lp_')) {
            if (LearningPathPaymentHandler::handleDigistorePayment($data, $webappId)) return;
        }

        $creditPkg = $this->db->queryOne("SELECT id, credits, name FROM credit_packages WHERE digistore_product_id = ? AND active = 1 AND (webapp_id = ? OR webapp_id IS NULL) ORDER BY webapp_id DESC LIMIT 1", [$productId, $webappId]);
        $webapp = $this->db->queryOne("SELECT tenant_id, subdomain, name FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp) return;
        // v3.5: SELECT-Liste erweitert um name fuer Refund-Mail-Anrede
        $user = $this->db->queryOne("SELECT id, name, email FROM users WHERE email = ? AND tenant_id = ?", [$email, $webapp->tenant_id]);
        if (!$user) return;
        if ($creditPkg) { (new CreditService())->deduct($user->id, $webappId, (int) $creditPkg->credits, 'refund', "Digistore24 Refund: -{$creditPkg->credits} Credits ({$creditPkg->name})"); return; }

        // v3.4: Community-Access-Refund — User suspenden bei matching member_digistore_product_id
        // v3.5: + Refund-Mail an Member
        $accessSettings = $this->db->queryOne(
            "SELECT id FROM webapp_access_settings
             WHERE webapp_id = ? AND member_paid_enabled = 1 AND member_digistore_product_id = ?",
            [$webappId, $productId]
        );
        if ($accessSettings) {
            $this->db->execute("UPDATE users SET status = 'suspended' WHERE id = ?", [$user->id]);
            $this->sendCommunityRefundMail($user, $webapp);
            error_log("[MemberDS24] Community-Access REFUND: User {$user->id} suspended (Webapp {$webappId}, Product {$productId})");
            return;
        }

        if (str_starts_with($custom, 'course_')) {
            $courseId = (int)substr($custom, 7);
            if ($courseId) {
                (new ProductDeliveryService())->revokeCourse((int)$user->id, $courseId, $webappId);
                error_log("[MemberDS24] Refund via custom: Kurs #{$courseId}, User {$user->id}");
                return;
            }
        }

        if (!empty($orderId)) {
            $enrollment = $this->db->queryOne(
                "SELECT course_id FROM course_enrollments WHERE order_id = ? AND user_id = ? AND webapp_id = ? AND source = 'digistore24'",
                [$orderId, $user->id, $webappId]
            );
            if ($enrollment) {
                (new ProductDeliveryService())->revokeCourse((int)$user->id, (int)$enrollment->course_id, $webappId);
                error_log("[MemberDS24] Refund via order_id: Kurs #{$enrollment->course_id}, User {$user->id}");
                return;
            }
        }

        $course = $this->db->queryOne("SELECT id FROM courses WHERE webapp_id = ? AND digistore_product_id = ?", [$webappId, $productId]);
        if ($course) {
            (new ProductDeliveryService())->revokeCourse((int)$user->id, (int)$course->id, $webappId);
            error_log("[MemberDS24] Refund via product_id: Kurs #{$course->id}, User {$user->id}");
        }
    }

    private function sendAccessEmail(object $user, object $webapp, ?object $course, ?string $tempPassword, bool $isNew): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $courseName = $course->title ?? ($webapp->name ?? 'Mitgliederbereich');
        $subject = $isNew ? "Dein Zugang zu: {$courseName}" : "Neuer Kurs freigeschaltet: {$courseName}";
        $body = $isNew && $tempPassword
            ? "Hallo {$user->name},\n\nwillkommen! Dein Zugang wurde freigeschaltet.\n\nLogin: https://{$host}/login\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$webapp->name}"
            : "Hallo {$user->name},\n\ndein Zugang zum Kurs \"{$courseName}\" wurde freigeschaltet!\n\nLogin: https://{$host}/login\n\n{$webapp->name}";
        try { (new MailService())->send($user->email, $subject, $body); } catch (\Throwable $e) { error_log("[MemberDS24] Mail-Fehler: " . $e->getMessage()); }
    }

    /** v3.4: Welcome-Mail fuer Community-Member-Access (Lite Pay-First-Flow). */
    private function sendCommunityWelcomeMail(object $user, object $webapp, ?string $tempPassword, bool $isNew): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $subject = $isNew ? "Willkommen bei {$name}!" : "Dein Zugang zu {$name} wurde reaktiviert";
        $body = $isNew && $tempPassword
            ? "Hallo {$user->name},\n\nwillkommen in der Community \"{$name}\"!\n\nDein Zugang ist ab sofort aktiv.\n\nLogin: https://{$host}/login\nE-Mail: {$user->email}\nPasswort: {$tempPassword}\n\nBitte aendere dein Passwort nach dem ersten Login.\n\n{$name}"
            : "Hallo {$user->name},\n\ndein Zugang zur Community \"{$name}\" wurde reaktiviert.\n\nLogin: https://{$host}/login\n\n{$name}";
        try { (new MailService())->send($user->email, $subject, $body); } catch (\Throwable $e) { error_log("[MemberDS24] Welcome-Mail-Fehler: " . $e->getMessage()); }
    }

    /**
     * v3.5: Refund-Bestaetigungsmail an Member nach DS24-Refund (Pay-First-Community).
     * Freundlich, knapp, weist auf Re-Beitritt-Moeglichkeit hin.
     */
    private function sendCommunityRefundMail(object $user, object $webapp): void
    {
        $host = ($webapp->subdomain ?? 'app') . '.glulando.de';
        $name = $webapp->name ?: 'Community';
        $subject = "Dein Zugang zu {$name} wurde beendet";
        $body = "Hallo {$user->name},\n\n"
              . "wir haben deine R\u{00fc}ckerstattungs-Anfrage zu deiner Mitgliedschaft \"{$name}\" verarbeitet.\n\n"
              . "Dein Zugang wurde entsprechend deaktiviert. Schade, dass es nicht gepasst hat.\n\n"
              . "Falls du dich sp\u{00e4}ter nochmal anders entscheidest, kannst du jederzeit erneut beitreten:\n"
              . "https://{$host}/join\n\n"
              . "Dein Konto bleibt erhalten — bei einem erneuten Kauf wird der Zugang automatisch wieder aktiviert.\n\n"
              . "Bei Fragen melde dich gerne.\n\n"
              . "Viele Gr\u{00fc}sse,\n"
              . "{$name}";
        try { (new MailService())->send($user->email, $subject, $body); } catch (\Throwable $e) { error_log("[MemberDS24] Refund-Mail-Fehler: " . $e->getMessage()); }
    }

    private function verifyIpn(array $data, int $webappId): bool
    {
        $ipnPassword = '';
        try {
            $row = $this->db->queryOne("SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]);
            if ($row && !empty($row->digistore_ipn_password)) {
                $decrypted = EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
                if (!empty($decrypted)) $ipnPassword = $decrypted;
            }
        } catch (\Throwable $e) { error_log("[MemberDS24] IPN-Lookup Fehler: " . $e->getMessage()); }

        if (empty($ipnPassword)) $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';

        if (empty($ipnPassword)) {
            error_log("[MemberDS24] WARN: Keine IPN-Passphrase konfiguriert (webapp_id={$webappId}).");
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);
        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }

    private function generatePassword(): string { $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789'; $pw = ''; for ($i = 0; $i < 10; $i++) $pw .= $chars[random_int(0, strlen($chars) - 1)]; return $pw; }
}

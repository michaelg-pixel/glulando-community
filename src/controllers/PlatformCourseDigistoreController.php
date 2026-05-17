<?php
/**
 * glulando.de - PlatformCourseDigistoreController v1.0
 *
 * Webhook fuer Plattform-Kurse (globale Kurse, von Michael verkauft).
 *
 * Eigene URL: POST /api/webhooks/digistore24/platform-courses
 * Diese URL wird in DS24 fuer alle Platform-Course-Produkte hinterlegt.
 *
 * Vorteile gegenueber Integration in MemberDigistoreController:
 *  - Keine Modifikation eines kritischen bestehenden Controllers
 *  - Klare Trennung: Tenant-Kaeufe vs. Plattform-Kaeufe
 *  - Eigene IPN-Passphrase pro Endpoint moeglich
 *
 * Events:
 *  - payment / subscription_payment -> Enrollment anlegen/refresh
 *  - rebilling_cancelled / subscription_cancelled -> cancelSubscription
 *  - payment_missed -> markPastDue
 *  - refund -> revoke
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PlatformCourseService;
use Glulando\Services\EncryptionService;
use Glulando\Services\DigistoreTrackingService;

class PlatformCourseDigistoreController
{
    private Database $db;
    private PlatformCourseService $svc;
    private const MASTER_WEBAPP_ID = 1;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new PlatformCourseService();
    }

    public function webhook(array $params = []): void
    {
        $data = $_POST;
        if (!$this->verifyIpn($data)) {
            error_log('[PlatformCourseDS24] Ungueltige IPN-Signatur');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $event     = $data['event']      ?? '';
        $email     = strtolower(trim($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id']   ?? '');

        error_log("[PlatformCourseDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        // Nur platform_course-Produkte verarbeiten
        if (!$this->svc->isPlatformCourseProduct($productId)) {
            error_log("[PlatformCourseDS24] Produkt {$productId} ist kein Platform-Course - ignoriert");
            Response::success(['status' => 'not_platform_course', 'product_id' => $productId]);
            return;
        }

        // Dedup
        $dedupKey = "{$event}:{$orderId}:{$productId}";
        if ($orderId) {
            $dup = $this->db->queryOne(
                "SELECT id FROM audit_log WHERE action = 'platform_course_ds24_ipn' AND old_value = ?",
                [$dedupKey]
            );
            if ($dup) {
                Response::success(['status' => 'duplicate', 'order_id' => $orderId]);
                return;
            }
        }

        $firstName = $data['address_first_name'] ?? '';
        $lastName  = $data['address_last_name']  ?? '';

        $result = match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($email, $productId, $orderId, $firstName, $lastName, $event),
            'rebilling_cancelled', 'subscription_cancelled' => $this->handleCancel($orderId),
            'payment_missed' => $this->handlePastDue($orderId),
            'refund'         => $this->handleRefund($orderId),
            default          => ['status' => 'ignored', 'reason' => "event_{$event}"],
        };

        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id,
                                    old_value, new_value, ip_address)
             VALUES (0, 'platform_course_ds24_ipn', 'platform_course_enrollment', 0, ?, ?, ?)",
            [
                $dedupKey,
                json_encode([
                    'event' => $event, 'product_id' => $productId,
                    'email' => $email, 'result' => $result
                ]),
                $_SERVER['REMOTE_ADDR'] ?? ''
            ]
        );

        Response::success($result + ['message' => 'OK']);
    }

    private function handlePayment(string $email, string $productId, string $orderId, string $firstName, string $lastName, string $event): array
    {
        if (empty($email) || empty($productId)) {
            return ['status' => 'invalid', 'reason' => 'missing_email_or_product'];
        }

        $enrollmentId = $this->svc->enrollFromIpn($email, $productId, $orderId, $firstName, $lastName);
        if (!$enrollmentId) {
            return ['status' => 'failed', 'reason' => 'enrollment_failed'];
        }

        // Recurring-Tracking refresh
        $course = $this->svc->findByProductId($productId);
        if ($course) {
            $this->svc->recordPayment($orderId, $course->billing_type ?: 'one_time');
        }

        // Delivery-Bestaetigung
        try {
            DigistoreTrackingService::confirmDelivery($orderId, self::MASTER_WEBAPP_ID);
        } catch (\Throwable $e) {
            error_log("[PlatformCourseDS24] Delivery-Confirm Fehler: " . $e->getMessage());
        }

        return [
            'status'        => 'enrolled',
            'enrollment_id' => $enrollmentId,
            'event'         => $event,
        ];
    }

    private function handleCancel(string $orderId): array
    {
        $this->svc->cancelSubscription($orderId);
        return ['status' => 'cancelled', 'order_id' => $orderId];
    }

    private function handlePastDue(string $orderId): array
    {
        $this->svc->markPastDue($orderId);
        return ['status' => 'past_due', 'order_id' => $orderId];
    }

    private function handleRefund(string $orderId): array
    {
        $this->svc->revoke($orderId);
        return ['status' => 'refunded_revoked', 'order_id' => $orderId];
    }

    private function verifyIpn(array $data): bool
    {
        // IPN-Passphrase aus webapp_api_configs der Master-Webapp
        $ipnPassword = '';
        try {
            $row = $this->db->queryOne(
                "SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?",
                [self::MASTER_WEBAPP_ID]
            );
            if ($row && !empty($row->digistore_ipn_password)) {
                $decrypted = EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
                if (!empty($decrypted)) $ipnPassword = $decrypted;
            }
        } catch (\Throwable $e) {
            error_log('[PlatformCourseDS24] IPN-Passphrase-Lookup Fehler: ' . $e->getMessage());
        }

        if (empty($ipnPassword)) {
            error_log("[PlatformCourseDS24] WARN: Keine IPN-Passphrase fuer Master-Webapp konfiguriert.");
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        if (empty($shaSign)) return false;

        unset($data['sha_sign']);
        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper($shaSign));
    }
}

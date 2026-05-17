<?php
/**
 * glulando.de - CourseSubscriptionService v1.1 (2026-05-17)
 *
 * v1.1: Bugfix - resolveBillingType findet billing_type aus courses
 *       auch via digistore_product_id (vorher nur via courseId)
 * v1.0: Initial
 *
 * Verwaltet Recurring-Subscription-Status fuer Kurs-Enrollments
 * (Digistore24 Abo-Produkte mit monatlicher/jaehrlicher Abrechnung).
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CourseSubscriptionService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Wird bei jedem erfolgreichen Payment-IPN aufgerufen (initial + recurring).
     */
    public function recordPayment(int $webappId, string $orderId, string $billingType): void
    {
        if (empty($orderId) || $billingType === 'one_time' || $billingType === 'lifetime') {
            $this->db->execute(
                "UPDATE course_enrollments
                 SET last_payment_at = NOW(), billing_type = ?
                 WHERE order_id = ? AND webapp_id = ?",
                [$billingType, $orderId, $webappId]
            );
            return;
        }

        $nextBilling = $this->calculateNextBilling($billingType);
        $this->db->execute(
            "UPDATE course_enrollments
             SET subscription_status = 'active',
                 billing_type        = ?,
                 last_payment_at     = NOW(),
                 next_billing_at     = ?,
                 status              = 'active'
             WHERE order_id = ? AND webapp_id = ?",
            [$billingType, $nextBilling, $orderId, $webappId]
        );

        error_log("[CourseSubscription] recordPayment: order={$orderId}, type={$billingType}, next={$nextBilling}");
    }

    public function cancelSubscription(int $webappId, string $orderId): void
    {
        if (empty($orderId)) return;

        $this->db->execute(
            "UPDATE course_enrollments
             SET subscription_status = 'cancelled',
                 cancelled_at        = NOW()
             WHERE order_id = ? AND webapp_id = ? AND subscription_status = 'active'",
            [$orderId, $webappId]
        );

        error_log("[CourseSubscription] cancelSubscription: order={$orderId} (Zugang bis next_billing_at)");
    }

    public function markPastDue(int $webappId, string $orderId): void
    {
        if (empty($orderId)) return;

        $this->db->execute(
            "UPDATE course_enrollments
             SET subscription_status = 'past_due'
             WHERE order_id = ? AND webapp_id = ?",
            [$orderId, $webappId]
        );

        error_log("[CourseSubscription] markPastDue: order={$orderId}");
    }

    public function expireOverdue(int $webappId = 0): int
    {
        $where  = "(subscription_status = 'cancelled' AND next_billing_at < NOW())";
        $where .= " OR (subscription_status = 'past_due' AND last_payment_at < DATE_SUB(NOW(), INTERVAL 3 DAY))";
        $params = [];

        if ($webappId > 0) {
            $where = "({$where}) AND webapp_id = ?";
            $params[] = $webappId;
        }

        $rows = $this->db->query(
            "SELECT id, user_id, course_id, webapp_id FROM course_enrollments
             WHERE status = 'active' AND ({$where})",
            $params
        );

        $count = 0;
        foreach ($rows as $r) {
            $this->db->execute(
                "UPDATE course_enrollments
                 SET status = 'revoked', subscription_status = 'expired'
                 WHERE id = ?",
                [$r->id]
            );
            error_log("[CourseSubscription] expireOverdue: enrollment #{$r->id} (user={$r->user_id}, course={$r->course_id}) revoked");
            $count++;
        }
        return $count;
    }

    public function getStatus(int $userId, int $courseId): ?object
    {
        return $this->db->queryOne(
            "SELECT id, status, subscription_status, billing_type,
                    next_billing_at, last_payment_at, cancelled_at, order_id
             FROM course_enrollments
             WHERE user_id = ? AND course_id = ?
             ORDER BY id DESC LIMIT 1",
            [$userId, $courseId]
        );
    }

    /**
     * v1.1: Loest billing_type auf - mit 3 Fallbacks:
     *   1. courses.billing_type via courseId (wenn > 0)
     *   2. courses.billing_type via digistore_product_id (NEU - wichtig wenn courseId=0)
     *   3. digistore_product_mappings.billing_type
     *   4. 'one_time' (default)
     *
     * Wichtig: Schritt 2 wurde vorher uebersprungen -> Admin-Kurs mit
     * billing_type='monthly' wurde nicht erkannt wenn aus Webhook-Context
     * heraus aufgerufen (courseId nicht bekannt).
     */
    public function resolveBillingType(int $webappId, int $courseId, string $productId): string
    {
        // 1. Direct via courseId
        if ($courseId > 0) {
            $c = $this->db->queryOne(
                "SELECT billing_type FROM courses WHERE id = ? AND webapp_id = ?",
                [$courseId, $webappId]
            );
            if ($c && !empty($c->billing_type)) return (string)$c->billing_type;
        }

        // 2. NEU: via courses.digistore_product_id (vorher uebersprungen)
        if (!empty($productId)) {
            $c = $this->db->queryOne(
                "SELECT billing_type FROM courses
                 WHERE webapp_id = ? AND digistore_product_id = ? AND billing_type IS NOT NULL
                 ORDER BY id DESC LIMIT 1",
                [$webappId, $productId]
            );
            if ($c && !empty($c->billing_type)) return (string)$c->billing_type;

            // Auch in course_bundles checken
            $b = $this->db->queryOne(
                "SELECT billing_type FROM course_bundles
                 WHERE webapp_id = ? AND digistore_product_id = ? AND billing_type IS NOT NULL
                 ORDER BY id DESC LIMIT 1",
                [$webappId, $productId]
            );
            if ($b && !empty($b->billing_type)) return (string)$b->billing_type;
        }

        // 3. digistore_product_mappings (Legacy)
        if (!empty($productId)) {
            $m = $this->db->queryOne(
                "SELECT billing_type FROM digistore_product_mappings
                 WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1",
                [$webappId, $productId]
            );
            if ($m && !empty($m->billing_type)) {
                return (string)$m->billing_type;
            }
        }

        return 'one_time';
    }

    private function calculateNextBilling(string $billingType): string
    {
        $interval = match ($billingType) {
            'monthly' => '+30 days',
            'yearly'  => '+365 days',
            default   => '+30 days',
        };
        return date('Y-m-d H:i:s', strtotime($interval));
    }
}

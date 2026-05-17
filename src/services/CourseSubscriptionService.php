<?php
/**
 * glulando.de - CourseSubscriptionService v1.0
 *
 * Verwaltet Recurring-Subscription-Status fuer Kurs-Enrollments
 * (Digistore24 Abo-Produkte mit monatlicher/jaehrlicher Abrechnung).
 *
 * Wird aufgerufen aus MemberDigistoreController bei:
 *   - subscription_payment   -> recordPayment (initial + recurring)
 *   - rebilling_cancelled    -> cancelSubscription (Zugang laeuft bis Periodenende)
 *   - payment_missed         -> markPastDue
 *
 * Datenbasis: course_enrollments (subscription_status, next_billing_at,
 * last_payment_at, cancelled_at, billing_type).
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
     * Setzt subscription_status='active' und berechnet next_billing_at.
     *
     * @param int    $webappId
     * @param string $orderId
     * @param string $billingType  one_time | monthly | yearly | lifetime
     */
    public function recordPayment(int $webappId, string $orderId, string $billingType): void
    {
        if (empty($orderId) || $billingType === 'one_time' || $billingType === 'lifetime') {
            // Bei Einmalkauf/Lifetime nur last_payment_at setzen, kein Recurring-Tracking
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

    /**
     * Wird bei rebilling_cancelled / subscription_cancelled IPN aufgerufen.
     * Markiert Subscription als cancelled - Zugang laeuft bis next_billing_at.
     */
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

    /**
     * Wird bei payment_missed IPN aufgerufen - Zahlung fehlgeschlagen.
     * Status past_due, Zugang bleibt erstmal aktiv (Grace-Period 3 Tage).
     */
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

    /**
     * Cron-Helper: Findet alle abgelaufenen Subscriptions und revoked den Kurs-Zugang.
     * Bedingung: subscription_status='cancelled' AND next_billing_at < NOW()
     *            ODER subscription_status='past_due' AND last_payment_at < NOW() - 3 Tage
     *
     * Aufruf via Cron: $service->expireOverdue($webappId);
     *
     * @return int Anzahl revoked enrollments
     */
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

    /**
     * Liefert Subscription-Info fuer User+Kurs (UI/API).
     */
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
     * Loest billing_type des Kurses auf - mit Fallback auf digistore_product_mappings.
     */
    public function resolveBillingType(int $webappId, int $courseId, string $productId): string
    {
        if ($courseId > 0) {
            $c = $this->db->queryOne(
                "SELECT billing_type FROM courses WHERE id = ? AND webapp_id = ?",
                [$courseId, $webappId]
            );
            if ($c && !empty($c->billing_type)) return (string)$c->billing_type;
        }

        if (!empty($productId)) {
            $m = $this->db->queryOne(
                "SELECT billing_type FROM digistore_product_mappings
                 WHERE webapp_id = ? AND digistore_product_id = ? AND active = 1",
                [$webappId, $productId]
            );
            if ($m && !empty($m->billing_type)) {
                // Map alte ENUM-Werte (monthly/yearly/lifetime/one_time) - sind kompatibel
                return (string)$m->billing_type;
            }
        }

        return 'one_time';
    }

    /**
     * Berechnet next_billing_at basierend auf billing_type.
     */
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

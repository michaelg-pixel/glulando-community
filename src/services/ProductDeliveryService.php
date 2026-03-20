<?php
/**
 * glulando.de — ProductDeliveryService v1.0
 * 
 * Zentrale Auslieferungs-Logik fuer alle Kaufwege:
 * - Digistore24 IPN
 * - Stripe Webhook
 * - Funnel-Checkout
 * - Manuelle Freischaltung
 *
 * Kuemmert sich um:
 * 1. course_enrollments Eintrag
 * 2. product_user_purchases Eintrag
 * 3. User access_level Upgrade
 * 4. Willkommens-Mail
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProductDeliveryService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Kurs nach Kauf freischalten
     */
    public function enrollCourse(
        int $userId,
        int $courseId,
        int $webappId,
        string $source = 'manual',
        ?string $orderId = null
    ): bool {
        // Kurs pruefen
        $course = $this->db->queryOne(
            "SELECT id, title, access_level FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webappId]
        );
        if (!$course) {
            error_log("[ProductDelivery] Kurs {$courseId} nicht gefunden (webapp {$webappId})");
            return false;
        }

        // Enrollment anlegen (IGNORE bei Duplikat)
        $this->db->execute(
            "INSERT IGNORE INTO course_enrollments (user_id, course_id, webapp_id, source, status, order_id, enrolled_at) VALUES (?, ?, ?, ?, 'active', ?, NOW())",
            [$userId, $courseId, $webappId, $source, $orderId]
        );

        // Auch in product_user_purchases (Kompatibilitaet)
        $this->db->execute(
            "INSERT IGNORE INTO product_user_purchases (webapp_id, user_id, product_id, source, purchased_at) VALUES (?, ?, ?, ?, NOW())",
            [$webappId, $userId, $courseId, $source]
        );

        // Access-Level upgraden falls noetig
        $this->upgradeAccessIfNeeded($userId, $course->access_level);

        error_log("[ProductDelivery] Kurs '{$course->title}' (ID {$courseId}) freigeschaltet fuer User {$userId}");
        return true;
    }

    /**
     * Kurs-Zugang widerrufen (Refund)
     */
    public function revokeCourse(int $userId, int $courseId, int $webappId): void
    {
        $this->db->execute(
            "UPDATE course_enrollments SET status = 'revoked' WHERE user_id = ? AND course_id = ? AND webapp_id = ?",
            [$userId, $courseId, $webappId]
        );
        $this->db->execute(
            "DELETE FROM product_user_purchases WHERE user_id = ? AND product_id = ? AND webapp_id = ?",
            [$userId, $courseId, $webappId]
        );

        // Access-Level runterstufen falls keine aktiven Enrollments mehr
        $remaining = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_enrollments WHERE user_id = ? AND webapp_id = ? AND status = 'active'",
            [$userId, $webappId]
        );
        if (((int)($remaining->cnt ?? 0)) === 0) {
            $this->db->execute("UPDATE users SET access_level = 'free' WHERE id = ?", [$userId]);
        }

        error_log("[ProductDelivery] Kurs {$courseId} widerrufen fuer User {$userId}");
    }

    /**
     * Pruefen ob User Zugang zu einem Kurs hat
     */
    public function hasAccess(int $userId, int $courseId, int $webappId): bool
    {
        $enrollment = $this->db->queryOne(
            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ? AND webapp_id = ? AND status = 'active'",
            [$userId, $courseId, $webappId]
        );
        if ($enrollment) return true;

        // Fallback: product_user_purchases (Legacy)
        $purchase = $this->db->queryOne(
            "SELECT id FROM product_user_purchases WHERE user_id = ? AND product_id = ? AND webapp_id = ?",
            [$userId, $courseId, $webappId]
        );
        return (bool)$purchase;
    }

    /**
     * Alle Kurs-IDs mit Zugang fuer einen User
     */
    public function getEnrolledCourseIds(int $userId, int $webappId): array
    {
        $rows = $this->db->query(
            "SELECT course_id FROM course_enrollments WHERE user_id = ? AND webapp_id = ? AND status = 'active'
             UNION
             SELECT product_id FROM product_user_purchases WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId, $userId, $webappId]
        );
        return array_map(fn($r) => (int)$r->course_id, $rows);
    }

    /**
     * Produkt via Digistore-Produkt-ID ausliefern
     */
    public function deliverByDigistoreProduct(string $dsProductId, int $userId, int $webappId, ?string $orderId = null): bool
    {
        $course = $this->db->queryOne(
            "SELECT id FROM courses WHERE webapp_id = ? AND digistore_product_id = ? AND status = 'published'",
            [$webappId, $dsProductId]
        );
        if ($course) {
            return $this->enrollCourse($userId, (int)$course->id, $webappId, 'digistore24', $orderId);
        }
        return false;
    }

    /**
     * Produkt via Stripe-Price-ID ausliefern
     */
    public function deliverByStripePrice(string $priceId, int $userId, int $webappId, ?string $orderId = null): bool
    {
        $course = $this->db->queryOne(
            "SELECT id FROM courses WHERE webapp_id = ? AND stripe_price_id = ? AND status = 'published'",
            [$webappId, $priceId]
        );
        if ($course) {
            return $this->enrollCourse($userId, (int)$course->id, $webappId, 'stripe', $orderId);
        }
        return false;
    }

    /**
     * Funnel-Step-Auslieferung: nach Checkout den verlinkten Kurs freischalten
     */
    public function deliverFunnelStep(int $funnelStepId, int $userId, int $webappId, ?string $orderId = null): bool
    {
        $step = $this->db->queryOne(
            "SELECT linked_course_id, config FROM funnel_steps WHERE id = ? AND funnel_id IN (SELECT id FROM funnels WHERE webapp_id = ?)",
            [$funnelStepId, $webappId]
        );
        if (!$step) return false;

        $delivered = false;

        // Direkt verlinkter Kurs
        if (!empty($step->linked_course_id)) {
            $delivered = $this->enrollCourse($userId, (int)$step->linked_course_id, $webappId, 'funnel', $orderId);
        }

        // Config kann weitere Kurs-IDs enthalten
        $config = json_decode($step->config ?? '{}', true) ?: [];
        $extraCourses = $config['deliver_course_ids'] ?? [];
        foreach ($extraCourses as $cid) {
            if ($this->enrollCourse($userId, (int)$cid, $webappId, 'funnel', $orderId)) {
                $delivered = true;
            }
        }

        return $delivered;
    }

    private function upgradeAccessIfNeeded(int $userId, string $courseAccessLevel): void
    {
        $levelOrder = ['free' => 0, 'member' => 1, 'premium' => 2];
        $user = $this->db->queryOne("SELECT access_level FROM users WHERE id = ?", [$userId]);
        $currentLevel = $user->access_level ?? 'free';
        if (($levelOrder[$courseAccessLevel] ?? 1) > ($levelOrder[$currentLevel] ?? 0)) {
            $this->db->execute("UPDATE users SET access_level = ? WHERE id = ?", [$courseAccessLevel, $userId]);
        }
    }
}

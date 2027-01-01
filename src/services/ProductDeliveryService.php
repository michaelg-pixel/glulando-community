<?php
/**
 * glulando.de — ProductDeliveryService v1.2
 * v1.2: FIX Kaeufer blieb auf access_level='free' trotz aktivem Kurs-Enrollment.
 *       upgradeAccessIfNeeded() las erst das Level und schrieb dann (Read-Race):
 *       wenn ein paralleler Prozess (z.B. Danke-Seiten-/Auto-Login-Anlage) den
 *       User als 'free' anlegte NACHDEM das Level gesetzt war, ging das Upgrade
 *       verloren. Fix: atomares, monotones UPDATE per FIELD()-Rang — hebt das
 *       Level nur an, senkt es nie, in EINER Query ohne vorheriges Lesen.
 *       Betraf u.a. Optin-Pilot-Kaeufer (Kurs 89, access_level='member').
 * v1.1: + Launch-E-Mail-Sequenz-Trigger nach enrollCourse()
 *       User wird in email_sequences mit trigger_type='course_enrolled' eingeschrieben,
 *       falls der Admin eine AI-generierte Sequenz fuer diesen Kurs angelegt hat.
 * v1.0: Zentrale Auslieferungs-Logik fuer alle Kaufwege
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
 * 4. Auto-Enrollment in Launch-Email-Sequenz (v1.1)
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

        // v1.1: Launch-Sequenz-Trigger (fire-and-forget, nie Exception werfen)
        $this->enrollInLaunchSequence($userId, $courseId, $webappId);

        error_log("[ProductDelivery] Kurs '{$course->title}' (ID {$courseId}) freigeschaltet fuer User {$userId}");
        return true;
    }

    /**
     * v1.1: Prueft ob fuer den Kurs eine Launch-Email-Sequenz existiert und
     * schreibt den User direkt ein. Cron-basierter EmailSequenceService::processQueue()
     * versendet die Mails dann nach dem definierten Delay via Admin-Mailjet.
     */
    private function enrollInLaunchSequence(int $userId, int $courseId, int $webappId): void
    {
        try {
            $seq = $this->db->queryOne(
                "SELECT id FROM email_sequences
                 WHERE webapp_id = ? AND trigger_type = 'course_enrolled' AND active = 1
                   AND JSON_EXTRACT(trigger_config, '$.course_id') = ?
                 LIMIT 1",
                [$webappId, $courseId]
            );
            if (!$seq) return;

            // User muss eine gueltige E-Mail haben
            $user = $this->db->queryOne(
                "SELECT email FROM users WHERE id = ? AND email IS NOT NULL AND email != '' LIMIT 1",
                [$userId]
            );
            if (!$user) return;

            // Schon eingeschrieben? -> skip
            $exists = $this->db->queryOne(
                "SELECT id FROM email_sequence_enrollments WHERE sequence_id = ? AND user_id = ?",
                [$seq->id, $userId]
            );
            if ($exists) return;

            // Delay vom ersten Step lesen
            $firstStep = $this->db->queryOne(
                "SELECT delay_hours FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC LIMIT 1",
                [$seq->id]
            );
            $delayH = max(0, (int)($firstStep->delay_hours ?? 0));

            $this->db->insert(
                "INSERT INTO email_sequence_enrollments
                    (sequence_id, user_id, webapp_id, current_step, status, next_send_at, enrolled_at)
                 VALUES (?, ?, ?, 0, 'active', DATE_ADD(NOW(), INTERVAL ? HOUR), NOW())",
                [$seq->id, $userId, $webappId, $delayH]
            );

            error_log("[ProductDelivery] Launch-Sequenz #{$seq->id} fuer User {$userId} aktiviert (Kurs {$courseId}, Delay {$delayH}h)");
        } catch (\Throwable $e) {
            error_log('[ProductDelivery] Launch-Sequenz-Enrollment fehlgeschlagen: ' . $e->getMessage());
        }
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

        // v1.1: Aus Launch-Sequenz austragen (damit nach Refund keine weiteren Mails kommen)
        try {
            $seq = $this->db->queryOne(
                "SELECT id FROM email_sequences
                 WHERE webapp_id = ? AND trigger_type = 'course_enrolled'
                   AND JSON_EXTRACT(trigger_config, '$.course_id') = ?",
                [$webappId, $courseId]
            );
            if ($seq) {
                $this->db->execute(
                    "UPDATE email_sequence_enrollments SET status = 'completed', completed_at = NOW() WHERE sequence_id = ? AND user_id = ? AND status = 'active'",
                    [$seq->id, $userId]
                );
            }
        } catch (\Throwable $e) {}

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

    /**
     * v1.2: Hebt users.access_level atomar und monoton auf das vom Kurs
     * geforderte Level an — ohne vorheriges Lesen (kein Read-Race). FIELD()
     * liefert den Rang (free=1, member=2, premium=3); das UPDATE greift nur,
     * wenn das Ziel-Level echt hoeher ist als das aktuelle. So kann ein
     * paralleler Prozess das Level nicht mehr faelschlich auf 'free' druecken.
     * Unbekannte/leere Level werden als 0 behandelt und nie herabgestuft.
     */
    private function upgradeAccessIfNeeded(int $userId, string $courseAccessLevel): void
    {
        $courseAccessLevel = trim($courseAccessLevel);
        // Nur echte Upgrade-Level anwenden; alles andere ignorieren.
        if (!in_array($courseAccessLevel, ['member', 'premium'], true)) {
            return;
        }
        $this->db->execute(
            "UPDATE users
                SET access_level = ?
              WHERE id = ?
                AND FIELD(?, 'free', 'member', 'premium')
                  > FIELD(COALESCE(NULLIF(access_level, ''), 'free'), 'free', 'member', 'premium')",
            [$courseAccessLevel, $userId, $courseAccessLevel]
        );
    }
}

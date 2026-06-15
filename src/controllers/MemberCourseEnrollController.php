<?php
/**
 * glulando.de — Member Course Enroll Controller v1.2
 * v1.2 15.06.2026: BUGFIX — enrollFree() lehnt jetzt Kurse mit
 *       points_unlock_cost > 0 ab (402). Vorher galt ein Kurs mit price=0 und
 *       ohne DS24 faelschlich als "gratis" und wurde per "kostenlos starten"
 *       verschenkt, obwohl er Punkte kosten sollte. Ein Punkte-Kurs ist NICHT
 *       gratis -> nur ueber redeemPoints() einloesbar.
 * v1.1 15.06.2026: + redeemPoints() — Kurs per Gamification-Punkten freischalten.
 *       Prueft courses.points_unlock_cost, zieht Punkte ab (type='spend'),
 *       legt course_enrollments mit source='points' an (dauerhaft).
 *       Analog zu SpacePaymentService::unlockByPoints.
 * v1.0: Self-Service Enrollment fuer GRATIS-Kurse (price = 0, kein DS24-Produkt).
 *
 * Routes:
 *   POST /api/v1/courses/{slug}/enroll          (Gratis)
 *   POST /api/v1/courses/{slug}/redeem-points   (Punkte-Eintausch)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\GamificationService;

class MemberCourseEnrollController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function enrollFree(array $params): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, price, points_unlock_cost, digistore_product_id
             FROM courses
             WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $price   = (float)$course->price;
        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
        $points  = (int)($course->points_unlock_cost ?? 0);

        // v1.2: Punkte-Kurs ist NICHT gratis -> Gratis-Enrollment verweigern.
        if ($points > 0) {
            Response::error(
                'Dieser Kurs wird mit Punkten freigeschaltet, nicht kostenlos.',
                402,
                ['requires_points' => $points]
            );
            return;
        }
        if ($price > 0 || $hasDs24) {
            Response::error('Dieser Kurs ist kostenpflichtig', 402);
            return;
        }

        // Bereits enrolled? → idempotent, einfach success zurueck
        $existing = $this->db->queryOne(
            "SELECT id, status FROM course_enrollments
             WHERE user_id = ? AND course_id = ? LIMIT 1",
            [$uid, (int)$course->id]
        );

        if ($existing) {
            if ((string)$existing->status !== 'active') {
                $this->db->execute(
                    "UPDATE course_enrollments SET status = 'active' WHERE id = ?",
                    [(int)$existing->id]
                );
            }
            Response::success(['enrolled' => true], 'Bereits eingeschrieben');
            return;
        }

        $this->db->execute(
            "INSERT INTO course_enrollments
                (user_id, course_id, webapp_id, source, status, enrolled_at, created_at)
             VALUES (?, ?, ?, 'free', 'active', NOW(), NOW())",
            [$uid, (int)$course->id, $wid]
        );

        Response::success(['enrolled' => true], 'Erfolgreich eingeschrieben');
    }

    /**
     * v1.1: Kurs mit Gamification-Punkten freischalten.
     * POST /api/v1/courses/{slug}/redeem-points
     */
    public function redeemPoints(array $params): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, points_unlock_cost
             FROM courses
             WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $cost = (int)($course->points_unlock_cost ?? 0);
        if ($cost <= 0) {
            Response::error('Dieser Kurs ist nicht \u{00FC}ber Punkte freischaltbar.', 422);
            return;
        }

        // Bereits aktiv eingeschrieben? -> idempotent
        $existing = $this->db->queryOne(
            "SELECT id, status FROM course_enrollments
             WHERE user_id = ? AND course_id = ? LIMIT 1",
            [$uid, (int)$course->id]
        );
        if ($existing && (string)$existing->status === 'active') {
            Response::error('Du hast diesen Kurs bereits.', 409);
            return;
        }

        // Punktestand via GamificationService (live aggregiert)
        $gam = new GamificationService();
        $profile = $gam->getProfile($wid, $uid);
        $balance = (int)($profile['balance'] ?? 0);
        if ($balance < $cost) {
            Response::error(
                "Nicht genug Punkte. Du hast {$balance}, ben\u{00F6}tigt werden {$cost}.",
                402,
                ['balance' => $balance, 'required' => $cost]
            );
            return;
        }

        // Punkte abziehen (type='spend')
        $this->db->insert(
            "INSERT INTO gamification_points
                (webapp_id, user_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, ?, 'spend', ?, 'course_unlock', ?)",
            [$wid, $uid, $cost, "Kurs freigeschaltet: {$course->title}", (int)$course->id]
        );
        $gam->updateLevel($wid, $uid);

        // Enrollment aktivieren (dauerhaft, source='points')
        if ($existing) {
            $this->db->execute(
                "UPDATE course_enrollments
                 SET status = 'active', source = 'points', enrolled_at = NOW()
                 WHERE id = ?",
                [(int)$existing->id]
            );
        } else {
            $this->db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, status, enrolled_at, created_at)
                 VALUES (?, ?, ?, 'points', 'active', NOW(), NOW())",
                [$uid, (int)$course->id, $wid]
            );
        }

        error_log("[MemberCourseEnroll] Punkte-Eintausch: User {$uid} \u{2192} Kurs {$course->id} (-{$cost} Pkt)");

        Response::success([
            'enrolled'     => true,
            'points_spent' => $cost,
            'remaining'    => $balance - $cost,
        ], 'Kurs freigeschaltet');
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = $u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0);
        $id = (int)$id;
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }
}

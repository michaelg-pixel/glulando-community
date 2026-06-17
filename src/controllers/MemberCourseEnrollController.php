<?php
/**
 * glulando.de — Member Course Enroll Controller v1.4
 * v1.4 16.06.2026: CROSS-COMMUNITY ENROLL via resolveCourseWid() — analog zu
 *       MemberCourseController v2.0. Der Slug wird zuerst in der aktiven Webapp
 *       gesucht; existiert er dort nicht, in den UEBRIGEN Communities des Users
 *       (user_community_memberships, neueste zuerst; Admin: jede published).
 *       Behebt den verbleibenden Bug: Die Sales-View eines Gratis-Kurses aus
 *       einer Zweit-Community wurde dank v2.0 zwar angezeigt, der Enroll-POST
 *       lief aber weiter im Subdomain-Kontext -> 404 "Kurs nicht gefunden" ->
 *       keine Enrollment. Jetzt findet der Enroll denselben Kurs wie die
 *       Anzeige. Unabhaengig von active_webapp_id und vom Frontend. Strikt
 *       membership-gated (kein Fremd-Enroll), fail-safe.
 * v1.3 16.06.2026: wid() akzeptierte optional ?webapp_id= (membership-gated).
 *       Bleibt als Fallback fuer myCourses-aehnliche Calls erhalten, ist aber
 *       fuer Enroll durch resolveCourseWid() ersetzt.
 * v1.2 15.06.2026: enrollFree() lehnt Kurse mit points_unlock_cost > 0 ab (402).
 * v1.1 15.06.2026: + redeemPoints() — Kurs per Gamification-Punkten freischalten.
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
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }
        // v1.4: Kurs-Community aufloesen (aktive Webapp -> sonst eigene Communities).
        $wid = $this->resolveCourseWid($slug, $uid);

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

        // Bereits enrolled? → idempotent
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
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));
        if ($slug === '') { Response::error('Slug fehlt', 400); return; }
        // v1.4: Kurs-Community aufloesen.
        $wid = $this->resolveCourseWid($slug, $uid);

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

    /**
     * v1.4: webapp_id fuer einen Kurs-Slug aufloesen — identische Logik wie
     * MemberCourseController::resolveCourseWid (v2.0), damit Anzeige und Enroll
     * IMMER denselben Kurs treffen.
     *   1. Aktive Webapp (wid()).
     *   2. Sonst: andere eigene Communities des Users (membership-gated),
     *      neueste Membership zuerst. Admin/Superadmin: jede published Webapp.
     * Fail-safe -> aktive Webapp.
     */
    private function resolveCourseWid(string $slug, int $uid): int
    {
        $active = $this->wid();
        $slug = trim($slug);
        if ($slug === '' || $uid <= 0) return $active;

        try {
            $here = $this->db->queryOne(
                "SELECT 1 AS ok FROM courses
                  WHERE webapp_id = ? AND slug = ? AND status = 'published' LIMIT 1",
                [$active, $slug]
            );
            if ($here) return $active;

            if ($this->isAdmin()) {
                $row = $this->db->queryOne(
                    "SELECT webapp_id FROM courses
                      WHERE slug = ? AND status = 'published'
                      ORDER BY (webapp_id = ?) DESC, id DESC LIMIT 1",
                    [$slug, $active]
                );
                return $row ? (int)$row->webapp_id : $active;
            }

            $row = $this->db->queryOne(
                "SELECT c.webapp_id
                   FROM courses c
                   JOIN user_community_memberships ucm
                     ON ucm.webapp_id = c.webapp_id AND ucm.user_id = ?
                  WHERE c.slug = ? AND c.status = 'published'
                  ORDER BY ucm.joined_at DESC, c.id DESC
                  LIMIT 1",
                [$uid, $slug]
            );
            return $row ? (int)$row->webapp_id : $active;
        } catch (\Throwable $e) {
            error_log('[MemberCourseEnroll] resolveCourseWid-Fehler Slug "' . $slug . '": ' . $e->getMessage());
            return $active;
        }
    }

    /**
     * Aktive Webapp (Subdomain-Default oder erlaubter ?webapp_id=-Override).
     */
    private function wid(): int
    {
        $default = (int)($GLOBALS['webapp_id'] ?? 0);

        $requested = (int)($_GET['webapp_id'] ?? 0);
        if ($requested > 0 && $requested !== $default && $this->userMayAccessWebapp($requested)) {
            return $requested;
        }

        if ($default <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $default;
    }

    private function userMayAccessWebapp(int $webappId): bool
    {
        if ($webappId <= 0) return false;
        if ($this->isAdmin()) return true;
        try {
            $u = $GLOBALS['auth_user'] ?? null;
            $uid = (int)($u->id ?? $u->sub ?? (is_array($u) ? ($u['id'] ?? $u['sub'] ?? 0) : 0));
            if ($uid <= 0) return false;
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM user_community_memberships
                  WHERE user_id = ? AND webapp_id = ? LIMIT 1",
                [$uid, $webappId]
            );
            return $row !== null;
        } catch (\Throwable $e) {
            error_log('[MemberCourseEnroll] Membership-Check-Fehler Webapp#' . $webappId . ': ' . $e->getMessage());
            return false;
        }
    }

    private function isAdmin(): bool
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return false;
        $role = $u->role ?? (is_array($u) ? ($u['role'] ?? '') : '');
        return in_array((string)$role, ['admin', 'superadmin'], true);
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

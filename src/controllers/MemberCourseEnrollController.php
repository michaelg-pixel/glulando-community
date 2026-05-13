<?php
/**
 * glulando.de — Member Course Enroll Controller v1.0
 *
 * Self-Service Enrollment fuer GRATIS-Kurse (price = 0, kein DS24-Produkt).
 * Bezahlte Kurse laufen weiterhin ueber Digistore24-IPN.
 *
 * Route: POST /api/v1/courses/{slug}/enroll
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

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
            "SELECT id, title, price, digistore_product_id
             FROM courses
             WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $price = (float)$course->price;
        $hasDs24 = trim((string)($course->digistore_product_id ?? '')) !== '';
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

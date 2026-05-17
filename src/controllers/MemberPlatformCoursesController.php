<?php
/**
 * glulando.de - MemberPlatformCoursesController v1.0
 *
 * Liefert sichtbare Plattform-Kurse fuer den eingeloggten Member +
 * Kauf-/Zugriffs-Status.
 *
 * Endpoints (alle /api/v1/courses/platform/*):
 *   GET /          - Liste sichtbarer Platform-Kurse + my_status
 *   GET /{id}      - Detail eines Platform-Kurses (nur wenn gekauft)
 *
 * Sichtbarkeitslogik:
 *   - platform_courses.status = 'published'
 *   - UND (visible_to_all_tenants = 1 ODER tenant in platform_course_visibility)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PlatformCourseService;

class MemberPlatformCoursesController
{
    private Database $db;
    private PlatformCourseService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new PlatformCourseService();
    }

    public function list(array $params): void
    {
        $uid = $this->uid();
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);

        // Sichtbare Plattform-Kurse: alle oder explizit fuer Tenant freigeschaltet
        $rows = $this->db->query(
            "SELECT pc.id, pc.title, pc.slug, pc.description, pc.sales_headline,
                    pc.thumbnail_url, pc.category, pc.price, pc.billing_type,
                    pc.digistore_product_id, pc.ds24_thankyou_url
             FROM platform_courses pc
             WHERE pc.status = 'published'
               AND (
                 pc.visible_to_all_tenants = 1
                 OR EXISTS (
                   SELECT 1 FROM platform_course_visibility pcv
                   WHERE pcv.platform_course_id = pc.id
                     AND pcv.webapp_id = ? AND pcv.enabled = 1
                 )
               )
             ORDER BY pc.sort_order ASC, pc.created_at DESC",
            [$wid]
        );

        $out = [];
        foreach ($rows as $c) {
            $hasAccess = $this->svc->hasAccess($uid, (int)$c->id);
            $enrollment = null;
            if ($hasAccess) {
                $enrollment = $this->db->queryOne(
                    "SELECT subscription_status, next_billing_at, billing_type, cancelled_at
                     FROM platform_course_enrollments
                     WHERE user_id = ? AND platform_course_id = ? AND status = 'active'
                     ORDER BY id DESC LIMIT 1",
                    [$uid, $c->id]
                );
            }

            $checkoutUrl = $c->digistore_product_id
                ? "https://www.digistore24.com/product/{$c->digistore_product_id}"
                : null;

            $out[] = [
                'id'                   => (int)$c->id,
                'title'                => $c->title,
                'slug'                 => $c->slug,
                'description'          => $c->description,
                'sales_headline'       => $c->sales_headline,
                'thumbnail_url'        => $c->thumbnail_url,
                'category'             => $c->category,
                'price'                => $c->price !== null ? (float)$c->price : null,
                'billing_type'         => $c->billing_type ?: 'one_time',
                'has_access'           => $hasAccess,
                'checkout_url'         => $checkoutUrl,
                'subscription_status'  => $enrollment->subscription_status ?? null,
                'next_billing_at'      => $enrollment->next_billing_at ?? null,
                'is_platform_course'   => true,
            ];
        }

        Response::success(['courses' => $out, 'total' => count($out)]);
    }

    public function detail(array $params): void
    {
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT * FROM platform_courses WHERE id = ? AND status = 'published'",
            [$id]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $hasAccess = $this->svc->hasAccess($uid, $id);
        if (!$hasAccess) {
            // Verweigerung mit Checkout-Hinweis
            Response::error('Zugang erforderlich', 402, [
                'has_access'   => false,
                'checkout_url' => $course->digistore_product_id
                    ? "https://www.digistore24.com/product/{$course->digistore_product_id}"
                    : null,
                'price'        => $course->price !== null ? (float)$course->price : null,
                'billing_type' => $course->billing_type ?: 'one_time',
            ]);
            return;
        }

        $enrollment = $this->db->queryOne(
            "SELECT id, subscription_status, next_billing_at, last_payment_at,
                    cancelled_at, billing_type, enrolled_at
             FROM platform_course_enrollments
             WHERE user_id = ? AND platform_course_id = ? AND status = 'active'
             ORDER BY id DESC LIMIT 1",
            [$uid, $id]
        );

        Response::success([
            'course'     => $course,
            'enrollment' => $enrollment,
            'has_access' => true,
        ]);
    }

    private function uid(): int
    {
        $u = (int)($GLOBALS['user_id'] ?? 0);
        if ($u <= 0) { Response::error('Nicht eingeloggt', 401); exit; }
        return $u;
    }
}

<?php
/**
 * glulando.de — Course Checkout Controller v1.2
 * v1.2: Fix redundante DB-Init in updateTier
 * v1.1: + digistore_product_id bei Tier-Erstellung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseCheckoutService;

class CourseCheckoutController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/admin/course-tiers */
    public function listTiers(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $svc = new CourseCheckoutService($wid);
        Response::success(['tiers' => $svc->getTiers()]);
    }

    /** POST /api/v1/admin/course-tiers */
    public function createTier(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $name  = trim($input['name'] ?? '');
        $price = (float)($input['price'] ?? 0);
        if (empty($name) || $price <= 0) { Response::error('Name und Preis erforderlich.', 422); return; }

        $dsProductId = trim($input['digistore_product_id'] ?? '') ?: null;
        $svc = new CourseCheckoutService($wid);
        $id = $svc->createTier($name, $price, $input['description'] ?? '', $dsProductId);

        Response::success(['tier_id' => $id], 'Preisstufe erstellt.');
    }

    /** PUT /api/v1/admin/course-tiers/{id} */
    public function updateTier(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $tierId = (int)($params['id'] ?? 0);
        if (!$tierId) { Response::error('Tier-ID erforderlich.', 422); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fields = []; $vals = [];

        if (isset($input['name'])) { $fields[] = 'name = ?'; $vals[] = trim($input['name']); }
        if (isset($input['price'])) { $fields[] = 'price_eur = ?'; $vals[] = (float)$input['price']; }
        if (isset($input['description'])) { $fields[] = 'description = ?'; $vals[] = $input['description']; }
        if (array_key_exists('digistore_product_id', $input)) { $fields[] = 'digistore_product_id = ?'; $vals[] = trim($input['digistore_product_id'] ?? '') ?: null; }
        if (isset($input['active'])) { $fields[] = 'active = ?'; $vals[] = (int)$input['active']; }

        if (empty($fields)) { Response::error('Keine Felder zum Aktualisieren.', 422); return; }

        $vals[] = $tierId; $vals[] = $wid;
        $this->db->execute("UPDATE course_price_tiers SET " . implode(', ', $fields) . " WHERE id = ? AND webapp_id = ?", $vals);

        Response::success(null, 'Preisstufe aktualisiert.');
    }

    /** POST /api/v1/admin/course-tiers/assign */
    public function assignTier(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int)($input['course_id'] ?? 0);
        $tierId  = (int)($input['tier_id'] ?? 0);
        if (!$courseId || !$tierId) { Response::error('course_id und tier_id erforderlich.', 422); return; }

        $svc = new CourseCheckoutService($wid);
        $ok = $svc->assignTier($courseId, $tierId);
        $ok ? Response::success(null, 'Zugeordnet.') : Response::error('Nicht gefunden.', 404);
    }

    /** POST /api/v1/admin/course-tiers/auto-assign */
    public function autoAssign(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $svc = new CourseCheckoutService($wid);
        $count = $svc->autoAssignTiers();
        Response::success(['assigned' => $count], "{$count} Kurse zugeordnet.");
    }

    /** POST /api/v1/course-checkout (Member oder Agent) */
    public function createCheckout(array $params): void
    {
        $user = $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courseId = (int)($input['course_id'] ?? 0);
        if (!$courseId) { Response::error('course_id erforderlich.', 422); return; }

        $svc = new CourseCheckoutService($wid);
        $url = $svc->generateCheckoutUrl($courseId, (int)$user->sub);

        if (!$url) {
            $enrolled = $this->db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$user->sub, $courseId]);
            if ($enrolled) {
                Response::success(['already_enrolled' => true, 'course_id' => $courseId], 'Bereits freigeschaltet.');
                return;
            }
            $course = $this->db->queryOne("SELECT access_level FROM courses WHERE id = ?", [$courseId]);
            if ($course && $course->access_level === 'free') {
                $this->db->insert("INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status, enrolled_at) VALUES (?, ?, ?, 'free', 'active', NOW())", [$user->sub, $courseId, $wid]);
                Response::success(['enrolled' => true, 'free' => true], 'Kostenlos freigeschaltet!');
                return;
            }
            Response::error('Checkout nicht moeglich.', 422);
            return;
        }

        Response::success(['checkout_url' => $url, 'course_id' => $courseId]);
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

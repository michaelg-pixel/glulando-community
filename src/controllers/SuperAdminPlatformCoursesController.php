<?php
/**
 * glulando.de - SuperAdminPlatformCoursesController v1.0
 *
 * Verwaltung der globalen Plattform-Kurse, die der SuperAdmin (Michael)
 * via Digistore24 an alle (oder ausgewaehlte) Tenants verkauft.
 *
 * Bietet komplettes CRUD + Sichtbarkeit pro Tenant.
 *
 * Endpoints (alle unter /api/v1/superadmin/platform-courses):
 *   GET    /                 - Liste aller Plattform-Kurse
 *   POST   /                 - Neuen Plattform-Kurs anlegen
 *   GET    /{id}             - Details + Visibility-Liste
 *   PATCH  /{id}             - Update Plattform-Kurs
 *   DELETE /{id}             - Loeschen
 *   POST   /{id}/visibility  - Tenants ein-/ausschalten
 *   GET    /stats            - Verkaufs-Stats (Enrollments + Revenue)
 *
 * Zugang: nur via RoleMiddleware::superadmin().
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminPlatformCoursesController
{
    private const BILLING_TYPES = ['one_time', 'monthly', 'yearly', 'lifetime'];
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function listCourses(array $params): void
    {
        $rows = $this->db->query(
            "SELECT pc.id, pc.title, pc.slug, pc.thumbnail_url, pc.category,
                    pc.price, pc.billing_type, pc.digistore_product_id,
                    pc.status, pc.visible_to_all_tenants, pc.sort_order,
                    pc.created_at,
                    (SELECT COUNT(*) FROM platform_course_visibility
                     WHERE platform_course_id = pc.id AND enabled = 1) AS tenant_count
             FROM platform_courses pc
             ORDER BY pc.sort_order ASC, pc.created_at DESC"
        );
        Response::success(['courses' => $rows]);
    }

    public function detail(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $course = $this->db->queryOne(
            "SELECT * FROM platform_courses WHERE id = ?",
            [$id]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $visibility = $this->db->query(
            "SELECT pcv.webapp_id, pcv.enabled, w.name AS webapp_name, w.subdomain
             FROM platform_course_visibility pcv
             JOIN webapps w ON w.id = pcv.webapp_id
             WHERE pcv.platform_course_id = ?
             ORDER BY w.name ASC",
            [$id]
        );

        Response::success([
            'course'        => $course,
            'visibility'    => $visibility,
            'allowed_types' => self::BILLING_TYPES,
        ]);
    }

    public function create(array $params): void
    {
        $in = $this->json();
        $title = trim((string)($in['title'] ?? ''));
        if (empty($title)) { Response::error('Titel erforderlich', 422); return; }

        $slug = $this->makeSlug($title);
        $id = $this->db->insert(
            "INSERT INTO platform_courses
                (title, slug, description, sales_headline, thumbnail_url, category,
                 price, billing_type, billing_period_days, digistore_product_id,
                 ds24_thankyou_url, external_player_url, status,
                 visible_to_all_tenants, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', 1, 0)",
            [
                $title,
                $slug,
                trim((string)($in['description'] ?? '')),
                trim((string)($in['sales_headline'] ?? '')),
                trim((string)($in['thumbnail_url'] ?? '')),
                trim((string)($in['category'] ?? '')),
                isset($in['price']) ? (float)$in['price'] : null,
                $this->validBillingType($in['billing_type'] ?? 'one_time'),
                isset($in['billing_period_days']) && (int)$in['billing_period_days'] > 0
                    ? (int)$in['billing_period_days'] : null,
                trim((string)($in['digistore_product_id'] ?? '')),
                trim((string)($in['ds24_thankyou_url'] ?? '')),
                trim((string)($in['external_player_url'] ?? '')),
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Plattform-Kurs angelegt', 201);
    }

    public function update(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM platform_courses WHERE id = ?", [$id])) {
            Response::error('Kurs nicht gefunden', 404); return;
        }

        $in = $this->json();
        $allowed = [
            'title','description','sales_headline','thumbnail_url','category',
            'price','billing_type','billing_period_days','digistore_product_id',
            'ds24_thankyou_url','external_player_url','status',
            'visible_to_all_tenants','sort_order',
        ];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if ($k === 'price') $v = $v !== null && $v !== '' ? (float)$v : null;
            elseif ($k === 'billing_period_days') $v = (int)$v > 0 ? (int)$v : null;
            elseif ($k === 'billing_type') $v = $this->validBillingType($v);
            elseif ($k === 'status') {
                if (!in_array($v, ['draft','published'], true)) continue;
            }
            elseif (in_array($k, ['visible_to_all_tenants','sort_order'], true)) $v = (int)$v;
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE platform_courses SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function delete(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $this->db->execute("DELETE FROM platform_course_visibility WHERE platform_course_id = ?", [$id]);
        $this->db->execute("DELETE FROM platform_courses WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    public function setVisibility(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM platform_courses WHERE id = ?", [$id])) {
            Response::error('Kurs nicht gefunden', 404); return;
        }
        $in = $this->json();
        $tenants = $in['tenants'] ?? null;
        if (!is_array($tenants)) { Response::error('Feld "tenants" muss Array sein', 422); return; }

        $this->db->execute("DELETE FROM platform_course_visibility WHERE platform_course_id = ?", [$id]);
        $inserted = 0;
        foreach ($tenants as $t) {
            $wid = (int)($t['webapp_id'] ?? 0);
            $enabled = (int)(bool)($t['enabled'] ?? true);
            if ($wid <= 0) continue;
            $this->db->insert(
                "INSERT INTO platform_course_visibility (platform_course_id, webapp_id, enabled)
                 VALUES (?, ?, ?)",
                [$id, $wid, $enabled]
            );
            $inserted++;
        }
        Response::success(['inserted' => $inserted], 'Sichtbarkeit aktualisiert');
    }

    public function stats(array $params): void
    {
        $rows = $this->db->query(
            "SELECT pc.id, pc.title, pc.price, pc.billing_type,
                    pc.digistore_product_id,
                    (SELECT COUNT(*) FROM course_enrollments ce
                     WHERE ce.order_id IS NOT NULL
                       AND ce.source = 'digistore24'
                       AND ce.course_id IN (
                           SELECT c.id FROM courses c
                           WHERE c.digistore_product_id = pc.digistore_product_id
                       )
                    ) AS enrollment_count
             FROM platform_courses pc
             WHERE pc.digistore_product_id IS NOT NULL AND pc.digistore_product_id != ''
             ORDER BY pc.sort_order ASC"
        );
        Response::success(['stats' => $rows]);
    }

    private function validBillingType(string $v): string
    {
        $v = strtolower(trim($v));
        return in_array($v, self::BILLING_TYPES, true) ? $v : 'one_time';
    }

    private function makeSlug(string $title): string
    {
        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $base = trim($base, '-');
        if ($base === '') $base = 'kurs';
        $slug = $base;
        $i = 2;
        while ($this->db->queryOne("SELECT id FROM platform_courses WHERE slug = ?", [$slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

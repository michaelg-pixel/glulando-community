<?php
/**
 * glulando.de — SuperAdminMemberCourseController v1.0 (2026-06-25)
 *
 * SuperAdmin-Verwaltung der Mitglieder-Kurse (tenant-loser /mitglied-Bereich
 * auf glulando.de). Arbeitet auf der GELEBTEN `courses`-Tabelle, fest auf der
 * Master-Webapp (webapp_id = 1, subdomain 'community'). Das ist DASSELBE
 * Datenmodell, das PlatformMemberAreaController + CourseThankYouController +
 * CoursePaymentService konsumieren — keine neue Tabelle, kein platform_courses.
 *
 * Spiegelt AdminCourseController (Kurs/Modul/Lektion CRUD), aber:
 *  - webapp_id IMMER 1 (statt $GLOBALS['webapp_id'])
 *  - kein Feature-Gate (SuperAdmin darf immer)
 *  - Auth/Gate via RoleMiddleware::superadmin() (in der Route)
 *
 * Routen: /api/v1/superadmin/member-courses/*
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminMemberCourseController
{
    private Database $db;
    private const WID = 1; // Master-Webapp (community.glulando.de) = /mitglied-Quelle

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ───────────────────────────────────────────────────────────────
    // Kurse
    // ───────────────────────────────────────────────────────────────
    public function listCourses(array $params): void
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.sales_headline,
                    c.thumbnail_url, c.price, c.category,
                    c.digistore_product_id, c.ds24_thankyou_url, c.status,
                    c.sort_order, c.created_at,
                    (SELECT COUNT(*) FROM course_enrollments
                     WHERE course_id = c.id AND status = 'active') AS enrollment_count,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count
             FROM courses c
             WHERE c.webapp_id = ?
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [self::WID]
        );
        Response::success(['courses' => $courses]);
    }

    public function courseDetail(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, category, digistore_product_id,
                    ds24_thankyou_url, status, created_at
             FROM courses WHERE id = ?",
            [$id]
        );

        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        $lessons = $this->db->query(
            "SELECT id, module_id, title, description, video_url, thumbnail_url,
                    sort_order, is_free_preview, drip_days, duration_seconds
             FROM course_videos WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$id]
        );

        foreach ($modules as $m) {
            $m->lessons = array_values(array_filter($lessons, fn($l) => (int)$l->module_id === (int)$m->id));
        }

        Response::success(['course' => $course, 'modules' => $modules]);
    }

    public function createCourse(array $params): void
    {
        $in = $this->json();
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') { Response::error('Titel erforderlich', 422); return; }
        if (isset($in['price']) && (float)$in['price'] < 0) { Response::error('Preis darf nicht negativ sein', 422); return; }

        $slug = $this->makeSlug($title);
        $id = $this->db->insert(
            "INSERT INTO courses
                (webapp_id, title, slug, description, sales_headline, sales_bullets,
                 thumbnail_url, price, category, digistore_product_id, ds24_thankyou_url,
                 payment_provider, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'digistore', 'draft', NOW())",
            [
                self::WID,
                $title,
                $slug,
                trim((string)($in['description'] ?? '')),
                trim((string)($in['sales_headline'] ?? '')),
                isset($in['sales_bullets']) ? json_encode($in['sales_bullets']) : null,
                trim((string)($in['thumbnail_url'] ?? '')),
                (float)($in['price'] ?? 0),
                (mb_substr(trim((string)($in['category'] ?? '')), 0, 100) ?: null),
                trim((string)($in['digistore_product_id'] ?? '')),
                trim((string)($in['ds24_thankyou_url'] ?? '')),
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Kurs angelegt', 201);
    }

    public function updateCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','sales_headline','sales_bullets','thumbnail_url',
                    'price','category','digistore_product_id','ds24_thankyou_url','status','sort_order'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if ($k === 'sales_bullets') $v = json_encode($v);
            elseif ($k === 'price') $v = (float)$v;
            elseif ($k === 'sort_order') $v = (int)$v;
            elseif ($k === 'category') $v = (mb_substr(trim((string)$v), 0, 100) ?: null);
            elseif ($k === 'status') {
                if (!in_array($v, ['draft','published'], true)) continue;
            }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE courses SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteCourse(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($id)) { Response::error('Kurs nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Module
    // ───────────────────────────────────────────────────────────────
    public function createModule(array $params): void
    {
        $courseId = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($courseId)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = $this->json();
        if (trim((string)($in['title'] ?? '')) === '') { Response::error('Titel erforderlich', 422); return; }

        $dripType = $in['drip_type'] ?? 'immediate';
        if (!in_array($dripType, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) {
            $dripType = 'immediate';
        }
        $fixedDate = $this->validDatetime($in['fixed_unlock_date'] ?? null);

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_modules WHERE course_id = ?", [$courseId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        $id = $this->db->insert(
            "INSERT INTO course_modules (course_id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [$courseId, trim($in['title']), trim((string)($in['description'] ?? '')),
             $sortOrder, $dripType, (int)($in['drip_days'] ?? 0), $fixedDate]
        );
        Response::success(['id' => $id], 'Modul angelegt', 201);
    }

    public function updateModule(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id)) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','sort_order','drip_type','drip_days','fixed_unlock_date'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'drip_type' && !in_array($v, ['immediate','days_after_enrollment','days_after_previous','fixed_date'], true)) continue;
            elseif ($k === 'fixed_unlock_date') $v = $this->validDatetime($v);
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_modules SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteModule(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsModule($id)) { Response::error('Modul nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_modules WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Lektionen
    // ───────────────────────────────────────────────────────────────
    public function createLesson(array $params): void
    {
        $moduleId = (int)($params['id'] ?? 0);
        $mod = $this->db->queryOne(
            "SELECT m.id, m.course_id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ?",
            [$moduleId, self::WID]
        );
        if (!$mod) { Response::error('Modul nicht gefunden', 404); return; }

        $in = $this->json();
        if (trim((string)($in['title'] ?? '')) === '') { Response::error('Titel erforderlich', 422); return; }

        $next = $this->db->queryOne("SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM course_videos WHERE module_id = ?", [$moduleId]);
        $sortOrder = isset($in['sort_order']) ? (int)$in['sort_order'] : (int)$next->n;

        $id = $this->db->insert(
            "INSERT INTO course_videos
                (course_id, module_id, title, description, video_url, thumbnail_url,
                 sort_order, is_free_preview, drip_days)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [(int)$mod->course_id, $moduleId, trim($in['title']),
             trim((string)($in['description'] ?? '')),
             trim((string)($in['video_url'] ?? '')),
             trim((string)($in['thumbnail_url'] ?? '')),
             $sortOrder,
             (int)(bool)($in['is_free_preview'] ?? false),
             (int)($in['drip_days'] ?? 0)]
        );
        Response::success(['id' => $id], 'Lektion angelegt', 201);
    }

    public function updateLesson(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id)) { Response::error('Lektion nicht gefunden', 404); return; }

        $in = $this->json();
        $allowed = ['title','description','video_url','thumbnail_url','sort_order',
                    'is_free_preview','drip_days','module_id'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];
            if (in_array($k, ['sort_order','drip_days'], true)) $v = (int)$v;
            elseif ($k === 'is_free_preview') $v = (int)(bool)$v;
            elseif ($k === 'module_id') {
                $v = $this->validTargetModule($id, $v);
                if ($v === null) continue; // ungueltig -> ignorieren
            }
            else $v = trim((string)$v);
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE course_videos SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function deleteLesson(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$this->ownsLesson($id)) { Response::error('Lektion nicht gefunden', 404); return; }
        $this->db->execute("DELETE FROM course_videos WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    private function validTargetModule(int $lessonId, $moduleId): ?int
    {
        $mid = (int)$moduleId;
        if ($mid <= 0) return null;
        $r = $this->db->queryOne(
            "SELECT m.id FROM course_modules m
             JOIN courses c ON c.id = m.course_id
             JOIN course_videos v ON v.course_id = c.id
             WHERE m.id = ? AND v.id = ? AND c.webapp_id = ?
             LIMIT 1",
            [$mid, $lessonId, self::WID]
        );
        return $r ? $mid : null;
    }

    private function validDatetime($v): ?string
    {
        if ($v === null || $v === '') return null;
        $ts = strtotime((string)$v);
        if ($ts === false) return null;
        return date('Y-m-d H:i:s', $ts);
    }

    private function ownsCourse(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$id, self::WID]) !== null;
    }

    private function ownsModule(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne(
            "SELECT m.id FROM course_modules m JOIN courses c ON c.id = m.course_id
             WHERE m.id = ? AND c.webapp_id = ?",
            [$id, self::WID]
        ) !== null;
    }

    private function ownsLesson(int $id): bool
    {
        if ($id <= 0) return false;
        return $this->db->queryOne(
            "SELECT v.id FROM course_videos v JOIN courses c ON c.id = v.course_id
             WHERE v.id = ? AND c.webapp_id = ?",
            [$id, self::WID]
        ) !== null;
    }

    private function makeSlug(string $title): string
    {
        $base = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title));
        $base = trim($base, '-');
        if ($base === '') $base = 'kurs';
        $slug = $base;
        $i = 2;
        while ($this->db->queryOne("SELECT id FROM courses WHERE webapp_id = ? AND slug = ?", [self::WID, $slug])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}

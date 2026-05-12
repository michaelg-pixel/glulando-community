<?php
/**
 * glulando.de — Member Course Controller v1.0
 *
 * Member-seitige Endpoints fuer Videokurse:
 *  - Grid-Uebersicht aller veroeffentlichten Kurse + Bundles
 *  - Detail-/Verkaufsseite mit Vorschau-Video
 *  - Player (Modul/Lektionen-Struktur, nur fuer Kaeufer)
 *  - Fortschritts-Tracking
 *
 * Wiederverwendung: courses, course_modules, course_videos, course_bundles,
 *   course_enrollments, course_progress (alle existieren).
 *
 * Endpoints (alle unter /api/v1, AuthMiddleware):
 *   GET  /courses                          — Grid (publizierte Kurse + Bundles)
 *   GET  /courses/{slug}                   — Detail (Verkaufsseite + Modul-Outline)
 *   GET  /courses/{slug}/player            — Player-Daten (nur fuer Kaeufer)
 *   GET  /courses/my/progress              — Eigene Fortschritte
 *   POST /courses/lessons/{id}/complete    — Lektion abschliessen (+ Punkte)
 *   POST /courses/lessons/{id}/uncomplete  — Abschluss zuruecknehmen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberCourseController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ───────────────────────────────────────────────────────────────
    // Grid-Uebersicht
    // ───────────────────────────────────────────────────────────────
    public function listCourses(array $params): void
    {
        $wid = $this->wid();
        $uid = $this->uid();

        $courses = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.description, c.sales_headline,
                    c.thumbnail_url, c.price, c.digistore_product_id,
                    c.ds24_thankyou_url, c.created_at,
                    (SELECT COUNT(*) FROM course_modules WHERE course_id = c.id) AS module_count,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS lesson_count,
                    (SELECT id FROM course_enrollments
                     WHERE course_id = c.id AND user_id = ? AND status = 'active' LIMIT 1) AS enrollment_id
             FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.sort_order ASC, c.created_at DESC",
            [$uid, $wid]
        );

        // Fortschritt pro gekauftem Kurs berechnen
        foreach ($courses as $c) {
            $c->has_access = !empty($c->enrollment_id);
            $c->progress_pct = $c->has_access ? $this->calcProgress((int)$c->id, $uid) : 0;
        }

        $bundles = $this->db->query(
            "SELECT id, name AS title, slug, description, courses, bundle_price AS price,
                    digistore_product_id, ds24_thankyou_url
             FROM course_bundles WHERE webapp_id = ? AND active = 1
             ORDER BY created_at DESC",
            [$wid]
        );

        Response::success(['courses' => $courses, 'bundles' => $bundles]);
    }

    // ───────────────────────────────────────────────────────────────
    // Detail (Verkaufsseite)
    // ───────────────────────────────────────────────────────────────
    public function getCourse(array $params): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, sales_headline, sales_bullets,
                    thumbnail_url, price, digistore_product_id, ds24_thankyou_url, created_at
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        // Zugriff pruefen
        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        $course->has_access = $enrollment !== null;

        // Modul-Outline (immer sichtbar, auch ohne Kauf)
        $modules = $this->db->query(
            "SELECT id, title, sort_order,
                    (SELECT COUNT(*) FROM course_videos WHERE module_id = m.id) AS lesson_count
             FROM course_modules m WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        // Vorschau-Video: erste Lektion mit is_free_preview = 1
        $preview = $this->db->queryOne(
            "SELECT v.id, v.title, v.video_url, v.thumbnail_url
             FROM course_videos v JOIN course_modules m ON m.id = v.module_id
             WHERE v.course_id = ? AND v.is_free_preview = 1
             ORDER BY m.sort_order ASC, v.sort_order ASC LIMIT 1",
            [$course->id]
        );

        Response::success([
            'course'       => $course,
            'modules'      => $modules,
            'preview'      => $preview,
        ]);
    }

    // ───────────────────────────────────────────────────────────────
    // Player (nur fuer Kaeufer)
    // ───────────────────────────────────────────────────────────────
    public function getPlayer(array $params): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));

        $course = $this->db->queryOne(
            "SELECT id, title, slug, description, thumbnail_url
             FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        // Zugriff Pflicht
        $enrollment = $this->db->queryOne(
            "SELECT id, enrolled_at FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        if (!$enrollment) { Response::error('Kein Zugriff. Bitte erst kaufen.', 403); return; }

        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$course->id]
        );

        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds,
                    (SELECT 1 FROM course_progress
                     WHERE lesson_id = v.id AND user_id = ? LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $course->id]
        );

        $enrolledAt = strtotime((string)$enrollment->enrolled_at);
        $now = time();

        // Drip-Logik pro Modul + Lektion
        $prevModuleUnlockedAt = $enrolledAt;
        foreach ($modules as $m) {
            $unlockAt = $this->moduleUnlockTimestamp($m, $enrolledAt, $prevModuleUnlockedAt);
            $m->unlocked   = $unlockAt <= $now;
            $m->unlock_at  = $unlockAt > $now ? date('c', $unlockAt) : null;
            $m->lessons    = [];
            $prevModuleUnlockedAt = $unlockAt;

            foreach ($lessons as $l) {
                if ((int)$l->module_id !== (int)$m->id) continue;
                $lessonUnlock = $unlockAt + ((int)$l->drip_days * 86400);
                $l->unlocked  = $m->unlocked && $lessonUnlock <= $now;
                $l->unlock_at = $lessonUnlock > $now ? date('c', $lessonUnlock) : null;
                $l->completed = !empty($l->completed);
                $m->lessons[] = $l;
            }
        }

        $progressPct = $this->calcProgress((int)$course->id, $uid);

        Response::success([
            'course'        => $course,
            'modules'       => $modules,
            'enrolled_at'   => $enrollment->enrolled_at,
            'progress_pct'  => $progressPct,
        ]);
    }

    // ───────────────────────────────────────────────────────────────
    // Fortschritt
    // ───────────────────────────────────────────────────────────────
    public function myProgress(array $params): void
    {
        $uid = $this->uid();
        $wid = $this->wid();

        $rows = $this->db->query(
            "SELECT c.id, c.title, c.slug, c.thumbnail_url,
                    (SELECT COUNT(*) FROM course_videos WHERE course_id = c.id) AS total,
                    (SELECT COUNT(*) FROM course_progress cp
                     JOIN course_videos v ON v.id = cp.lesson_id
                     WHERE cp.user_id = ? AND v.course_id = c.id) AS done
             FROM course_enrollments e
             JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.status = 'active' AND c.webapp_id = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, $uid, $wid]
        );

        foreach ($rows as $r) {
            $r->progress_pct = (int)$r->total > 0 ? (int)round((int)$r->done / (int)$r->total * 100) : 0;
        }

        Response::success(['progress' => $rows]);
    }

    public function markComplete(array $params): void
    {
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        // Zugriff pruefen
        $lesson = $this->db->queryOne(
            "SELECT v.id, v.course_id FROM course_videos v
             WHERE v.id = ? AND EXISTS (
                 SELECT 1 FROM course_enrollments
                 WHERE course_id = v.course_id AND user_id = ? AND status = 'active'
             )",
            [$id, $uid]
        );
        if (!$lesson) { Response::error('Kein Zugriff auf Lektion', 403); return; }

        $this->db->execute(
            "INSERT IGNORE INTO course_progress (user_id, lesson_id, completed_at)
             VALUES (?, ?, NOW())",
            [$uid, $id]
        );

        $pct = $this->calcProgress((int)$lesson->course_id, $uid);
        Response::success(['progress_pct' => $pct], 'Lektion abgeschlossen');
    }

    public function markIncomplete(array $params): void
    {
        $uid = $this->uid();
        $id  = (int)($params['id'] ?? 0);

        $this->db->execute(
            "DELETE FROM course_progress WHERE user_id = ? AND lesson_id = ?",
            [$uid, $id]
        );
        Response::success(null, 'Zurueckgesetzt');
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    private function calcProgress(int $courseId, int $uid): int
    {
        $total = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$courseId]);
        $totalN = (int)($total->n ?? 0);
        if ($totalN === 0) return 0;
        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM course_progress cp
             JOIN course_videos v ON v.id = cp.lesson_id
             WHERE cp.user_id = ? AND v.course_id = ?",
            [$uid, $courseId]
        );
        return (int)round((int)($done->n ?? 0) / $totalN * 100);
    }

    private function moduleUnlockTimestamp(object $m, int $enrolledAt, int $prevModuleUnlockedAt): int
    {
        $days = (int)($m->drip_days ?? 0);
        switch ($m->drip_type ?? 'immediate') {
            case 'days_after_enrollment': return $enrolledAt + $days * 86400;
            case 'days_after_previous':   return $prevModuleUnlockedAt + $days * 86400;
            case 'fixed_date':            return $enrolledAt; // TODO: separate Spalte fuer Datum
            case 'immediate':
            default:                      return $enrolledAt;
        }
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

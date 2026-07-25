<?php
/**
 * glulando.de — Admin Course Schedule Controller v1.1
 *
 * Zeitgesteuertes Veroeffentlichen von Kursen UND Bundles.
 * Admin setzt courses.publish_at bzw. course_bundles.publish_at (DATETIME) —
 * der Cron (course-queue-runner.php :: runCourseScheduledPublish, minutely)
 * schaltet zum Termin live:
 *   Kurs   : status='draft' -> 'published' (+ "Neuer Kurs"-Push)
 *   Bundle : active=0 -> 1
 *
 * v1.1 25.07.2026: + Bundle-Support (listSchedules liefert beide Typen,
 *      setBundleSchedule fuer course_bundles).
 *
 * Bewusst als eigener Controller, um AdminCourseController (gross) nicht
 * anzufassen. Endpoints:
 *   GET  /api/v1/admin/courses/schedule                -> Kurse + Bundles
 *   POST /api/v1/admin/courses/{id}/schedule           -> {publish_at|null}
 *   POST /api/v1/admin/courses/bundles/{id}/schedule   -> {publish_at|null}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminCourseScheduleController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** Alle geplanten Kurse + Bundles dieser Community */
    public function listSchedules(array $params): void
    {
        $wid = $this->wid();

        $courses = $this->db->query(
            "SELECT id, title, status, publish_at
             FROM courses
             WHERE webapp_id = ? AND publish_at IS NOT NULL
             ORDER BY publish_at ASC",
            [$wid]
        );

        $bundles = $this->db->query(
            "SELECT id, name AS title, active, publish_at
             FROM course_bundles
             WHERE webapp_id = ? AND publish_at IS NOT NULL
             ORDER BY publish_at ASC",
            [$wid]
        );

        Response::success([
            'schedules'        => $courses ?: [],
            'bundle_schedules' => $bundles ?: [],
        ]);
    }

    /**
     * Kurs-Termin setzen oder entfernen.
     * Body: {"publish_at": "2026-08-01T10:00"} planen | {"publish_at": null} loeschen
     */
    public function setSchedule(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $row = $this->db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$row) { Response::error('Kurs nicht gefunden', 404); return; }

        $raw = $this->rawInput();

        if ($this->isClear($raw)) {
            $this->db->execute("UPDATE courses SET publish_at = NULL WHERE id = ?", [$id]);
            Response::success(['publish_at' => null], 'Planung entfernt');
            return;
        }

        $ts = $this->parseFuture($raw);
        if ($ts === null) return; // Response bereits gesendet

        $dt = date('Y-m-d H:i:s', $ts);
        // Geplanter Kurs muss bis dahin Entwurf sein, sonst waere er schon live.
        $this->db->execute(
            "UPDATE courses SET publish_at = ?, status = 'draft' WHERE id = ?",
            [$dt, $id]
        );

        Response::success(
            ['publish_at' => $dt],
            'Veroeffentlichung geplant fuer ' . date('d.m.Y H:i', $ts) . ' Uhr'
        );
    }

    /** Bundle-Termin setzen oder entfernen (course_bundles.active) */
    public function setBundleSchedule(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $row = $this->db->queryOne(
            "SELECT id FROM course_bundles WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }

        $raw = $this->rawInput();

        if ($this->isClear($raw)) {
            $this->db->execute("UPDATE course_bundles SET publish_at = NULL WHERE id = ?", [$id]);
            Response::success(['publish_at' => null], 'Planung entfernt');
            return;
        }

        $ts = $this->parseFuture($raw);
        if ($ts === null) return;

        $dt = date('Y-m-d H:i:s', $ts);
        // Bis zum Termin inaktiv (Entwurf).
        $this->db->execute(
            "UPDATE course_bundles SET publish_at = ?, active = 0 WHERE id = ?",
            [$dt, $id]
        );

        Response::success(
            ['publish_at' => $dt],
            'Veroeffentlichung geplant fuer ' . date('d.m.Y H:i', $ts) . ' Uhr'
        );
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────

    /** Rohwert publish_at aus dem Request-Body */
    private function rawInput()
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        return $in['publish_at'] ?? null;
    }

    private function isClear($raw): bool
    {
        return $raw === null || $raw === '' || $raw === false;
    }

    /** Validiert Datum + Zukunft. Gibt Timestamp zurueck oder null (+ Fehler-Response). */
    private function parseFuture($raw): ?int
    {
        $ts = strtotime((string)$raw);
        if ($ts === false) { Response::error('Ungueltiges Datum', 422); return null; }
        if ($ts <= time())  { Response::error('Der Termin muss in der Zukunft liegen', 422); return null; }
        return $ts;
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }
}

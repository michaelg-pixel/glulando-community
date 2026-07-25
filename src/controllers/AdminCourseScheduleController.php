<?php
/**
 * glulando.de — Admin Course Schedule Controller v1.0
 *
 * Zeitgesteuertes Veroeffentlichen von Kursen.
 * Admin setzt courses.publish_at (DATETIME) — der Cron
 * (course-queue-runner.php :: runCourseScheduledPublish, minutely) setzt
 * status='draft' -> 'published', sobald publish_at erreicht ist, und feuert
 * die "Neuer Kurs"-Push (ContentNotificationService).
 *
 * Bewusst als eigener Controller, um AdminCourseController (gross) nicht
 * anzufassen. Endpoints:
 *   GET  /api/v1/admin/courses/schedule        -> alle geplanten Kurse
 *   POST /api/v1/admin/courses/{id}/schedule   -> {publish_at: "..."|null}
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

    /** Liste: id -> publish_at (nur Kurse mit gesetztem Termin) */
    public function listSchedules(array $params): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, title, status, publish_at
             FROM courses
             WHERE webapp_id = ? AND publish_at IS NOT NULL
             ORDER BY publish_at ASC",
            [$wid]
        );
        Response::success(['schedules' => $rows ?: []]);
    }

    /**
     * Termin setzen oder entfernen.
     * Body: {"publish_at": "2026-08-01T10:00"}  -> planen
     *       {"publish_at": null}                -> Planung entfernen
     */
    public function setSchedule(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, status FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $in  = json_decode(file_get_contents('php://input'), true) ?: [];
        $raw = $in['publish_at'] ?? null;

        // Planung entfernen
        if ($raw === null || $raw === '' || $raw === false) {
            $this->db->execute("UPDATE courses SET publish_at = NULL WHERE id = ?", [$id]);
            Response::success(['publish_at' => null], 'Planung entfernt');
            return;
        }

        $ts = strtotime((string)$raw);
        if ($ts === false) { Response::error('Ungueltiges Datum', 422); return; }
        if ($ts <= time())  { Response::error('Der Termin muss in der Zukunft liegen', 422); return; }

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

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }
}

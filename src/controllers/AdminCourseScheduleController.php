<?php
/**
 * glulando.de — Admin Course Schedule Controller v1.2
 *
 * Zeitgesteuertes Veroeffentlichen von Kursen UND Bundles.
 * Admin setzt courses.publish_at bzw. course_bundles.publish_at (DATETIME) —
 * der Cron (course-queue-runner.php :: runCourseScheduledPublish, minutely)
 * schaltet zum Termin live:
 *   Kurs   : status='draft' -> 'published' (+ "Neuer Kurs"-Push)
 *   Bundle : active=0 -> 1
 *
 * v1.2 31.07.2026: TIMEZONE-FIX. Der Runner vergleicht publish_at <= NOW(),
 *      und MySQL laeuft auf UTC (NOW() == UTC_TIMESTAMP()). Gespeichert wurde
 *      bisher aber date() = PHP-Default-TZ Europe/Berlin -> der Termin lag im
 *      Sommer 2h in der Zukunft, der Kurs ging 2h ZU SPAET live. Ab jetzt:
 *      - Speichern  : gmdate() (UTC, wie ScheduledPostController v3.2 /
 *                     CommunityCampaignController v1.5)
 *      - Anzeigen   : listSchedules() rechnet UTC -> Lokalzeit zurueck,
 *                     damit das Frontend unveraendert weiterlaeuft
 *      - Meldungen  : weiterhin Lokalzeit (date())
 *      Migration: nicht noetig, zum Zeitpunkt des Fixes gab es keine
 *      offenen publish_at-Eintraege (Kurse + Bundles je 0 Zeilen).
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
            // v1.2: DB haelt UTC, Frontend erwartet Lokalzeit.
            'schedules'        => $this->toLocalRows($courses ?: []),
            'bundle_schedules' => $this->toLocalRows($bundles ?: []),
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

        // v1.2: UTC in die DB, Lokalzeit zurueck an das Frontend.
        $this->db->execute(
            "UPDATE courses SET publish_at = ?, status = 'draft' WHERE id = ?",
            [gmdate('Y-m-d H:i:s', $ts), $id]
        );

        Response::success(
            ['publish_at' => date('Y-m-d H:i:s', $ts)],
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

        // v1.2: UTC in die DB. Bis zum Termin inaktiv (Entwurf).
        $this->db->execute(
            "UPDATE course_bundles SET publish_at = ?, active = 0 WHERE id = ?",
            [gmdate('Y-m-d H:i:s', $ts), $id]
        );

        Response::success(
            ['publish_at' => date('Y-m-d H:i:s', $ts)],
            'Veroeffentlichung geplant fuer ' . date('d.m.Y H:i', $ts) . ' Uhr'
        );
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────

    /**
     * v1.2: publish_at der gelieferten Zeilen von UTC auf Lokalzeit drehen.
     * Fail-silent: laesst den Originalwert stehen, wenn er nicht parsebar ist.
     */
    private function toLocalRows(array $rows): array
    {
        foreach ($rows as $r) {
            if (!isset($r->publish_at) || !$r->publish_at) continue;
            $ts = strtotime((string)$r->publish_at . ' UTC');
            if ($ts) $r->publish_at = date('Y-m-d H:i:s', $ts);
        }
        return $rows;
    }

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

<?php
/**
 * glulando.de — MemberCourseStructure v1.0 (10.08.2026)
 *
 * Kurs-Struktur (Module, Lektionen, Drip, Fortschritt, Coach) fuer den
 * Mitgliederbereich. Ausgelagert aus PlatformMemberAreaController v1.15,
 * damit die Controller-Datei wieder unter die 300-Zeilen-Grenze passt.
 * Logik 1:1 uebernommen — inkl. v1.14 (Lektion-Buttons aus course_videos.
 * buttons) und der Drip-Berechnung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberCourseStructure
{
    private const MASTER_WEBAPP_ID = 1;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * @return array{0: array, 1: array} [$modules (mit ->lessons), $lessonsFlat]
     */
    public function load(int $courseId, int $uid, int $enrolledAt): array
    {
        $modules = $this->db->query(
            "SELECT id, title, description, sort_order, drip_type, drip_days, fixed_unlock_date
             FROM course_modules WHERE course_id = ? ORDER BY sort_order ASC, id ASC",
            [$courseId]
        );

        $lessons = $this->db->query(
            "SELECT v.id, v.module_id, v.title, v.description, v.video_url,
                    v.thumbnail_url, v.sort_order, v.is_free_preview, v.drip_days,
                    v.duration_seconds, v.buttons,
                    (SELECT 1 FROM course_progress
                     WHERE video_id = CAST(v.id AS CHAR) COLLATE utf8mb4_general_ci
                       AND user_id = ? AND course_id = ? AND completed = 1 LIMIT 1) AS completed
             FROM course_videos v
             WHERE v.course_id = ? ORDER BY v.sort_order ASC, v.id ASC",
            [$uid, $courseId, $courseId]
        );

        // Lektion-Buttons (JSON) dekodieren. Nur Eintraege mit url. Fehlertolerant.
        foreach ($lessons as $l) {
            $btns = [];
            if (!empty($l->buttons)) {
                $dec = is_string($l->buttons) ? json_decode($l->buttons, true) : (array)$l->buttons;
                if (is_array($dec)) {
                    foreach ($dec as $b) {
                        if (!is_array($b)) continue;
                        $url   = trim((string)($b['url'] ?? ''));
                        $label = trim((string)($b['label'] ?? ''));
                        if ($url !== '') $btns[] = ['url' => $url, 'label' => ($label !== '' ? $label : 'Mehr erfahren')];
                    }
                }
            }
            $l->buttons = $btns;
        }

        $now = time();
        $prevUnlock = $enrolledAt;
        foreach ($modules as $m) {
            $unlockAt = $this->moduleUnlock($m, $enrolledAt, $prevUnlock);
            $m->unlocked  = $unlockAt <= $now;
            $m->unlock_at = $unlockAt > $now ? date('c', $unlockAt) : null;
            $m->lessons   = [];
            $prevUnlock = $unlockAt;
            foreach ($lessons as $l) {
                if ((int)$l->module_id !== (int)$m->id) continue;
                $lUnlock = $unlockAt + ((int)$l->drip_days * 86400);
                $l->unlocked  = $m->unlocked && $lUnlock <= $now;
                $l->unlock_at = $lUnlock > $now ? date('c', $lUnlock) : null;
                $l->completed = !empty($l->completed);
                $m->lessons[] = $l;
            }
        }
        return [$modules, $lessons];
    }

    /** Erste freigeschaltete, noch offene Lektion (sonst erste freigeschaltete). */
    public function nextLesson(array $modules): ?object
    {
        foreach ($modules as $m) {
            foreach ($m->lessons as $l) {
                if ($l->unlocked && !$l->completed) { $l->module_title = $m->title; return $l; }
            }
        }
        foreach ($modules as $m) {
            foreach ($m->lessons as $l) {
                if ($l->unlocked) { $l->module_title = $m->title; return $l; }
            }
        }
        return null;
    }

    /** Modul-Kennzahlen (Dauer, erledigt, Prozent) fuer die Uebersicht. */
    public function decorateModules(array $modules): void
    {
        foreach ($modules as $m) {
            $total = count($m->lessons);
            $done  = 0; $dur = 0;
            foreach ($m->lessons as $l) {
                if ($l->completed) $done++;
                $dur += (int)($l->duration_seconds ?? 0);
            }
            $m->lesson_total = $total;
            $m->lesson_done  = $done;
            $m->duration_min = (int)round($dur / 60);
            $m->progress_pct = $total > 0 ? (int)round($done / $total * 100) : 0;
        }
    }

    public function progressPct(int $courseId, int $uid): int
    {
        $total = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$courseId]);
        $totalN = (int)($total->n ?? 0);
        if ($totalN === 0) return 0;
        $done = $this->db->queryOne(
            "SELECT COUNT(*) AS n FROM course_progress
             WHERE user_id = ? AND course_id = ? AND completed = 1",
            [$uid, $courseId]
        );
        return (int)round((int)($done->n ?? 0) / $totalN * 100);
    }

    public function coach(): object
    {
        $row = $this->db->queryOne(
            "SELECT coach_display_name, coach_headline, coach_bio, coach_avatar_url,
                    coach_profile_visible, primary_color, name
             FROM webapps WHERE id = ?",
            [self::MASTER_WEBAPP_ID]
        );
        return (object)[
            'name'     => $row->coach_display_name ?? 'Dein Coach',
            'headline' => $row->coach_headline ?? '',
            'bio'      => $row->coach_bio ?? '',
            'avatar'   => $row->coach_avatar_url ?? '',
            'visible'  => (int)($row->coach_profile_visible ?? 1) === 1,
            'color'    => $row->primary_color ?: '#4f46e5',
        ];
    }

    private function moduleUnlock(object $m, int $enrolledAt, int $prevUnlock): int
    {
        $days = (int)($m->drip_days ?? 0);
        switch ($m->drip_type ?? 'immediate') {
            case 'days_after_enrollment': return $enrolledAt + $days * 86400;
            case 'days_after_previous':   return $prevUnlock + $days * 86400;
            case 'fixed_date':
                $fixed = $m->fixed_unlock_date ?? null;
                if ($fixed) { $ts = strtotime((string)$fixed); if ($ts !== false) return $ts; }
                return $enrolledAt;
            default: return $enrolledAt;
        }
    }
}

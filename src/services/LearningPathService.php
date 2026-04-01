<?php
/**
 * glulando.de — Learning Path Service v1.0
 * Feature 6: KI-Lernpfad — personalisierte Kurs/Lektion-Empfehlungen
 * Analysiert course_progress und empfiehlt den naechsten optimalen Schritt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LearningPathService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Naechste empfohlene Lektion/Kurs fuer einen Member */
    public function getNextStep(int $wid, int $userId): ?array
    {
        // 1) Angefangene aber nicht fertige Kurse (hoechste Prioritaet)
        $inProgress = $this->db->query(
            "SELECT c.id as course_id, c.title, c.category,
                    COUNT(CASE WHEN cp.completed = 1 THEN 1 END) as done,
                    COUNT(cp.id) as total,
                    MAX(cp.updated_at) as last_activity
             FROM courses c
             JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.status = 'published' AND cp.completed = 0
             GROUP BY c.id, c.title, c.category
             HAVING done < total
             ORDER BY last_activity DESC LIMIT 3", [$userId, $wid]
        );

        if (!empty($inProgress)) {
            $course = $inProgress[0];
            // Naechste unfertige Lektion finden
            $nextLesson = $this->db->queryOne(
                "SELECT v.id, v.title, v.sort_order FROM course_videos v
                 LEFT JOIN course_progress cp ON cp.video_id = v.id AND cp.user_id = ?
                 WHERE v.course_id = ? AND (cp.completed IS NULL OR cp.completed = 0)
                 ORDER BY v.sort_order ASC LIMIT 1", [$userId, $course->course_id]
            );
            return [
                'type' => 'continue',
                'course_id' => (int)$course->course_id,
                'course_title' => $course->title,
                'lesson_id' => $nextLesson ? (int)$nextLesson->id : null,
                'lesson_title' => $nextLesson->title ?? null,
                'progress' => $course->total > 0 ? round(($course->done / $course->total) * 100) : 0,
                'reason' => "Du bist bei {$course->done}/{$course->total} — nur noch " . ($course->total - $course->done) . " Lektionen!",
            ];
        }

        // 2) Noch nicht gestartete Kurse empfehlen (basierend auf Kategorie-Affinitaet)
        $completedCats = $this->db->query(
            "SELECT DISTINCT c.category FROM courses c
             JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.category IS NOT NULL", [$userId, $wid]
        );
        $catList = array_map(fn($r) => $r->category, $completedCats);

        $startedIds = $this->db->query(
            "SELECT DISTINCT course_id FROM course_progress WHERE user_id = ?", [$userId]
        );
        $startedList = array_map(fn($r) => (int)$r->course_id, $startedIds);
        $exclude = $startedList ? implode(',', $startedList) : '0';

        // Gleiche Kategorie bevorzugen
        $newCourse = null;
        if (!empty($catList)) {
            $placeholders = implode(',', array_fill(0, count($catList), '?'));
            $newCourse = $this->db->queryOne(
                "SELECT id, title, category, description FROM courses
                 WHERE webapp_id = ? AND status = 'published' AND id NOT IN ({$exclude})
                 AND category IN ({$placeholders})
                 ORDER BY sort_order ASC LIMIT 1",
                array_merge([$wid], $catList)
            );
        }

        // Fallback: irgendein neuer Kurs
        if (!$newCourse) {
            $newCourse = $this->db->queryOne(
                "SELECT id, title, category, description FROM courses
                 WHERE webapp_id = ? AND status = 'published' AND id NOT IN ({$exclude})
                 ORDER BY sort_order ASC LIMIT 1", [$wid]
            );
        }

        if ($newCourse) {
            return [
                'type' => 'new_course',
                'course_id' => (int)$newCourse->id,
                'course_title' => $newCourse->title,
                'lesson_id' => null,
                'lesson_title' => null,
                'progress' => 0,
                'reason' => !empty($catList) && $newCourse->category && in_array($newCourse->category, $catList)
                    ? "Passt zu deinen Interessen ({$newCourse->category})"
                    : "Empfohlen als naechster Schritt",
            ];
        }

        return null; // Alle Kurse abgeschlossen
    }

    /** KI-generierter Lernpfad-Vorschlag (kompletter Plan) */
    public function generatePath(int $wid, int $userId): ?array
    {
        $courses = $this->db->query(
            "SELECT c.id, c.title, c.category, c.description,
                    (SELECT COUNT(*) FROM course_progress cp WHERE cp.course_id = c.id AND cp.user_id = ? AND cp.completed = 1) as lessons_done,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as lessons_total
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published'
             ORDER BY c.sort_order ASC", [$userId, $wid]
        );
        if (empty($courses)) return null;

        $courseSummary = array_map(fn($c) => [
            'id' => $c->id, 'title' => $c->title, 'category' => $c->category,
            'done' => (int)$c->lessons_done, 'total' => (int)$c->lessons_total,
            'pct' => $c->lessons_total > 0 ? round($c->lessons_done / $c->lessons_total * 100) : 0
        ], $courses);

        $intent = $this->db->queryOne("SELECT niche, experience_level, intent FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $niche = $intent->niche ?? ''; $level = $intent->experience_level ?? '';

        $sys = "Du bist ein Lernberater. Erstelle einen personalisierten Lernpfad. Auf Deutsch. NUR JSON.";
        $prompt = "Member-Profil: Nische={$niche}, Level={$level}\n\nVerfuegbare Kurse:\n" . json_encode($courseSummary)
            . "\n\nErstelle einen optimalen Lernpfad (Reihenfolge der Kurse + Begruendung).\nJSON: {\"path\":[{\"course_id\":1,\"title\":\"...\",\"reason\":\"...\",\"priority\":\"high|medium|low\"}],\"summary\":\"...\"}";

        $keys = AiKeyResolver::resolve($wid);
        $result = AiServiceHelper::callJson($wid, $sys, $prompt);
        return $result;
    }

    /** Dashboard-Widget: Fortschritts-Uebersicht */
    public function getProgressOverview(int $wid, int $userId): array
    {
        $stats = $this->db->queryOne(
            "SELECT COUNT(DISTINCT cp.course_id) as courses_started,
                    SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as lessons_done,
                    COUNT(cp.id) as lessons_total
             FROM course_progress cp
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.user_id = ?", [$wid, $userId]
        );

        $totalCourses = $this->db->queryOne("SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'published'", [$wid]);

        $streak = $this->db->queryOne(
            "SELECT COUNT(DISTINCT DATE(updated_at)) as active_days
             FROM course_progress WHERE user_id = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId]
        );

        return [
            'courses_started' => (int)($stats->courses_started ?? 0),
            'courses_available' => (int)($totalCourses->cnt ?? 0),
            'lessons_done' => (int)($stats->lessons_done ?? 0),
            'lessons_total' => (int)($stats->lessons_total ?? 0),
            'active_days_this_week' => (int)($streak->active_days ?? 0),
            'next_step' => $this->getNextStep($wid, $userId),
        ];
    }
}

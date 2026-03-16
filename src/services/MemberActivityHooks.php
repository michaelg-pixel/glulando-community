<?php
/**
 * glulando.de — Member Activity Hooks v1.0
 * Wird von PostController + CourseController aufgerufen.
 * Speichert Aktivitaeten als Coach-Memory via MemberContextService.
 * 
 * Nutzung:
 *   MemberActivityHooks::onPostCreated($userId, $webappId, $content);
 *   MemberActivityHooks::onVideoCompleted($userId, $webappId, $courseId);
 *   MemberActivityHooks::onQuizCompleted($userId, $webappId, $quizTitle, $score, $max, $passed);
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberActivityHooks
{
    /**
     * Hook: Member hat einen Community-Post erstellt.
     * Extrahiert ggf. Interessen/Fakten als Memory.
     */
    public static function onPostCreated(int $userId, int $webappId, string $content): void
    {
        try {
            (new MemberContextService())->extractFromPost($userId, $webappId, $content);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostCreated Error: " . $e->getMessage());
        }
    }

    /**
     * Hook: Member hat ein Video abgeschlossen.
     * Speichert Kurs-Fortschritt als Memory.
     */
    public static function onVideoCompleted(int $userId, int $webappId, int $courseId): void
    {
        try {
            $db = Database::getInstance();
            $course = $db->queryOne(
                "SELECT title, video_ids FROM courses WHERE id = ? AND webapp_id = ?",
                [$courseId, $webappId]
            );
            if (!$course) return;

            $total = count(json_decode($course->video_ids ?? '[]', true) ?: []);
            $done  = $db->queryOne(
                "SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1",
                [$userId, $courseId]
            );
            $doneCount = (int) ($done->cnt ?? 0);

            (new MemberContextService())->saveCourseProgress(
                $userId, $webappId, $course->title, $doneCount, $total
            );
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onVideoCompleted Error: " . $e->getMessage());
        }
    }

    /**
     * Hook: Member hat ein Quiz abgeschlossen.
     */
    public static function onQuizCompleted(int $userId, int $webappId, string $quizTitle, int $score, int $maxScore, bool $passed): void
    {
        try {
            (new MemberContextService())->saveQuizResult(
                $userId, $webappId, $quizTitle, $score, $maxScore, $passed
            );
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onQuizCompleted Error: " . $e->getMessage());
        }
    }
}

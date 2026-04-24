<?php
/**
 * glulando.de — Member Activity Hooks v2.1
 * v2.1: + onDailyLogin triggert DigistoreTrackingService::trackFirstLogin
 *        (sendet "buyer_has_access" Bestaetigung an DS24 beim ersten Login
 *         eines DS24-Kaeufers — Pflicht fuer Affiliate-Provisionsfreigabe).
 * v2.0: + Gamification-Integration (automatische Punktevergabe)
 * v1.0: Coach-Memory via MemberContextService
 * 
 * Wird von PostController, CommentController, CourseController,
 * QuizController, AuthController, BubbleChatController aufgerufen.
 *
 * Nutzung:
 *   MemberActivityHooks::onPostCreated($userId, $webappId, $content, $postId);
 *   MemberActivityHooks::onCommentCreated($userId, $webappId, $commentId);
 *   MemberActivityHooks::onVideoCompleted($userId, $webappId, $courseId);
 *   MemberActivityHooks::onQuizCompleted($userId, $webappId, $quizTitle, $score, $max, $passed);
 *   MemberActivityHooks::onDailyLogin($userId, $webappId);
 *   MemberActivityHooks::onCoachChat($userId, $webappId);
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberActivityHooks
{
    /**
     * Gamification-Award (fire-and-forget, nie Exception werfen)
     */
    private static function gamify(int $webappId, int $userId, string $actionKey, ?int $refId = null): void
    {
        try {
            $svc = new GamificationService();
            $svc->award($webappId, $userId, $actionKey, $refId);
        } catch (\Throwable $e) {
            error_log("Gamification award [{$actionKey}] Error: " . $e->getMessage());
        }
    }

    /**
     * Hook: Member hat einen Community-Post erstellt.
     */
    public static function onPostCreated(int $userId, int $webappId, string $content, ?int $postId = null): void
    {
        try {
            (new MemberContextService())->extractFromPost($userId, $webappId, $content);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostCreated Error: " . $e->getMessage());
        }
        self::gamify($webappId, $userId, 'community_post', $postId);
    }

    /**
     * Hook: Member hat einen Kommentar geschrieben.
     */
    public static function onCommentCreated(int $userId, int $webappId, ?int $commentId = null): void
    {
        self::gamify($webappId, $userId, 'community_comment', $commentId);
    }

    /**
     * Hook: Member hat ein Video abgeschlossen.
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
            // Fallback: relationale Videos zaehlen
            if ($total === 0) {
                $relCount = $db->queryOne("SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?", [$courseId]);
                $total = (int) ($relCount->cnt ?? 0);
            }
            $done  = $db->queryOne(
                "SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1",
                [$userId, $courseId]
            );
            $doneCount = (int) ($done->cnt ?? 0);

            (new MemberContextService())->saveCourseProgress(
                $userId, $webappId, $course->title, $doneCount, $total
            );

            // Gamification: Video abgeschlossen
            self::gamify($webappId, $userId, 'video_complete', $courseId);

            // Gamification: Ganzer Kurs abgeschlossen?
            if ($total > 0 && $doneCount >= $total) {
                self::gamify($webappId, $userId, 'course_complete', $courseId);
            }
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
        // Gamification: Nur bei bestandenem Quiz
        if ($passed) {
            self::gamify($webappId, $userId, 'quiz_passed');
        }
    }

    /**
     * Hook: Taeglicher Login (1x pro Tag)
     * v2.1: Triggert Digistore24-First-Login-Tracking fuer DS24-Kaeufer
     *       (sendet "buyer_has_access" Bestaetigung — Pflicht fuer Provisionsfreigabe).
     *       trackFirstLogin ist idempotent (prueft ds24_first_login_at selbst).
     */
    public static function onDailyLogin(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'daily_login');

        // v2.1: DS24 informieren (fire-and-forget)
        try {
            DigistoreTrackingService::trackFirstLogin($userId, $webappId);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onDailyLogin DS24-Tracking Error: " . $e->getMessage());
        }
    }

    /**
     * Hook: KI-Coach Chat-Nachricht
     */
    public static function onCoachChat(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'ai_coach_chat');
    }
}

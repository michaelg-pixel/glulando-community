<?php
/**
 * glulando.de — Member Activity Hooks v2.2
 * v2.2: + BadgeService::check() nach jeder Gamification-Aktion
 * v2.1: + onDailyLogin triggert DigistoreTrackingService::trackFirstLogin
 * v2.0: + Gamification-Integration (automatische Punktevergabe)
 * v1.0: Coach-Memory via MemberContextService
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberActivityHooks
{
    private static function gamify(int $webappId, int $userId, string $actionKey, ?int $refId = null): void
    {
        try {
            $svc = new GamificationService();
            $svc->award($webappId, $userId, $actionKey, $refId);
        } catch (\Throwable $e) {
            error_log("Gamification award [{$actionKey}] Error: " . $e->getMessage());
        }
    }

    /** Badge-Check nach jeder Aktivität (fire-and-forget) */
    private static function checkBadges(int $userId, int $webappId): void
    {
        try {
            BadgeService::check($userId, $webappId);
        } catch (\Throwable $e) {
            error_log("BadgeService::check Error: " . $e->getMessage());
        }
    }

    public static function onPostCreated(int $userId, int $webappId, string $content, ?int $postId = null): void
    {
        try {
            (new MemberContextService())->extractFromPost($userId, $webappId, $content);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostCreated Error: " . $e->getMessage());
        }
        self::gamify($webappId, $userId, 'community_post', $postId);
        self::checkBadges($userId, $webappId);
    }

    public static function onCommentCreated(int $userId, int $webappId, ?int $commentId = null): void
    {
        self::gamify($webappId, $userId, 'community_comment', $commentId);
        self::checkBadges($userId, $webappId);
    }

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

            self::gamify($webappId, $userId, 'video_complete', $courseId);

            if ($total > 0 && $doneCount >= $total) {
                self::gamify($webappId, $userId, 'course_complete', $courseId);
                // Kurs-Badges direkt vergeben
                try {
                    BadgeService::awardBadge($userId, $webappId, 'course_starter');
                    BadgeService::awardBadge($userId, $webappId, 'course_pro');
                } catch (\Throwable $e) {}
            }
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onVideoCompleted Error: " . $e->getMessage());
        }
        self::checkBadges($userId, $webappId);
    }

    public static function onQuizCompleted(int $userId, int $webappId, string $quizTitle, int $score, int $maxScore, bool $passed): void
    {
        try {
            (new MemberContextService())->saveQuizResult(
                $userId, $webappId, $quizTitle, $score, $maxScore, $passed
            );
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onQuizCompleted Error: " . $e->getMessage());
        }
        if ($passed) {
            self::gamify($webappId, $userId, 'quiz_passed');
        }
    }

    public static function onDailyLogin(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'daily_login');
        self::checkBadges($userId, $webappId);

        try {
            DigistoreTrackingService::trackFirstLogin($userId, $webappId);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onDailyLogin DS24-Tracking Error: " . $e->getMessage());
        }
    }

    public static function onCoachChat(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'ai_coach_chat');
    }
}

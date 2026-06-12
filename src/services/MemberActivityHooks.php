<?php
/**
 * glulando.de — Member Activity Hooks v2.5
 * v2.5 (2026-06-12): Anti-Farming — Mindestlaenge fuer Post-Punkte.
 *      onPostCreated() vergibt 'community_post'-Punkte nur noch wenn der
 *      bereinigte Text (strip_tags, getrimmt) >= MIN_POST_CHARS ist.
 *      Kurze Posts ("cool!", "toll") sind weiter erlaubt, geben aber
 *      keine Punkte mehr → verhindert Punkte-Farming durch Spam-Posts.
 *      MemberContext-Extraktion laeuft weiter fuer ALLE Posts.
 * v2.4 (2026-06-07): BadgeService komplett entfernt. Der Service schrieb in
 *      die verwaiste Tabelle member_badges und schlug bei jedem Aufruf still
 *      fehl (nicht-existente Spalten comments.webapp_id, users.webapp_id,
 *      users.referred_by_user_id; tote Tabelle member_points). Badges laufen
 *      ausschliesslich ueber AchievementService -> member_achievements,
 *      automatisch getriggert in GamificationService::award().
 *      Entfernt: checkBadges() + 3 Aufrufe + 2 awardBadge()-Calls.
 * v2.3 (2026-05-11): onDailyLogin — DS24-Tracking (slow cURL) in
 *      register_shutdown_function verschoben. Gamify-Award bleibt synchron,
 *      damit der Aufrufer (AuthController::me) den Award NICHT mehr selber
 *      via shutdown queuen muss. Vorher: gesamte Methode lief im Shutdown-
 *      Kontext, was bei manchen Requests fehlschlug (daily_login wurde
 *      nicht vergeben). Jetzt: Punkte sofort, DS24 spaeter.
 * v2.2: + BadgeService::check() nach jeder Gamification-Aktion
 * v2.1: + onDailyLogin triggert DigistoreTrackingService::trackFirstLogin
 * v2.0: + Gamification-Integration (automatische Punktevergabe)
 * v1.0: Coach-Memory via MemberContextService
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberActivityHooks
{
    /** Mindestlaenge (bereinigt) damit ein Post Punkte gibt. */
    private const MIN_POST_CHARS = 80;

    private static function gamify(int $webappId, int $userId, string $actionKey, ?int $refId = null): void
    {
        try {
            $svc = new GamificationService();
            $svc->award($webappId, $userId, $actionKey, $refId);
        } catch (\Throwable $e) {
            error_log("Gamification award [{$actionKey}] Error: " . $e->getMessage());
        }
    }

    public static function onPostCreated(int $userId, int $webappId, string $content, ?int $postId = null): void
    {
        try {
            (new MemberContextService())->extractFromPost($userId, $webappId, $content);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostCreated Error: " . $e->getMessage());
        }

        // Anti-Farming: nur substanzielle Posts geben Punkte.
        // Kurze Posts bleiben erlaubt, zaehlen aber nicht fuer Gamification.
        $clean = trim(strip_tags($content));
        if (mb_strlen($clean) < self::MIN_POST_CHARS) {
            return;
        }

        self::gamify($webappId, $userId, 'community_post', $postId);
    }

    public static function onCommentCreated(int $userId, int $webappId, ?int $commentId = null): void
    {
        self::gamify($webappId, $userId, 'community_comment', $commentId);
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
            }
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onVideoCompleted Error: " . $e->getMessage());
        }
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

    /**
     * v2.3: Punkte werden SOFORT vergeben (synchron). DS24-Tracking
     * (cURL-Call, bis zu 15s Timeout) laeuft erst nach Response-Send
     * via register_shutdown_function, damit /me schnell antwortet.
     */
    public static function onDailyLogin(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'daily_login');

        // DS24-Tracking ist slow (cURL, 5-15s Timeout) -> nach Response ausfuehren
        register_shutdown_function(function () use ($userId, $webappId) {
            if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); }
            try {
                DigistoreTrackingService::trackFirstLogin($userId, $webappId);
            } catch (\Throwable $e) {
                error_log("MemberActivityHooks::onDailyLogin DS24-Tracking Error: " . $e->getMessage());
            }
        });
    }

    public static function onCoachChat(int $userId, int $webappId): void
    {
        self::gamify($webappId, $userId, 'ai_coach_chat');
    }

    /**
     * v2.5: Traction-Bonus — wird aufgerufen wenn ein Post genug
     * Reaktionen/Kommentare bekommt (andere fanden ihn wertvoll).
     * Idempotent pro Post via reference_id-Check. Vergibt einmalig
     * 'post_got_traction' an den Post-Autor.
     */
    public static function onPostTraction(int $authorId, int $webappId, int $postId): void
    {
        try {
            $db = Database::getInstance();
            $already = $db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ?
                   AND reference_type = 'post_got_traction' AND reference_id = ?
                 LIMIT 1",
                [$authorId, $webappId, $postId]
            );
            if ($already) return;

            self::gamify($webappId, $authorId, 'post_got_traction', $postId);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostTraction Error: " . $e->getMessage());
        }
    }
}

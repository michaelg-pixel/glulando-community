<?php
/**
 * glulando.de — Member Activity Hooks v2.8
 * v2.8 (2026-07-23): MIN_POST_CHARS 80 -> 40. Grund: Members schrieben kurze
 *      Posts (3-11 Zeichen in Tests, aber auch normale 40-70-Zeichen-Beitraege)
 *      und bekamen wortlos keine Punkte -> wirkte wie ein Bug. 40 Zeichen ist
 *      weiterhin Anti-Farming (ein "Danke!" oder "Top" gibt nichts), aber ein
 *      normaler Satz zaehlt jetzt. Konstante ist public, damit das Frontend
 *      (member-composer-points-hint.js) den Live-Counter identisch berechnet.
 * v2.7 (2026-07-22): Onboarding-Fix. Der ERSTE echte Post eines Members gibt
 *      IMMER community_post-Punkte — auch wenn kuerzer als MIN_POST_CHARS.
 *      Grund: Onboarding-Checkliste versprach +70 P fuer den 1. Post, die
 *      Anti-Farming-Grenze (v2.5) verhinderte aber die Gutschrift bei kurzen
 *      ersten Posts (Task hakte ab, Punkte kamen nie). Ab dem 2. Post greift
 *      die Mindestlaenge weiter wie bisher. Zaehlung ueber gamification_points
 *      (idempotent): existiert schon ein community_post-Earn -> normale Regel.
 * v2.6 (2026-06-12): Traction-Bonus. checkPostTraction() vergibt dem
 *      Post-Autor einmalig 'post_got_traction' (+20 P), sobald sein Post
 *      genug Resonanz von ANDEREN echten Membern hat (>= TRACTION_THRESHOLD
 *      distinct fremde Reaktionsgeber + Kommentatoren). Self-Reaktionen,
 *      KI-/Fake-Kommentare zaehlen NICHT → kein Farming. Idempotent pro
 *      Post via reference_id. Aufgerufen aus LikeController + CommentController.
 * v2.5 (2026-06-12): Anti-Farming — Mindestlaenge fuer Post-Punkte.
 *      onPostCreated() vergibt 'community_post'-Punkte nur noch wenn der
 *      bereinigte Text (strip_tags, getrimmt) >= MIN_POST_CHARS ist.
 * v2.4 (2026-06-07): BadgeService komplett entfernt.
 * v2.3 (2026-05-11): onDailyLogin — DS24-Tracking via shutdown.
 * v2.2: + BadgeService::check() nach jeder Gamification-Aktion
 * v2.1: + onDailyLogin triggert DigistoreTrackingService::trackFirstLogin
 * v2.0: + Gamification-Integration
 * v1.0: Coach-Memory via MemberContextService
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MemberActivityHooks
{
    /**
     * Mindestlaenge (bereinigt) damit ein Post Punkte gibt.
     * v2.8: public, damit Controller/Frontend denselben Wert nutzen koennen.
     */
    public const MIN_POST_CHARS = 40;

    /** Anzahl distinct fremder Reaktionsgeber+Kommentatoren fuer Traction-Bonus. */
    private const TRACTION_THRESHOLD = 3;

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

        // v2.7: Erster echter Post gibt IMMER Punkte (Onboarding-Versprechen).
        // Ab dem 2. Post greift die Anti-Farming-Mindestlaenge weiter.
        $isFirstPost = false;
        try {
            $db = Database::getInstance();
            $row = $db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ?
                   AND reference_type = 'community_post' AND type = 'earn'
                 LIMIT 1",
                [$userId, $webappId]
            );
            $isFirstPost = ($row === null);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::onPostCreated firstPost-check Error: " . $e->getMessage());
        }

        // Anti-Farming: nur substanzielle Posts geben Punkte —
        // Ausnahme: der allererste Post (siehe v2.7).
        $clean = trim(strip_tags($content));
        if (!$isFirstPost && mb_strlen($clean) < self::MIN_POST_CHARS) {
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
     * v2.6: Traction-Bonus pruefen + ggf. vergeben.
     * Aufgerufen nach jeder neuen Reaktion/Kommentar auf einen Post.
     * Vergibt dem Post-AUTOR einmalig +20 P, wenn sein echter Post genug
     * Resonanz von ANDEREN echten Membern bekommt. Self-Likes/-Kommentare,
     * KI-Replies und Fake-Member zaehlen nicht. Idempotent pro Post.
     */
    public static function checkPostTraction(int $postId): void
    {
        try {
            $db = Database::getInstance();

            // Post laden — nur echte Member-Posts qualifizieren.
            $post = $db->queryOne(
                "SELECT id, webapp_id, user_id, is_ai_generated, fake_member_id
                 FROM posts WHERE id = ? LIMIT 1",
                [$postId]
            );
            if (!$post) return;
            if ((int)$post->is_ai_generated === 1) return;
            if ($post->fake_member_id !== null) return;

            $authorId = (int)$post->user_id;
            $webappId = (int)$post->webapp_id;
            if ($authorId <= 0 || $webappId <= 0) return;

            // Schon vergeben? (idempotent pro Post)
            $already = $db->queryOne(
                "SELECT id FROM gamification_points
                 WHERE user_id = ? AND webapp_id = ?
                   AND reference_type = 'post_got_traction' AND reference_id = ?
                 LIMIT 1",
                [$authorId, $webappId, $postId]
            );
            if ($already) return;

            // Distinct fremde echte Reaktionsgeber (nicht der Autor).
            $reactors = $db->queryOne(
                "SELECT COUNT(DISTINCT l.user_id) AS c
                 FROM likes l
                 JOIN users u ON u.id = l.user_id
                 WHERE l.post_id = ? AND l.user_id <> ?",
                [$postId, $authorId]
            );

            // Distinct fremde echte Kommentatoren (kein Autor, keine KI, kein Fake).
            $commenters = $db->queryOne(
                "SELECT COUNT(DISTINCT c.user_id) AS c
                 FROM comments c
                 JOIN users u ON u.id = c.user_id
                 WHERE c.post_id = ? AND c.user_id <> ?
                   AND c.is_ai_reply = 0 AND c.fake_member_id IS NULL",
                [$postId, $authorId]
            );

            $distinctPeople = (int)($reactors->c ?? 0) + (int)($commenters->c ?? 0);
            if ($distinctPeople < self::TRACTION_THRESHOLD) return;

            self::gamify($webappId, $authorId, 'post_got_traction', $postId);
        } catch (\Throwable $e) {
            error_log("MemberActivityHooks::checkPostTraction Error: " . $e->getMessage());
        }
    }
}

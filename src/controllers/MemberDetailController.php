<?php
/**
 * glulando.de — Member Detail Controller v2
 * v2: + Gamification-Daten, registration_ip, AVV entfernt
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberDetailController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/members/{id}/detail
     */
    public function detail(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $id = (int) ($params['id'] ?? 0);

        $user = $this->db->queryOne(
            "SELECT id, email, name, first_name, last_name, access_level, status,
                    signup_source_type, signup_source_id, signup_utm_source, signup_utm_medium, signup_utm_campaign,
                    email_verified_at, tos_accepted_at, last_login_at, created_at, registration_ip
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')",
            [$id, $tenantId]
        );
        if (!$user) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $sourceName = null;
        if ($user->signup_source_id) {
            switch ($user->signup_source_type) {
                case 'webinar':
                    $src = $this->db->queryOne("SELECT title FROM webinars WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
                case 'vsl':
                    $src = $this->db->queryOne("SELECT title FROM vsls WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
                case 'landing_page':
                    $src = $this->db->queryOne("SELECT title FROM landing_pages WHERE id = ?", [$user->signup_source_id]);
                    $sourceName = $src->title ?? null;
                    break;
            }
        }

        $credits = $this->db->queryOne(
            "SELECT balance, total_purchased, total_used FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $activity = $this->db->queryOne(
            "SELECT
                (SELECT COUNT(*) FROM posts WHERE user_id = ? AND webapp_id = ?) as posts_count,
                (SELECT COUNT(*) FROM comments WHERE user_id = ?) as comments_count,
                (SELECT COUNT(*) FROM chat_messages WHERE user_id = ? AND webapp_id = ?) as chat_messages,
                (SELECT COUNT(*) FROM course_progress WHERE user_id = ? AND completed = 1) as courses_completed,
                (SELECT COUNT(DISTINCT course_id) FROM course_progress WHERE user_id = ?) as courses_enrolled",
            [$id, $webappId, $id, $id, $webappId, $id, $id]
        );

        // Gamification
        $gamification = $this->db->queryOne(
            "SELECT xp_total, xp_this_week, level, level_name, streak_days, streak_best, badges_earned, last_activity_date
             FROM user_gamification WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $pointsBalance = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) as total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        $recentPoints = $this->db->query(
            "SELECT points, type, reason, created_at FROM gamification_points
             WHERE user_id = ? AND webapp_id = ? ORDER BY created_at DESC LIMIT 10",
            [$id, $webappId]
        );

        // Kurse
        $courses = $this->db->query(
            "SELECT c.title, cp.progress_percent, cp.completed, cp.updated_at
             FROM course_progress cp JOIN courses c ON c.id = cp.course_id
             WHERE cp.user_id = ? AND c.webapp_id = ? ORDER BY cp.updated_at DESC LIMIT 10",
            [$id, $webappId]
        );

        // Purchases (course enrollments)
        $purchases = $this->db->query(
            "SELECT c.title, ce.source, ce.status, ce.created_at
             FROM course_enrollments ce JOIN courses c ON c.id = ce.course_id
             WHERE ce.user_id = ? AND ce.webapp_id = ? ORDER BY ce.created_at DESC LIMIT 10",
            [$id, $webappId]
        );

        Response::success([
            'member' => $user,
            'signup_source' => [
                'type' => $user->signup_source_type ?? 'direct',
                'name' => $sourceName,
                'utm'  => [
                    'source'   => $user->signup_utm_source,
                    'medium'   => $user->signup_utm_medium,
                    'campaign' => $user->signup_utm_campaign,
                ],
            ],
            'credits' => [
                'balance'         => (int) ($credits->balance ?? 0),
                'total_purchased' => (int) ($credits->total_purchased ?? 0),
                'total_used'      => (int) ($credits->total_used ?? 0),
            ],
            'activity'     => $activity,
            'gamification' => [
                'xp_total'     => (int) ($gamification->xp_total ?? 0),
                'xp_this_week' => (int) ($gamification->xp_this_week ?? 0),
                'level'        => (int) ($gamification->level ?? 1),
                'level_name'   => $gamification->level_name ?? 'Einsteiger',
                'streak_days'  => (int) ($gamification->streak_days ?? 0),
                'streak_best'  => (int) ($gamification->streak_best ?? 0),
                'badges'       => json_decode($gamification->badges_earned ?? '[]', true) ?: [],
                'points'       => (int) ($pointsBalance->total ?? 0),
                'recent_points'=> $recentPoints ?: [],
            ],
            'courses'   => $courses ?: [],
            'purchases' => $purchases ?: [],
        ]);
    }
}

<?php
/**
 * glulando.de — DashboardFeedController v1.3
 * v1.3 (2026-08-06): + PostVisibility-Filter in getRecentPosts(). Die Query
 *      selektierte bisher alle Admin-Posts der Webapp. Userbezogene
 *      Workshop-Funnel-Posts (posts.visible_user_id) werden vom Admin-Account
 *      angelegt und waeren dadurch im Dashboard ALLER Member aufgetaucht —
 *      also genau der Leak, den visible_user_id verhindern soll.
 * v1.2: Kein start_course mehr — nur continue_course wenn Member aktiv angefangen hat
 * v1.1: welcome_seen per DB-Query statt JWT
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PostVisibility;

class DashboardFeedController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/dashboard/feed
     */
    public function feed(array $params = []): void
    {
        $user = $GLOBALS['auth_user'];
        $wid  = $GLOBALS['webapp_id'];
        $uid  = $user->sub;

        $result = [
            'welcome'   => $this->getWelcome($uid, $wid),
            'next_step' => $this->getNextStep($uid, $wid),
            'posts'     => $this->getRecentPosts($wid, (int)$uid),
            'webinar'   => $this->getNextWebinar($wid),
            'featured'  => $this->getFeatured($wid),
        ];

        Response::success($result);
    }

    /**
     * POST /api/v1/dashboard/welcome-seen
     */
    public function welcomeSeen(array $params = []): void
    {
        $user = $GLOBALS['auth_user'];
        $this->db->execute(
            "UPDATE users SET welcome_seen = 1 WHERE id = ?",
            [$user->sub]
        );
        Response::success(null, 'OK');
    }

    private function getWelcome(int $uid, int $wid): ?array
    {
        $u = $this->db->queryOne("SELECT welcome_seen FROM users WHERE id = ?", [$uid]);
        if ($u && (int)$u->welcome_seen === 1) return null;

        $w = $this->db->queryOne(
            "SELECT dashboard_welcome_video, dashboard_welcome_text, name, logo_url
             FROM webapps WHERE id = ?", [$wid]
        );
        if (!$w) return null;
        if (empty($w->dashboard_welcome_video) && empty($w->dashboard_welcome_text)) return null;

        return [
            'video_url'  => $w->dashboard_welcome_video,
            'text'       => $w->dashboard_welcome_text,
            'coach_name' => $w->name,
            'logo_url'   => $w->logo_url,
        ];
    }

    /**
     * Nur continue_course — kein erzwungener Kurs-Vorschlag.
     * Zeigt nur etwas wenn der Member aktiv einen Kurs angefangen hat.
     */
    private function getNextStep(int $uid, int $wid): ?array
    {
        $progress = $this->db->queryOne(
            "SELECT cp.course_id, cp.video_id, cp.progress_percent,
                    c.title as course_title, c.thumbnail_url
             FROM course_progress cp
             JOIN courses c ON cp.course_id = c.id
             WHERE cp.user_id = ? AND c.webapp_id = ? AND c.status = 'published'
               AND cp.completed = 0
             ORDER BY cp.updated_at DESC LIMIT 1",
            [$uid, $wid]
        );

        if (!$progress) return null;

        $nextVideo = $this->db->queryOne(
            "SELECT cv.id, cv.title
             FROM course_videos cv
             WHERE cv.course_id = ?
               AND cv.id NOT IN (
                   SELECT CAST(video_id AS UNSIGNED) FROM course_progress
                   WHERE user_id = ? AND course_id = ? AND completed = 1
               )
             ORDER BY cv.sort_order ASC LIMIT 1",
            [$progress->course_id, $uid, $progress->course_id]
        );

        return [
            'type'          => 'continue_course',
            'course_id'     => (int)$progress->course_id,
            'course_title'  => $progress->course_title,
            'thumbnail_url' => $progress->thumbnail_url,
            'progress_pct'  => (float)$progress->progress_percent,
            'next_video'    => $nextVideo ? [
                'id'    => (int)$nextVideo->id,
                'title' => $nextVideo->title,
            ] : null,
        ];
    }

    /**
     * v1.3: $uid noetig fuer den Sichtbarkeitsfilter. Bind-Reihenfolge:
     * webapp_id, dann der Platzhalter aus PostVisibility::sql().
     */
    private function getRecentPosts(int $wid, int $uid): array
    {
        $rows = $this->db->query(
            "SELECT p.id, p.content, p.image_url, p.media_type,
                    p.likes_count, p.comments_count, p.created_at,
                    u.name as author_name, u.avatar_url as author_avatar,
                    cs.name as space_name, cs.icon as space_icon
             FROM posts p
             JOIN users u ON p.user_id = u.id
             LEFT JOIN community_spaces cs ON p.space_id = cs.id
             WHERE p.webapp_id = ? AND u.role = 'admin'
               AND " . PostVisibility::sql('p') . "
             ORDER BY p.created_at DESC LIMIT 3",
            array_merge([$wid], PostVisibility::bind($uid))
        );

        return array_map(function ($r) {
            return [
                'id'             => (int)$r->id,
                'content'        => mb_substr($r->content ?? '', 0, 150),
                'image_url'      => $r->image_url,
                'likes_count'    => (int)$r->likes_count,
                'comments_count' => (int)$r->comments_count,
                'author_name'    => $r->author_name,
                'author_avatar'  => $r->author_avatar,
                'space_name'     => $r->space_name,
                'space_icon'     => $r->space_icon,
                'created_at'     => $r->created_at,
            ];
        }, $rows);
    }

    private function getNextWebinar(int $wid): ?array
    {
        $w = $this->db->queryOne(
            "SELECT id, title, description, thumbnail_url, scheduled_at, type
             FROM webinars
             WHERE webapp_id = ? AND status = 'upcoming' AND scheduled_at > NOW()
             ORDER BY scheduled_at ASC LIMIT 1",
            [$wid]
        );
        if (!$w) return null;

        return [
            'id'            => (int)$w->id,
            'title'         => $w->title,
            'description'   => mb_substr($w->description ?? '', 0, 120),
            'thumbnail_url' => $w->thumbnail_url,
            'scheduled_at'  => $w->scheduled_at,
            'type'          => $w->type,
        ];
    }

    private function getFeatured(int $wid): ?array
    {
        $w = $this->db->queryOne(
            "SELECT dashboard_featured_json FROM webapps WHERE id = ?", [$wid]
        );
        if (!$w || empty($w->dashboard_featured_json)) return null;

        $data = json_decode($w->dashboard_featured_json, true);
        return ($data && !empty($data['type'])) ? $data : null;
    }
}

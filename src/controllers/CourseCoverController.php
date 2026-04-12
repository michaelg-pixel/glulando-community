<?php
/**
 * glulando.de — Course Cover Controller v1.1
 * v1.1: BUG FIX — webapp_id Fallback via User-Tenant (wie CourseController)
 * v1.0: 3D-Box generieren + Cover-Download
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseBoxCoverService;

class CourseCoverController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** POST /admin/courses/{id}/generate-cover */
    public function generate(array $params): void
    {
        $user     = $this->auth();
        $wid      = $this->resolveWebappId($user);
        $courseId = (int)($params['id'] ?? 0);

        if (!$wid) { Response::error('Keine aktive WebApp gefunden.', 400); return; }

        $course = $this->db->queryOne(
            "SELECT title, description FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $result = CourseBoxCoverService::generate(
            $course->title,
            mb_substr($course->description ?? '', 0, 120)
        );

        if (!$result['success']) {
            Response::error('Cover konnte nicht generiert werden.', 500);
            return;
        }

        $this->db->execute(
            "UPDATE courses SET thumbnail_url = ? WHERE id = ?",
            [$result['url'], $courseId]
        );

        Response::success([
            'thumbnail_url' => $result['url'],
            'download_url'  => "/api/v1/admin/courses/{$courseId}/cover-download",
        ], '3D-Cover generiert!');
    }

    /** GET /admin/courses/{id}/cover-download */
    public function download(array $params): void
    {
        $user     = $this->auth();
        $wid      = $this->resolveWebappId($user);
        $courseId = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT title, thumbnail_url FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course || empty($course->thumbnail_url)) {
            Response::error('Kein Cover vorhanden.', 404); return;
        }

        $filePath = '/home/glulando/htdocs/glulando.de/public' . $course->thumbnail_url;
        if (!file_exists($filePath)) {
            $result = CourseBoxCoverService::generate($course->title);
            if (!$result['success']) { Response::error('Cover nicht verfuegbar.', 404); return; }
            $filePath = $result['file'];
            $this->db->execute("UPDATE courses SET thumbnail_url = ? WHERE id = ?", [$result['url'], $courseId]);
        }

        $slug = preg_replace('/[^a-z0-9]+/i', '-', $course->title);
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="' . $slug . '-cover.png"');
        header('Content-Length: ' . filesize($filePath));
        header('Cache-Control: no-cache');
        readfile($filePath);
        exit;
    }

    /** webapp_id aus Global oder via User-Tenant-Fallback */
    private function resolveWebappId(object $user): int
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) return (int) $wid;
        $row = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        return $row ? (int) $row->id : 0;
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}

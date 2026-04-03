<?php
/**
 * TEMP DEBUG — Kurs-API Diagnose
 * Aufruf: https://glulando.de/api/v1/debug/course/2
 * Nach dem Debuggen wieder loeschen!
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseDebugController
{
    public function diagnose(array $params): void
    {
        $db = Database::getInstance();

        $info = [
            'host' => $_SERVER['HTTP_HOST'] ?? 'unknown',
            'uri' => $_SERVER['REQUEST_URI'] ?? 'unknown',
            'params' => $params,
            'course_id_raw' => $params['id'] ?? 'MISSING',
            'course_id_int' => (int)($params['id'] ?? 0),
            'globals_webapp_id' => $GLOBALS['webapp_id'] ?? 'NOT SET',
            'globals_tenant_id' => $GLOBALS['tenant_id'] ?? 'NOT SET',
            'auth_user_sub' => $GLOBALS['auth_user']->sub ?? 'NOT SET',
            'auth_user_tid' => $GLOBALS['auth_user']->tid ?? 'NOT SET',
        ];

        // WebApp aufloesung testen
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $webapp = $db->queryOne("SELECT id, tenant_id, name FROM webapps WHERE id = ? AND status = 'active'", [$webappId]);
            $info['webapp_resolved'] = $webapp ? ['id' => $webapp->id, 'tenant_id' => $webapp->tenant_id, 'name' => $webapp->name] : 'NOT FOUND';
        } else {
            $info['webapp_resolved'] = 'SKIPPED (webapp_id falsy)';
        }

        // Kurs direkt suchen
        $courseId = (int)($params['id'] ?? 0);
        $course = $db->queryOne("SELECT id, webapp_id, title, status FROM courses WHERE id = ?", [$courseId]);
        $info['course_direct'] = $course ? ['id' => $course->id, 'webapp_id' => $course->webapp_id, 'title' => $course->title, 'status' => $course->status] : 'NOT FOUND';

        // Kurs mit webapp_id filtern
        if ($webappId && $courseId) {
            $courseFiltered = $db->queryOne("SELECT id, title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webappId]);
            $info['course_with_webapp_filter'] = $courseFiltered ? ['id' => $courseFiltered->id, 'title' => $courseFiltered->title] : 'NOT FOUND — webapp_id mismatch!';
        }

        Response::success($info, 'Diagnose');
    }
}

<?php
/**
 * glulando.de — SuperAdmin Member Course Routes v1.1 (2026-06-25)
 *
 * Verwaltung der Mitglieder-Kurse (tenant-loser /mitglied-Bereich auf
 * glulando.de) durch den SuperAdmin. Arbeitet auf der gelebten `courses`-
 * Tabelle, fest webapp_id=1 + audience='mitglied' — siehe Controller.
 *
 * v1.1: + POST /cover-generate (3D-Box + KI-Hintergrund). Statisch, daher
 *       VOR den /{id}-Wildcards registriert.
 *
 * Auth: AuthMiddleware + RoleMiddleware::superadmin().
 */

use Glulando\Controllers\SuperAdminMemberCourseController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/member-courses', function ($r) {
        // Cover-Generierung (statisch, VOR Wildcards)
        $r->post('/cover-generate', [SuperAdminMemberCourseController::class, 'coverGenerate']);

        // Kurse
        $r->get('',             [SuperAdminMemberCourseController::class, 'listCourses']);
        $r->get('/{id}/detail', [SuperAdminMemberCourseController::class, 'courseDetail']);
        $r->post('',            [SuperAdminMemberCourseController::class, 'createCourse']);
        $r->patch('/{id}',      [SuperAdminMemberCourseController::class, 'updateCourse']);
        $r->delete('/{id}',     [SuperAdminMemberCourseController::class, 'deleteCourse']);

        // Module
        $r->post('/{id}/modules',   [SuperAdminMemberCourseController::class, 'createModule']);
        $r->patch('/modules/{id}',  [SuperAdminMemberCourseController::class, 'updateModule']);
        $r->delete('/modules/{id}', [SuperAdminMemberCourseController::class, 'deleteModule']);

        // Lektionen
        $r->post('/modules/{id}/lessons', [SuperAdminMemberCourseController::class, 'createLesson']);
        $r->patch('/lessons/{id}',        [SuperAdminMemberCourseController::class, 'updateLesson']);
        $r->delete('/lessons/{id}',       [SuperAdminMemberCourseController::class, 'deleteLesson']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};

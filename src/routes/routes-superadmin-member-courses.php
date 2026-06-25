<?php
/**
 * glulando.de — SuperAdmin Member Course Routes v1.2 (2026-06-25)
 *
 * Verwaltung der Mitglieder-Kurse (tenant-loser /mitglied-Bereich auf
 * glulando.de) durch den SuperAdmin. Arbeitet auf der gelebten `courses`-
 * Tabelle, fest webapp_id=1 + audience='mitglied' — siehe Controller.
 *
 * v1.2: + POST /ai-text (KI-Inhaltstexte) + POST /lessons/{id}/pdf (PDF-Upload).
 * v1.1: + POST /cover-generate. Statisch, daher VOR /{id}-Wildcards registriert.
 *
 * Auth: AuthMiddleware + RoleMiddleware::superadmin().
 */

use Glulando\Controllers\SuperAdminMemberCourseController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/member-courses', function ($r) {
        // Statische Routen (VOR Wildcards)
        $r->post('/cover-generate', [SuperAdminMemberCourseController::class, 'coverGenerate']);
        $r->post('/ai-text',        [SuperAdminMemberCourseController::class, 'aiText']);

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
        $r->post('/lessons/{id}/pdf',     [SuperAdminMemberCourseController::class, 'uploadLessonPdf']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};

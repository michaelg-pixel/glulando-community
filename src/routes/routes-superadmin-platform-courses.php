<?php
/**
 * glulando - SuperAdmin Platform Courses Routes v1.0
 *
 * Eigenstaendige Routes-Datei fuer Plattform-Kurse-Verwaltung,
 * damit routes-superadmin.php nicht modifiziert werden muss.
 */

use Glulando\Controllers\SuperAdminPlatformCoursesController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/superadmin/platform-courses', function ($r) {
        // Statische Routes ZUERST
        $r->get('/stats',       [SuperAdminPlatformCoursesController::class, 'stats']);

        // Liste + Create
        $r->get('',             [SuperAdminPlatformCoursesController::class, 'listCourses']);
        $r->post('',            [SuperAdminPlatformCoursesController::class, 'create']);

        // Sub-Routes mit ID
        $r->post('/{id}/visibility', [SuperAdminPlatformCoursesController::class, 'setVisibility']);
        $r->get('/{id}',        [SuperAdminPlatformCoursesController::class, 'detail']);
        $r->patch('/{id}',      [SuperAdminPlatformCoursesController::class, 'update']);
        $r->delete('/{id}',     [SuperAdminPlatformCoursesController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};

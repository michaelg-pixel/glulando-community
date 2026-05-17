<?php
/**
 * glulando - SuperAdmin Platform Courses Routes v1.1
 * v1.1 17.05.2026: + POST /api/webhooks/digistore24/platform-courses
 *      (public Webhook fuer DS24-IPNs auf globale Kurse)
 * v1.0: SuperAdmin CRUD-Routes
 */

use Glulando\Controllers\SuperAdminPlatformCoursesController;
use Glulando\Controllers\PlatformCourseDigistoreController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // ── Public Webhook (kein Auth - DS24 ruft das auf) ──
    $router->post(
        '/api/webhooks/digistore24/platform-courses',
        [PlatformCourseDigistoreController::class, 'webhook']
    );

    // ── SuperAdmin CRUD ──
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

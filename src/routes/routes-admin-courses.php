<?php
/**
 * glulando.de — Admin Course Routes v1.2
 * v1.2: + Promote-Endpoints (Feed-Post erstellen aus Kurs / Bundle)
 * v1.1: + GET /{id}/detail fuer Editor-UI
 *
 * Gating: AdminCourseController prueft intern via FeatureService::hasPurchased
 * auf 'video_courses' (DS24-Produkt 75457).
 */

use Glulando\Controllers\AdminCourseController;
use Glulando\Controllers\AdminCoursePromoController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin/courses', function ($r) {
        // Feature-Gating-Status
        $r->get('/feature-status', [AdminCourseController::class, 'featureStatus']);

        // Kurse
        $r->get('',                  [AdminCourseController::class, 'listCourses']);
        $r->get('/{id}/detail',      [AdminCourseController::class, 'courseDetail']);
        $r->post('',                 [AdminCourseController::class, 'createCourse']);
        $r->patch('/{id}',           [AdminCourseController::class, 'updateCourse']);
        $r->delete('/{id}',          [AdminCourseController::class, 'deleteCourse']);

        // Module
        $r->post('/{id}/modules',    [AdminCourseController::class, 'createModule']);
        $r->patch('/modules/{id}',   [AdminCourseController::class, 'updateModule']);
        $r->delete('/modules/{id}',  [AdminCourseController::class, 'deleteModule']);

        // Lektionen
        $r->post('/modules/{id}/lessons', [AdminCourseController::class, 'createLesson']);
        $r->patch('/lessons/{id}',        [AdminCourseController::class, 'updateLesson']);
        $r->delete('/lessons/{id}',       [AdminCourseController::class, 'deleteLesson']);

        // Bundles
        $r->post('/bundles',         [AdminCourseController::class, 'createBundle']);
        $r->patch('/bundles/{id}',   [AdminCourseController::class, 'updateBundle']);
        $r->delete('/bundles/{id}',  [AdminCourseController::class, 'deleteBundle']);

        // Promote (Feed-Post veroeffentlichen)
        $r->post('/{id}/promote',         [AdminCoursePromoController::class, 'promoteCourse']);
        $r->post('/bundles/{id}/promote', [AdminCoursePromoController::class, 'promoteBundle']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

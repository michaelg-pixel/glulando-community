<?php
/**
 * glulando.de — Admin Course Routes v1.1
 * v1.1: + GET /{id}/detail fuer Editor-UI (Module + Lektionen geschachtelt)
 *
 * Gating: AdminCourseController prueft intern via FeatureService::hasPurchased
 * auf 'video_courses' (DS24-Produkt 75457). Frontend ruft zuerst /feature-status
 * auf und zeigt Upgrade-CTA falls nicht gekauft.
 */

use Glulando\Controllers\AdminCourseController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin/courses', function ($r) {
        // Feature-Gating-Status (nicht gated)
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
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

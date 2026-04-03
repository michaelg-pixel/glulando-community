<?php
/**
 * glulando — Course Tool Routes v1.0
 * Mini-Tools die zu Videokursen gehoeren
 */

use Glulando\Controllers\CourseToolController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member: Tools eines Kurses laden + rendern
    $router->group('/api/v1', function ($r) {
        $r->get('/course/{id}/tools', [CourseToolController::class, 'listTools']);
        $r->get('/tool/{id}/render', [CourseToolController::class, 'renderTool']);
    }, [new AuthMiddleware()]);

    // Admin: Tools generieren
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/course/{id}/generate-tools', [CourseToolController::class, 'generateTools']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

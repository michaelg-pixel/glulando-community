<?php
/**
 * glulando — Course Tool Routes v1.1
 * v1.1: + Tool-Report/Regenerate Endpoint
 * Mini-Tools die zu Videokursen gehoeren
 */

use Glulando\Controllers\CourseToolController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member: Tools laden, rendern, melden
    $router->group('/api/v1', function ($r) {
        $r->get('/course/{id}/tools', [CourseToolController::class, 'listTools']);
        $r->get('/tool/{id}/render', [CourseToolController::class, 'renderTool']);
        $r->post('/tool/{id}/report', [CourseToolController::class, 'reportTool']);
    }, [new AuthMiddleware()]);

    // Admin: Tools generieren
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/course/{id}/generate-tools', [CourseToolController::class, 'generateTools']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

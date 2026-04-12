<?php
/**
 * glulando — Tool Generator Routes v1.1
 * v1.1: + listCourses, + linkCourse
 */

use Glulando\Controllers\ToolGeneratorController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // Admin Tool Generator
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/tools/courses', [ToolGeneratorController::class, 'listCourses']);
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->put('/tools/generated/{id}/link-course', [ToolGeneratorController::class, 'linkCourse']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Member Tool Generator
    $router->group('/api/v1', function ($r) {
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);
    }, [new AuthMiddleware()]);
};

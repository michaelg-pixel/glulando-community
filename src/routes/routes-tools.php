<?php
/**
 * glulando — Tool Generator Routes v1.3
 * v1.3: + PUT /admin/tools/generated/{id}/link-space (Space-Zuordnung)
 * v1.2: + GET /api/v1/community/tools (read-only Kachel-Liste fuer Spaces)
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
        $r->put('/tools/generated/{id}/link-space', [ToolGeneratorController::class, 'linkSpace']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Member Tool Generator
    $router->group('/api/v1', function ($r) {
        $r->post('/tools/generate', [ToolGeneratorController::class, 'generate']);
        $r->get('/tools/generated', [ToolGeneratorController::class, 'index']);
        $r->get('/tools/generated/{id}', [ToolGeneratorController::class, 'show']);
        $r->post('/tools/generated/{id}/regenerate', [ToolGeneratorController::class, 'regenerate']);
        $r->delete('/tools/generated/{id}', [ToolGeneratorController::class, 'delete']);

        // Read-only Tool-Kacheln fuer Community-Spaces (alle eingeloggten Mitglieder)
        $r->get('/community/tools', [ToolGeneratorController::class, 'communityTools']);
    }, [new AuthMiddleware()]);
};

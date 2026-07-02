<?php
/**
 * glulando.de — Builder Admin Routes v1.1 (02.07.2026)
 *
 * KI-Funnel/Page-Builder — Admin-CRUD + KI (tenant-scoped).
 *   GET    /api/v1/admin/builder/pages
 *   GET    /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/pages
 *   PATCH  /api/v1/admin/builder/pages/{id}
 *   DELETE /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/ai/generate     (v1.1)
 *   POST   /api/v1/admin/builder/ai/edit-block   (v1.1)
 *
 * Statische /ai/-Routen VOR den {id}-Wildcards registriert.
 */

use Glulando\Controllers\BuilderPageController;
use Glulando\Controllers\BuilderAiController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        // Statisch zuerst (Regel: vor Wildcards)
        $r->post('/builder/ai/generate',   [BuilderAiController::class, 'generate']);
        $r->post('/builder/ai/edit-block', [BuilderAiController::class, 'editBlock']);

        $r->get('/builder/pages',         [BuilderPageController::class, 'list']);
        $r->post('/builder/pages',        [BuilderPageController::class, 'create']);
        $r->get('/builder/pages/{id}',    [BuilderPageController::class, 'get']);
        $r->patch('/builder/pages/{id}',  [BuilderPageController::class, 'update']);
        $r->delete('/builder/pages/{id}', [BuilderPageController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

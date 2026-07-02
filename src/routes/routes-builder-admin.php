<?php
/**
 * glulando.de — Builder Admin Routes v1.0 (02.07.2026)
 *
 * KI-Funnel/Page-Builder Phase 1 — Admin-CRUD (tenant-scoped).
 *   GET    /api/v1/admin/builder/pages
 *   GET    /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/pages
 *   PATCH  /api/v1/admin/builder/pages/{id}
 *   DELETE /api/v1/admin/builder/pages/{id}
 */

use Glulando\Controllers\BuilderPageController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/builder/pages',         [BuilderPageController::class, 'list']);
        $r->get('/builder/pages/{id}',    [BuilderPageController::class, 'get']);
        $r->post('/builder/pages',        [BuilderPageController::class, 'create']);
        $r->patch('/builder/pages/{id}',  [BuilderPageController::class, 'update']);
        $r->delete('/builder/pages/{id}', [BuilderPageController::class, 'delete']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

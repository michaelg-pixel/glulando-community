<?php
/**
 * glulando — Business Builder Routes v1.0
 * Full-Stack KI Business Builder
 */

use Glulando\Controllers\BusinessBuilderController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->post('/business-builder/plan', [BusinessBuilderController::class, 'plan']);
        $r->post('/business-builder/execute', [BusinessBuilderController::class, 'execute']);
        $r->get('/business-builder/progress/{id}', [BusinessBuilderController::class, 'progress']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

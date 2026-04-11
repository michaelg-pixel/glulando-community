<?php
/**
 * glulando — Launch Counter + Content + Cron Routes
 */

use Glulando\Controllers\LaunchCounterController;
use Glulando\Controllers\LaunchContentController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member: live counter
    $router->get('/api/v1/launch/slots', [LaunchCounterController::class, 'getSlots'], [new AuthMiddleware()]);

    // Cron (no auth, secret-protected)
    $router->get('/api/v1/cron/launch', [LaunchCounterController::class, 'cron']);

    // Admin: counter management
    $router->patch('/api/v1/admin/launch/slots', [LaunchCounterController::class, 'updateSlots'], [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Admin: draft content management (static routes BEFORE wildcard)
    $router->post('/api/v1/admin/launch/generate-drafts', [LaunchContentController::class, 'generateDrafts'], [new AuthMiddleware(), RoleMiddleware::admin()]);
    $router->get('/api/v1/admin/launch/drafts', [LaunchContentController::class, 'getDrafts'], [new AuthMiddleware(), RoleMiddleware::admin()]);
    $router->patch('/api/v1/admin/launch/drafts/{index}', [LaunchContentController::class, 'updateDraft'], [new AuthMiddleware(), RoleMiddleware::admin()]);
    $router->post('/api/v1/admin/launch/drafts/{index}/image', [LaunchContentController::class, 'generateImage'], [new AuthMiddleware(), RoleMiddleware::admin()]);
};

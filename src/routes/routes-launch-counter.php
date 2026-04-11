<?php
/**
 * glulando — Launch Counter + Cron Routes
 */

use Glulando\Controllers\LaunchCounterController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member: live counter
    $router->get('/api/v1/launch/slots', [LaunchCounterController::class, 'getSlots'], [new AuthMiddleware()]);

    // Admin: update counter
    $router->patch('/api/v1/admin/launch/slots', [LaunchCounterController::class, 'updateSlots'], [new AuthMiddleware(), RoleMiddleware::admin()]);

    // Cron: daily push scheduler + auto-increment (protected by secret, no auth middleware)
    $router->get('/api/v1/cron/launch', [LaunchCounterController::class, 'cron']);
};

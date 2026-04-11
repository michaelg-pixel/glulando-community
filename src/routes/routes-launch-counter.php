<?php
/**
 * glulando — Launch Counter Routes
 */

use Glulando\Controllers\LaunchCounterController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->get('/api/v1/launch/slots', [LaunchCounterController::class, 'getSlots'], [new AuthMiddleware()]);
    $router->patch('/api/v1/admin/launch/slots', [LaunchCounterController::class, 'updateSlots'], [new AuthMiddleware(), RoleMiddleware::admin()]);
};

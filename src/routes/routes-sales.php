<?php
/**
 * glulando.de — Sales Tracking Routes v1.1
 * v1.1: Bugfix — AdminMiddleware existiert nicht, nutze RoleMiddleware::admin()
 * Member: POST /sales/track-click
 * Admin:  GET  /admin/sales-signals/stats
 */

use Glulando\Controllers\SalesTrackingController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    // Member: Klick-Tracking
    $router->group('/api/v1', function ($r) {
        $r->post('/sales/track-click', [SalesTrackingController::class, 'trackClick']);
    }, [new AuthMiddleware()]);

    // Admin: Sales-Signal-Statistiken
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/sales-signals/stats', [SalesTrackingController::class, 'adminStats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

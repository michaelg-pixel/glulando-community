<?php
/**
 * glulando.de — Sales Tracking Routes v1.0
 * Member: POST /sales/track-click (Checkout-Klick tracken)
 * Admin:  GET  /admin/sales-signals/stats (Dashboard-Widget)
 */

use Glulando\Controllers\SalesTrackingController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\AdminMiddleware;

return function ($router) {

    // Member: Klick-Tracking
    $router->group('/api/v1', function ($r) {
        $r->post('/sales/track-click', [SalesTrackingController::class, 'trackClick']);
    }, [new AuthMiddleware()]);

    // Admin: Sales-Signal-Statistiken
    $router->group('/api/v1', function ($r) {
        $r->get('/admin/sales-signals/stats', [SalesTrackingController::class, 'adminStats']);
    }, [new AuthMiddleware(), new AdminMiddleware()]);
};

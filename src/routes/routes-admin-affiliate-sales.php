<?php
/**
 * glulando.de — Admin Affiliate Sales Routes v1.0 (Lite)
 * GET /admin/affiliate-sales            — Liste
 * GET /admin/affiliate-sales/summary    — Aggregat (Stats, by_day, top_products, top_members)
 */

use Glulando\Controllers\AffiliateSalesController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/affiliate-sales', [AffiliateSalesController::class, 'index']);
        $r->get('/affiliate-sales/summary', [AffiliateSalesController::class, 'summary']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

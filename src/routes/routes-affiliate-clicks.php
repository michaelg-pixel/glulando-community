<?php
/**
 * routes-affiliate-clicks.php v1.1 (LITE Phase 3.4)
 * v1.1: + /api/v1/community/affiliate-feed-meta (auth, fuer Frontend-Renderer)
 * v1.0: Click-Tracking + Stats.
 */

use Glulando\Controllers\AffiliateClickController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // PUBLIC: Klick-Tracking + Redirect (auch fuer Gaeste)
    $router->get('/api/v1/affiliate/click/{product_id}', [AffiliateClickController::class, 'track']);

    // AUTH: Feed-Meta fuer Frontend-Renderer (Member + Admin)
    $router->group('/api/v1/community', function ($r) {
        $r->get('/affiliate-feed-meta', [AffiliateClickController::class, 'feedMeta']);
    }, [new AuthMiddleware()]);

    // ADMIN: Stats pro Produkt (Step 6 Analytics)
    $router->group('/api/v1/admin/affiliate-products', function ($r) {
        $r->get('/{id}/stats', [AffiliateClickController::class, 'stats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

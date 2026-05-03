<?php
/**
 * routes-affiliate-clicks.php v1.2 (LITE Phase 3.5)
 * v1.2: + /admin/affiliate-products/stats-overview (Bulk-Stats für Produkt-Karten)
 *        WICHTIG: static route VOR /{id}/stats (Wildcard) registrieren!
 * v1.1: + /api/v1/community/affiliate-feed-meta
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

    // ADMIN: Stats — STATIC vor WILDCARD!
    $router->group('/api/v1/admin/affiliate-products', function ($r) {
        $r->get('/stats-overview', [AffiliateClickController::class, 'statsOverview']);
        $r->get('/{id}/stats',     [AffiliateClickController::class, 'stats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

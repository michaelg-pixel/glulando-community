<?php
/**
 * routes-affiliate-clicks.php v1.0 (LITE Phase 3.4)
 * Klick-Tracking-Endpoint fuer KI-empfohlene DS24-Produkte.
 * + Stats-Endpoint fuer Admin (Step 6 Analytics).
 */

use Glulando\Controllers\AffiliateClickController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // PUBLIC: Klick-Tracking + Redirect (auch fuer Gaeste, user_id NULL bei nicht eingeloggt)
    $router->get('/api/v1/affiliate/click/{product_id}', [AffiliateClickController::class, 'track']);

    // ADMIN: Stats pro Produkt (fuer Step 6 Analytics-UI)
    $router->group('/api/v1/admin/affiliate-products', function ($r) {
        $r->get('/{id}/stats', [AffiliateClickController::class, 'stats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

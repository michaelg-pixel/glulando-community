<?php
/**
 * glulando — Member Spaces Ext Routes v1.0
 * Ergaenzt die in routes-member.php fehlenden Space-Endpunkte:
 *   POST /spaces/{id}/checkout       — DS24-Checkout-URL fuer kostenpflichtige Spaces
 *   POST /spaces/{id}/redeem-points  — Punkte-Eintausch fuer Space-Zugang
 *   GET  /spaces/{id}/preview        — Teaser/Preview (Premium-Vorschau)
 * Gleiches /api/v1-Group + AuthMiddleware wie routes-member.php.
 * Wird in api.php (MEMBER-Block) eingebunden.
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\SpaceCheckoutController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/spaces/{id}/checkout', [SpaceCheckoutController::class, 'createCheckout']);
        $r->post('/spaces/{id}/redeem-points', [SpaceCheckoutController::class, 'redeemPoints']);
        $r->get('/spaces/{id}/preview', [SpacesController::class, 'memberPreview']);
    }, [new AuthMiddleware()]);
};

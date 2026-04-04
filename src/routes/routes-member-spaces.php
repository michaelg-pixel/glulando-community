<?php
/**
 * glulando — Member Spaces Routes v1.4
 * v1.4: + POST /spaces/{id}/checkout — Stripe Checkout fuer Space-Kauf
 * v1.3: + GET /spaces/{id}/preview
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\SpaceCheckoutController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->post('/spaces/{id}/checkout', [SpaceCheckoutController::class, 'createCheckout']);
    $r->get('/spaces/{id}/preview', [SpacesController::class, 'memberPreview']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
    $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
    $r->post('/spaces/{id}/posts', [SpacesController::class, 'createSpacePost']);
};

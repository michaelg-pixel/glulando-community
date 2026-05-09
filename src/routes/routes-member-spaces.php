<?php
/**
 * glulando — Member Spaces Routes v1.6
 * v1.6: + POST /spaces/{id}/redeem-points — Punkte-Eintausch fuer Space-Zugang
 * v1.5: + POST /spaces/{id}/quality-check — Pre-Check vor dem Posten
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\SpaceCheckoutController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->post('/spaces/{id}/checkout', [SpaceCheckoutController::class, 'createCheckout']);
    $r->post('/spaces/{id}/redeem-points', [SpaceCheckoutController::class, 'redeemPoints']);
    $r->post('/spaces/{id}/quality-check', [SpacesController::class, 'qualityPreCheck']);
    $r->get('/spaces/{id}/preview', [SpacesController::class, 'memberPreview']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
    $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
    $r->post('/spaces/{id}/posts', [SpacesController::class, 'createSpacePost']);
};

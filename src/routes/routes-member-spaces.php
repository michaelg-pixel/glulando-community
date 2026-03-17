<?php
/**
 * glulando — Member Spaces Routes v1.0
 */

use Glulando\Controllers\SpacesController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
};

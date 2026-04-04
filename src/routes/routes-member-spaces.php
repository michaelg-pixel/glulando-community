<?php
/**
 * glulando — Member Spaces Routes v1.1
 * v1.1: + /spaces/{id}/posts als Alias fuer /feed (WA-Dashboard Kompatibilitaet)
 */

use Glulando\Controllers\SpacesController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
    $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
};

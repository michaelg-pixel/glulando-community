<?php
/**
 * glulando — Member Spaces Routes v1.2
 * v1.2: + POST /spaces/{id}/posts — Post im Space erstellen (WA-Dashboard)
 * v1.1: + /spaces/{id}/posts GET Alias fuer /feed
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\PostController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
    $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
    $r->post('/spaces/{id}/posts', [SpacesController::class, 'createSpacePost']);
};

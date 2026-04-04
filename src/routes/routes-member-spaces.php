<?php
/**
 * glulando — Member Spaces Routes v1.3
 * v1.3: + GET /spaces/{id}/preview — Premium Space Vorschau (blurred posts + teaser)
 * v1.2: + POST /spaces/{id}/posts
 */

use Glulando\Controllers\SpacesController;
use Glulando\Controllers\PostController;

return function ($r) {
    $r->get('/spaces', [SpacesController::class, 'memberList']);
    $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
    $r->get('/spaces/{id}/preview', [SpacesController::class, 'memberPreview']);
    $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);
    $r->get('/spaces/{id}/posts', [SpacesController::class, 'memberFeed']);
    $r->post('/spaces/{id}/posts', [SpacesController::class, 'createSpacePost']);
};

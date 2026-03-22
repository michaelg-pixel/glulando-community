<?php
/**
 * glulando — Member Bubble Action Routes v1.0
 * Member kann eigene Posts/Kommentare ueber die Bubble loeschen.
 */

use Glulando\Controllers\MemberPostsController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1/member', function ($r) {
        $r->get('/posts', [MemberPostsController::class, 'listOwn']);
        $r->delete('/posts/{id}', [MemberPostsController::class, 'deleteOwn']);
        $r->delete('/comments/{id}', [MemberPostsController::class, 'deleteOwnComment']);
    }, [new AuthMiddleware()]);
};

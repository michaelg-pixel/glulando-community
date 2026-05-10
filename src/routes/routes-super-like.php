<?php
/**
 * glulando — Super-Like Routes v1.1
 * v1.1: + /posts/super-reactions (Batch-Endpoint fuer Anzeige im Feed)
 * v1.0: Super-Reaktionen via super_like_voucher.
 */

use Glulando\Controllers\SuperLikeController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/me/super-like-status',     [SuperLikeController::class, 'status']);
        $r->get('/posts/super-reactions',    [SuperLikeController::class, 'batch']); // statisch VOR {id}
        $r->post('/posts/{id}/super-like',   [SuperLikeController::class, 'apply']);
    }, [new AuthMiddleware()]);
};

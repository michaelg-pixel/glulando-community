<?php
/**
 * glulando — Super-Like Routes
 * Super-Reaktionen via super_like_voucher.
 */

use Glulando\Controllers\SuperLikeController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/me/super-like-status',     [SuperLikeController::class, 'status']);
        $r->post('/posts/{id}/super-like',   [SuperLikeController::class, 'apply']);
    }, [new AuthMiddleware()]);
};

<?php
/**
 * glulando — Post-Boost Routes
 * Endpoints fuer das Anwenden von Boost-Vouchern auf eigene Posts.
 */

use Glulando\Controllers\PostBoostController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->post('/posts/{id}/boost',         [PostBoostController::class, 'apply']);
        $r->post('/posts/{id}/boost/cancel',  [PostBoostController::class, 'cancel']);
        $r->get('/posts/boosted',             [PostBoostController::class, 'boosted']);
        $r->get('/me/boost-status',           [PostBoostController::class, 'status']);
    }, [new AuthMiddleware()]);

    // Public Cron-Endpoint (mit Secret)
    $router->get('/api/v1/cron/boost-cleanup', [PostBoostController::class, 'cleanup']);
};

<?php
/**
 * routes-countdown-posts.php v2.0
 * v2.0: FIX — full /api/v1/ prefix + AuthMiddleware via group
 */

use Glulando\Controllers\CountdownPostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member + Admin: aktive Countdowns lesen
    $router->group('/api/v1/community', function ($r) {
        $r->get('/countdown-posts', [CountdownPostController::class, 'active']);
    }, [new AuthMiddleware()]);

    // Admin only: Countdown setzen/entfernen
    $router->group('/api/v1/community/countdown-posts', function ($r) {
        $r->post('/{id}', [CountdownPostController::class, 'set']);
        $r->delete('/{id}', [CountdownPostController::class, 'remove']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

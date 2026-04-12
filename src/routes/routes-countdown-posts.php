<?php
/**
 * routes-countdown-posts.php v1.1
 * v1.1: AuthMiddleware hinzugefuegt
 */

use Glulando\Controllers\CountdownPostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function (\Glulando\Core\Router $router) {
    // Member: aktive Countdowns abrufen (braucht Auth fuer webapp_id)
    $router->group('/community', function ($r) {
        $r->get('/countdown-posts', [CountdownPostController::class, 'active']);
    }, [new AuthMiddleware()]);

    // Admin: Countdown setzen/entfernen
    $router->group('/community/countdown-posts', function ($r) {
        $r->post('/{id}', [CountdownPostController::class, 'set']);
        $r->delete('/{id}', [CountdownPostController::class, 'remove']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

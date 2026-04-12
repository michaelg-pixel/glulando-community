<?php
/**
 * routes-countdown-posts.php v1.2
 * v1.2: Simple routes with explicit middleware (groups break {id} param)
 */

use Glulando\Controllers\CountdownPostController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function (\Glulando\Core\Router $router) {
    $auth = [new AuthMiddleware()];
    $admin = [new AuthMiddleware(), RoleMiddleware::admin()];

    $router->get('/community/countdown-posts',       [CountdownPostController::class, 'active'],  $auth);
    $router->post('/community/countdown-posts/{id}',  [CountdownPostController::class, 'set'],     $admin);
    $router->delete('/community/countdown-posts/{id}',[CountdownPostController::class, 'remove'],  $admin);
};

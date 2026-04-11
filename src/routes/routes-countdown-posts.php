<?php
/**
 * routes-countdown-posts.php v1.0
 * Countdown-Timer auf Community-Posts
 */

use Glulando\Controllers\CountdownPostController;

return function (\Glulando\Core\Router $router) {
    $router->get('/community/countdown-posts',      [CountdownPostController::class, 'active']);
    $router->post('/community/countdown-posts/{id}', [CountdownPostController::class, 'set']);
    $router->delete('/community/countdown-posts/{id}', [CountdownPostController::class, 'remove']);
};

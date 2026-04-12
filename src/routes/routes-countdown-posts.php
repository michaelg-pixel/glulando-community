<?php
/**
 * routes-countdown-posts.php v1.3
 * v1.3: Back to simple routes — controller handles auth internally
 */

use Glulando\Controllers\CountdownPostController;

return function (\Glulando\Core\Router $router) {
    $router->get('/community/countdown-posts',        [CountdownPostController::class, 'active']);
    $router->post('/community/countdown-posts/{id}',  [CountdownPostController::class, 'set']);
    $router->delete('/community/countdown-posts/{id}',[CountdownPostController::class, 'remove']);
};

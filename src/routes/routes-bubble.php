<?php
/**
 * glulando — Bubble Routes v1
 * Agent Bubble config + future bubble endpoints
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
    }, [new AuthMiddleware()]);
};

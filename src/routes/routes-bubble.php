<?php
/**
 * glulando — Bubble Routes v2
 * v2: + /bubble/message (BubbleChatController — Coach-Persona + RAG)
 * v1: /bubble/config
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
    }, [new AuthMiddleware()]);
};

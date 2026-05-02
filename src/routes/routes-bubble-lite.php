<?php
/**
 * Routes: Lite Chat (LITE) — 02.05.2026
 * v1.1: + /bubble/message-with-image (Vision)
 * v1.0: Schlanker /bubble/message Endpoint fuer Admin-Home-Chat.
 * Ersetzt das gesamte alte Bubble-Routing (BubbleChatController etc.).
 */

use Glulando\Controllers\LiteChatController;
use Glulando\Middleware\AuthMiddleware;

return function (\Glulando\Core\Router $router) {
    $router->group('/api/v1', function ($r) {
        $c = new LiteChatController();
        $r->post('/bubble/message',            [$c, 'message']);
        $r->post('/bubble/message-with-image', [$c, 'messageWithImage']);
    }, [new AuthMiddleware()]);
};

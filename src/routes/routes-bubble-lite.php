<?php
/**
 * Routes: Lite Chat (LITE) — 30.04.2026
 * Schlanker /bubble/message Endpoint fuer Admin-Home-Chat.
 * Ersetzt das gesamte alte Bubble-Routing (BubbleChatController etc.).
 */

use Glulando\Controllers\LiteChatController;
use Glulando\Middleware\AuthMiddleware;

return function (\Glulando\Core\Router $router) {
    $router->group('/api/v1', function ($r) {
        $c = new LiteChatController();
        $r->post('/bubble/message', [$c, 'message']);
    }, [new AuthMiddleware()]);
};

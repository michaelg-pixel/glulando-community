<?php
/**
 * Routes: Lite Chat (LITE) — 08.05.2026
 * v1.2: + GET /bubble/history, DELETE /bubble/chat, DELETE /bubble/chat/message/{id}
 *       (Admin-Home Trash-Button + History-Persistierung)
 * v1.1: + /bubble/message-with-image (Vision)
 * v1.0: Schlanker /bubble/message Endpoint fuer Admin-Home-Chat.
 * Ersetzt das gesamte alte Bubble-Routing (BubbleChatController etc.).
 */

use Glulando\Controllers\LiteChatController;
use Glulando\Controllers\LiteChatHistoryController;
use Glulando\Middleware\AuthMiddleware;

return function (\Glulando\Core\Router $router) {
    $router->group('/api/v1', function ($r) {
        $chat = new LiteChatController();
        $r->post('/bubble/message',            [$chat, 'message']);
        $r->post('/bubble/message-with-image', [$chat, 'messageWithImage']);

        $hist = new LiteChatHistoryController();
        $r->get('/bubble/history',                  [$hist, 'history']);
        $r->delete('/bubble/chat',                  [$hist, 'deleteAll']);
        $r->delete('/bubble/chat/message/{id}',     [$hist, 'deleteMessage']);
    }, [new AuthMiddleware()]);
};

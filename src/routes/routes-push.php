<?php
/**
 * glulando — Push Notification Routes v2.1
 * v2.1: + subscriber-count for social proof (member auth)
 */

use Glulando\Controllers\PushController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);

    $router->group('/api/v1/push', function ($r) {
        $r->post('/subscribe', [PushController::class, 'subscribe']);
        $r->post('/unsubscribe', [PushController::class, 'unsubscribe']);
        $r->post('/invite-notify', [PushController::class, 'inviteNotify']);
        $r->get('/subscriber-count', [PushController::class, 'subscriberCount']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/admin/push', function ($r) {
        $r->post('/test', [PushController::class, 'testPush']);
        $r->post('/broadcast', [PushController::class, 'broadcast']);
        $r->get('/stats', [PushController::class, 'stats']);
        $r->post('/generate-image', [PushController::class, 'generateImage']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

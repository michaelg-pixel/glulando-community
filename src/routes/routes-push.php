<?php
/**
 * glulando — Push Notification Routes v2
 * v2: + generate-image endpoint
 * Member: vapid-key (public), subscribe/unsubscribe (auth)
 * Admin: test, broadcast, stats, generate-image
 */

use Glulando\Controllers\PushController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // VAPID Key — public (kein Auth noetig)
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);

    // Member endpoints — MIT Auth
    $router->group('/api/v1/push', function ($r) {
        $r->post('/subscribe', [PushController::class, 'subscribe']);
        $r->post('/unsubscribe', [PushController::class, 'unsubscribe']);
        $r->post('/invite-notify', [PushController::class, 'inviteNotify']);
    }, [new AuthMiddleware()]);

    // Admin endpoints
    $router->group('/api/v1/admin/push', function ($r) {
        $r->post('/test', [PushController::class, 'testPush']);
        $r->post('/broadcast', [PushController::class, 'broadcast']);
        $r->get('/stats', [PushController::class, 'stats']);
        $r->post('/generate-image', [PushController::class, 'generateImage']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

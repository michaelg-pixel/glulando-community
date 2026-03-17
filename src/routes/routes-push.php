<?php
/**
 * glulando — Push Notification Routes
 * Member: vapid-key, subscribe, unsubscribe
 * Admin: test, broadcast, stats (via admin group)
 */

use Glulando\Controllers\PushController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member endpoints (kein Auth noetig fuer vapid-key)
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);
    $router->post('/api/v1/push/subscribe', [PushController::class, 'subscribe']);
    $router->post('/api/v1/push/unsubscribe', [PushController::class, 'unsubscribe']);

    // Admin endpoints (mit Auth)
    $router->group('/api/v1/admin/push', function ($r) {
        $r->post('/test', [PushController::class, 'testPush']);
        $r->post('/broadcast', [PushController::class, 'broadcast']);
        $r->get('/stats', [PushController::class, 'stats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

<?php
/**
 * glulando — Push Notification Routes
 * Member: vapid-key, subscribe, unsubscribe
 * Admin: test, broadcast, stats
 */

use Glulando\Controllers\PushController;

return function ($router) {
    // Member endpoints (Login noetig)
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);
    $router->post('/api/v1/push/subscribe', [PushController::class, 'subscribe']);
    $router->post('/api/v1/push/unsubscribe', [PushController::class, 'unsubscribe']);

    // Admin endpoints
    $router->post('/admin/api/push/test', [PushController::class, 'testPush']);
    $router->post('/admin/api/push/broadcast', [PushController::class, 'broadcast']);
    $router->get('/admin/api/push/stats', [PushController::class, 'stats']);
};

<?php
/**
 * glulando — Push Notification Routes
 * Public: vapid-key, subscribe, unsubscribe (Member-Auth)
 * Admin: test, broadcast, stats
 */

use Glulando\Controllers\PushController;

return function ($r) {
    // Public / Member endpoints (in api.php unter /api/push gemountet)
    $r->get('/vapid-key', [PushController::class, 'vapidKey']);
    $r->post('/subscribe', [PushController::class, 'subscribe']);
    $r->post('/unsubscribe', [PushController::class, 'unsubscribe']);
};

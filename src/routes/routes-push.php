<?php
/**
 * glulando — Push Notification Routes v2.3
 * v2.3: + Push-only registration endpoint (no auth required)
 * v2.2: + Push Funnel Routes (KI-Serien Generator)
 * v2.1: + subscriber-count for social proof (member auth)
 */

use Glulando\Controllers\PushController;
use Glulando\Controllers\PushFunnelController;
use Glulando\Controllers\PushRegisterController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Public (no auth)
    $router->get('/api/v1/push/vapid-key', [PushController::class, 'vapidKey']);
    $router->post('/api/v1/push/register', [PushRegisterController::class, 'register']);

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

        // Push Funnel — KI-Serien Generator
        $r->post('/funnel/generate',        [PushFunnelController::class, 'generate']);
        $r->get('/funnel/series',           [PushFunnelController::class, 'listSeries']);
        $r->post('/funnel/series',          [PushFunnelController::class, 'saveSeries']);
        $r->delete('/funnel/series/{id}',   [PushFunnelController::class, 'deleteSeries']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

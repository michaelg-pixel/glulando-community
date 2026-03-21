<?php
/**
 * glulando — Bubble Routes v3
 * v3: + /bubble/track-click, + /admin/bubble/revenue (Revenue Dashboard API)
 * v2: + /bubble/message
 * v1: /bubble/config
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member-facing
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
        $r->post('/bubble/track-click', [BubbleConfigController::class, 'trackProductClick']);
    }, [new AuthMiddleware()]);

    // Admin Revenue Dashboard
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/bubble/revenue', [BubbleRevenueController::class, 'dashboard']);
        $r->get('/bubble/revenue/top-products', [BubbleRevenueController::class, 'topProducts']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

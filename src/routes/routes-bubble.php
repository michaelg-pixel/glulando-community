<?php
/**
 * glulando — Bubble Routes v4
 * v4: + /bubble/micro-content (Daily Nuggets, Quiz, Weekly Report)
 * v3: + /bubble/track-click, + /admin/bubble/revenue
 * v2: + /bubble/message
 * v1: /bubble/config
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Controllers\MicroContentController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member-facing
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
        $r->post('/bubble/track-click', [BubbleConfigController::class, 'trackProductClick']);
        $r->get('/bubble/micro-content', [MicroContentController::class, 'today']);
        $r->post('/bubble/micro-content/{id}/answer', [MicroContentController::class, 'answerQuiz']);
    }, [new AuthMiddleware()]);

    // Admin Revenue Dashboard
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/bubble/revenue', [BubbleRevenueController::class, 'dashboard']);
        $r->get('/bubble/revenue/top-products', [BubbleRevenueController::class, 'topProducts']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

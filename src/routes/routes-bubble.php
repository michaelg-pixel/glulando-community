<?php
/**
 * glulando — Bubble Routes v5
 * v5: + /bubble/onboarding-status (7-Tage Onboarding)
 * v4: + /bubble/micro-content
 * v3: + /bubble/track-click, + /admin/bubble/revenue
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Controllers\MicroContentController;
use Glulando\Controllers\BubbleOnboardingController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
        $r->post('/bubble/track-click', [BubbleConfigController::class, 'trackProductClick']);
        $r->get('/bubble/micro-content', [MicroContentController::class, 'today']);
        $r->post('/bubble/micro-content/{id}/answer', [MicroContentController::class, 'answerQuiz']);
        $r->get('/bubble/onboarding-status', [BubbleOnboardingController::class, 'status']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/admin', function ($r) {
        $r->get('/bubble/revenue', [BubbleRevenueController::class, 'dashboard']);
        $r->get('/bubble/revenue/top-products', [BubbleRevenueController::class, 'topProducts']);
        $r->get('/bubble/onboarding-stats', [BubbleOnboardingController::class, 'adminStats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

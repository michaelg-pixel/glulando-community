<?php
/**
 * glulando — Bubble Routes v7
 * v7: + /admin/autopilot/* (Autopilot config, status, report)
 * v6: + /bubble/buddies
 * v5: + /bubble/onboarding-status
 * v4: + /bubble/micro-content
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Controllers\MicroContentController;
use Glulando\Controllers\BubbleOnboardingController;
use Glulando\Controllers\BuddyController;
use Glulando\Controllers\AutopilotController;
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
        $r->get('/bubble/buddies', [BuddyController::class, 'pending']);
        $r->post('/bubble/buddies/{id}/respond', [BuddyController::class, 'respond']);
    }, [new AuthMiddleware()]);

    $router->group('/api/v1/admin', function ($r) {
        $r->get('/bubble/revenue', [BubbleRevenueController::class, 'dashboard']);
        $r->get('/bubble/revenue/top-products', [BubbleRevenueController::class, 'topProducts']);
        $r->get('/bubble/onboarding-stats', [BubbleOnboardingController::class, 'adminStats']);
        $r->get('/autopilot/config', [AutopilotController::class, 'getConfig']);
        $r->patch('/autopilot/config', [AutopilotController::class, 'updateConfig']);
        $r->get('/autopilot/status', [AutopilotController::class, 'status']);
        $r->get('/autopilot/report', [AutopilotController::class, 'report']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};

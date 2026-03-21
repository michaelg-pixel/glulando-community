<?php
/**
 * glulando — Bubble Routes v13
 * v13: + Chat loeschen + Emoji-Reaktionen
 * v12: + GET /bubble/history — Chat-Verlauf laden
 * v11: + /bubble/keywords (GET) + /bubble/keywords/learn (POST)
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleChatManageController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Controllers\MicroContentController;
use Glulando\Controllers\BubbleOnboardingController;
use Glulando\Controllers\BuddyController;
use Glulando\Controllers\AutopilotController;
use Glulando\Controllers\BubbleVoiceController;
use Glulando\Controllers\BubbleEditorController;
use Glulando\Controllers\SuperAdminBubbleController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {
    // Member-facing
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->get('/bubble/history', [BubbleConfigController::class, 'getHistory']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
        $r->post('/bubble/track-click', [BubbleConfigController::class, 'trackProductClick']);
        $r->get('/bubble/micro-content', [MicroContentController::class, 'today']);
        $r->post('/bubble/micro-content/{id}/answer', [MicroContentController::class, 'answerQuiz']);
        $r->get('/bubble/onboarding-status', [BubbleOnboardingController::class, 'status']);
        $r->get('/bubble/buddies', [BuddyController::class, 'pending']);
        $r->post('/bubble/buddies/{id}/respond', [BuddyController::class, 'respond']);
        $r->post('/bubble/voice', [BubbleVoiceController::class, 'synthesize']);
        $r->get('/bubble/voice/status', [BubbleVoiceController::class, 'status']);
        $r->post('/bubble/editor', [BubbleEditorController::class, 'generate']);
        $r->get('/bubble/keywords', [BubbleConfigController::class, 'getKeywords']);
        $r->post('/bubble/keywords/learn', [BubbleConfigController::class, 'learnKeyword']);

        // Chat-Verwaltung (loeschen + Reaktionen)
        $r->delete('/bubble/chat', [BubbleChatManageController::class, 'deleteAll']);
        $r->get('/bubble/chat/reactions', [BubbleChatManageController::class, 'getReactions']);
        // Statische Routen VOR wildcard {id}
        $r->delete('/bubble/chat/message/{id}', [BubbleChatManageController::class, 'deleteMessage']);
        $r->post('/bubble/chat/message/{id}/react', [BubbleChatManageController::class, 'addReaction']);
        $r->delete('/bubble/chat/message/{id}/react', [BubbleChatManageController::class, 'removeReaction']);
    }, [new AuthMiddleware()]);

    // Admin
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/bubble/settings', [BubbleConfigController::class, 'getSettings']);
        $r->patch('/bubble/settings', [BubbleConfigController::class, 'updateSettings']);
        $r->post('/bubble/avatar', [BubbleConfigController::class, 'uploadAvatar']);
        $r->delete('/bubble/avatar', [BubbleConfigController::class, 'removeAvatar']);
        $r->get('/bubble/revenue', [BubbleRevenueController::class, 'dashboard']);
        $r->get('/bubble/revenue/top-products', [BubbleRevenueController::class, 'topProducts']);
        $r->get('/bubble/onboarding-stats', [BubbleOnboardingController::class, 'adminStats']);
        $r->get('/autopilot/config', [AutopilotController::class, 'getConfig']);
        $r->patch('/autopilot/config', [AutopilotController::class, 'updateConfig']);
        $r->get('/autopilot/status', [AutopilotController::class, 'status']);
        $r->get('/autopilot/report', [AutopilotController::class, 'report']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // SuperAdmin
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/bubble/analytics', [SuperAdminBubbleController::class, 'analytics']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};

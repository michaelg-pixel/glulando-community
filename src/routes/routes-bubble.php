<?php
/**
 * glulando — Bubble Routes v20
 * v20: + Performance-Alerts Endpoint (proaktive Tipps)
 * v19: + Content-Actions (Kurs/Webinar/Funnel/VSL/Page direkt aus Bubble aendern)
 */

use Glulando\Controllers\BubbleConfigController;
use Glulando\Controllers\BubbleChatController;
use Glulando\Controllers\BubbleChatManageController;
use Glulando\Controllers\BubbleVisionController;
use Glulando\Controllers\BubbleRevenueController;
use Glulando\Controllers\BubbleAdminActionsController;
use Glulando\Controllers\BubbleContentActionsController;
use Glulando\Controllers\ContentPerformanceAlertsController;
use Glulando\Controllers\BubbleFeedbackController;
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
    $router->group('/api/v1', function ($r) {
        $r->get('/bubble/config', [BubbleConfigController::class, 'getConfig']);
        $r->get('/bubble/history', [BubbleConfigController::class, 'getHistory']);
        $r->post('/bubble/message', [BubbleChatController::class, 'message']);
        $r->post('/bubble/message-with-image', [BubbleVisionController::class, 'messageWithImage']);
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
        $r->delete('/bubble/chat', [BubbleChatManageController::class, 'deleteAll']);
        $r->get('/bubble/chat/reactions', [BubbleChatManageController::class, 'getReactions']);
        $r->delete('/bubble/chat/message/{id}', [BubbleChatManageController::class, 'deleteMessage']);
        $r->post('/bubble/chat/message/{id}/react', [BubbleChatManageController::class, 'addReaction']);
        $r->delete('/bubble/chat/message/{id}/react', [BubbleChatManageController::class, 'removeReaction']);
        $r->post('/bubble/feedback', [BubbleFeedbackController::class, 'submitFeedback']);
        $r->post('/bubble/pin', [BubbleFeedbackController::class, 'pinToKnowledge']);
    }, [new AuthMiddleware()]);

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
        // Performance-Alerts (proaktive Tipps)
        $r->get('/bubble/performance-alerts', [ContentPerformanceAlertsController::class, 'getAlerts']);
        // Community-Aktionen
        $r->get('/bubble/actions/spaces', [BubbleAdminActionsController::class, 'listSpaces']);
        $r->get('/bubble/actions/posts', [BubbleAdminActionsController::class, 'listPosts']);
        $r->post('/bubble/actions/posts', [BubbleAdminActionsController::class, 'createPost']);
        $r->delete('/bubble/actions/posts/{id}', [BubbleAdminActionsController::class, 'deletePost']);
        $r->patch('/bubble/actions/posts/{id}/pin', [BubbleAdminActionsController::class, 'togglePin']);
        $r->delete('/bubble/actions/comments/{id}', [BubbleAdminActionsController::class, 'deleteComment']);
        // Content-Aktionen (Kurs/Webinar/Funnel/VSL/Page)
        $r->post('/bubble/content-actions/execute', [BubbleContentActionsController::class, 'execute']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/bubble/analytics', [SuperAdminBubbleController::class, 'analytics']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);
};

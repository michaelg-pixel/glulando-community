<?php
/**
 * glulando — Member Routes v2.3 (Auth Required, kein Admin)
 * v2.3: Quiz RAG Explain Endpoint
 * v2.2: Credit Estimate + Costs Endpoints
 * v2.1: Member VSL Endpoints (my-vsls, status polling)
 */

use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\OnboardingController;
use Glulando\Controllers\ChatController;
use Glulando\Controllers\PostController;
use Glulando\Controllers\CommentController;
use Glulando\Controllers\LikeController;
use Glulando\Controllers\CreditController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\CourseController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\MemberVslController;
use Glulando\Controllers\CoachingController;
use Glulando\Controllers\GroupCoachingController;
use Glulando\Controllers\QuizController;
use Glulando\Controllers\QuizRagController;
use Glulando\Controllers\AssetController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\AddOnController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\VideoPlayerController;
use Glulando\Controllers\CertificateController;
use Glulando\Controllers\ProductAgentController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    $router->group('/api/v1', function ($r) {
        // User & WebApp
        $r->get('/users/me', [AuthController::class, 'me']);
        $r->patch('/users/me', [AuthController::class, 'updateMe']);
        $r->get('/users', [UserController::class, 'index']);
        $r->get('/users/{id}', [UserController::class, 'show']);
        $r->patch('/users/{id}', [UserController::class, 'update']);
        $r->delete('/users/{id}', [UserController::class, 'delete']);
        $r->get('/users/{id}/credits', [UserController::class, 'credits']);
        $r->get('/webapp', [WebAppController::class, 'current']);
        $r->patch('/webapp', [WebAppController::class, 'update']);
        $r->get('/webapp/stats', [WebAppController::class, 'stats']);
        $r->get('/features', [FeatureController::class, 'index']);
        $r->get('/domains', [CustomDomainController::class, 'index']);
        $r->post('/upload/voice', [UploadController::class, 'uploadVoice']);

        // Affiliate
        $r->get('/affiliate/dashboard', [AffiliateController::class, 'dashboard']);
        $r->post('/affiliate/register', [AffiliateController::class, 'register']);
        $r->patch('/affiliate/settings', [AffiliateController::class, 'updateSettings']);
        $r->get('/affiliate/links', [AffiliateController::class, 'generateLinks']);
        $r->get('/affiliate/assets', [AffiliateController::class, 'assets']);

        // Onboarding
        $r->get('/onboarding/status', [OnboardingController::class, 'status']);
        $r->post('/onboarding/start', [OnboardingController::class, 'start']);
        $r->post('/onboarding/message', [OnboardingController::class, 'message']);
        $r->post('/onboarding/complete', [OnboardingController::class, 'complete']);
        $r->post('/onboarding/quick-win', [OnboardingController::class, 'quickWin']);

        // Chat
        $r->post('/chat/message', [ChatController::class, 'message']);
        $r->post('/chat/upload-image', [ChatController::class, 'uploadImage']);
        $r->get('/chat/history', [ChatController::class, 'history']);
        $r->get('/chat/agents', [ChatController::class, 'agents']);
        $r->get('/chat/models', [ChatController::class, 'availableModels']);
        $r->delete('/chat/history', [ChatController::class, 'clearHistory']);
        $r->get('/chat/memory', [ChatController::class, 'getMemory']);
        $r->delete('/chat/memory', [ChatController::class, 'clearMemory']);
        $r->delete('/chat/memory/{key}', [ChatController::class, 'deleteMemoryKey']);

        // Feed & Posts
        $r->get('/feed', [PostController::class, 'feed']);
        $r->post('/posts', [PostController::class, 'create']);
        $r->get('/posts/{id}', [PostController::class, 'show']);
        $r->patch('/posts/{id}', [PostController::class, 'update']);
        $r->delete('/posts/{id}', [PostController::class, 'delete']);
        $r->post('/posts/{id}/like', [LikeController::class, 'toggle']);
        $r->post('/posts/{id}/pin', [PostController::class, 'pin']);
        $r->post('/posts/{id}/comments', [CommentController::class, 'create']);
        $r->patch('/comments/{id}', [CommentController::class, 'update']);
        $r->delete('/comments/{id}', [CommentController::class, 'delete']);

        // Coaching
        $r->get('/coaching/sessions', [CoachingController::class, 'memberSessions']);
        $r->get('/coaching/sessions/{id}', [CoachingController::class, 'memberShowSession']);
        $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'memberSendMessage']);
        $r->post('/coaching/sessions/{id}/read', [CoachingController::class, 'memberMarkRead']);

        // Group Coaching
        $r->get('/group-coaching', [GroupCoachingController::class, 'listAvailableRooms']);
        $r->post('/group-coaching/{id}/join', [GroupCoachingController::class, 'joinRoom']);
        $r->post('/group-coaching/{id}/leave', [GroupCoachingController::class, 'leaveRoom']);
        $r->post('/group-coaching/{id}/messages', [GroupCoachingController::class, 'sendMessage']);
        $r->get('/group-coaching/{id}/messages', [GroupCoachingController::class, 'getMessages']);
        $r->post('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'raiseHand']);
        $r->delete('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'lowerHand']);

        // Credits
        $r->post('/credits/estimate', [CreditController::class, 'estimate']);
        $r->get('/credits/costs', [CreditController::class, 'costs']);
        $r->get('/credits/balance', [CreditController::class, 'balance']);
        $r->get('/credits/history', [CreditController::class, 'history']);
        $r->get('/credits/packages', [CreditController::class, 'packages']);
        $r->post('/credits/purchase', [CreditController::class, 'purchase']);
        $r->get('/credits/verify/{session}', [CreditController::class, 'verify']);

        // Notifications
        $r->get('/notifications', [NotificationController::class, 'index']);
        $r->patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        $r->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        $r->get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);

        // Courses
        $r->get('/courses', [CourseController::class, 'index']);
        $r->get('/courses/my/progress', [CourseController::class, 'myProgress']);
        $r->get('/courses/{id}', [CourseController::class, 'show']);
        $r->post('/courses/{id}/progress', [CourseController::class, 'saveProgress']);
        $r->post('/courses/{id}/complete', [CourseController::class, 'completeVideo']);

        // Quizzes
        $r->get('/quizzes/course/{courseId}', [QuizController::class, 'byCourse']);
        $r->get('/quizzes/{id}', [QuizController::class, 'memberShow']);
        $r->post('/quizzes/{id}/start', [QuizController::class, 'start']);
        $r->post('/quizzes/{id}/submit', [QuizController::class, 'submit']);
        $r->get('/quizzes/{id}/attempts', [QuizController::class, 'myAttempts']);
        $r->get('/quizzes/{id}/gate-status', [QuizController::class, 'gateStatus']);
        $r->post('/quizzes/question/{id}/explain', [QuizRagController::class, 'explainAnswer']);

        // Certificates
        $r->get('/courses/{courseId}/certificate/status', [CertificateController::class, 'memberStatus']);
        $r->post('/courses/{courseId}/certificate/claim', [CertificateController::class, 'claim']);
        $r->get('/certificates/{number}', [CertificateController::class, 'renderHtml']);

        // Assets
        $r->get('/assets', [AssetController::class, 'index']);
        $r->get('/assets/stats', [AssetController::class, 'stats']);
        $r->get('/assets/{id}', [AssetController::class, 'show']);
        $r->get('/assets/{id}/download', [AssetController::class, 'download']);
        $r->get('/assets/{id}/items/{itemId}', [AssetController::class, 'downloadItem']);
        $r->delete('/assets/{id}', [AssetController::class, 'delete']);

        // Webinars & VSLs
        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->get('/webinars/{id}', [WebinarController::class, 'show']);
        $r->post('/webinars/{id}/register', [WebinarController::class, 'register']);
        $r->get('/vsls/{id}', [VslController::class, 'show']);

        // ── Member VSLs (eigene erstellte VSLs) ───────────────────
        $r->get('/my-vsls', [MemberVslController::class, 'index']);
        $r->get('/my-vsls/{id}', [MemberVslController::class, 'show']);
        $r->get('/my-vsls/{id}/status', [MemberVslController::class, 'status']);

        // ── Video Player (Kurs + Webinar) ─────────────────────────
        $r->get('/member/watch-progress/{video_id}', [VideoPlayerController::class, 'getProgress']);
        $r->post('/member/watch-progress', [VideoPlayerController::class, 'saveProgress']);
        $r->post('/agent/video-complete', [VideoPlayerController::class, 'videoComplete']);
        $r->get('/member/webinar/{id}/config', [VideoPlayerController::class, 'webinarConfig']);
        $r->post('/member/webinar/{id}/progress', [VideoPlayerController::class, 'saveWebinarProgress']);
        $r->post('/member/webinar-expired', [VideoPlayerController::class, 'webinarExpired']);

        // Support
        $r->post('/support/tickets', [SupportController::class, 'createTicket']);
        $r->get('/support/tickets', [SupportController::class, 'myTickets']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'showTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'sendMessage']);
        $r->post('/support/tickets/{id}/rate', [SupportController::class, 'rateTicket']);
        $r->post('/support/tickets/{id}/close', [SupportController::class, 'closeTicket']);

        // Privacy / DSGVO
        $r->get('/privacy/my-data', [ComplianceController::class, 'exportMyData']);
        $r->post('/privacy/delete-request', [ComplianceController::class, 'requestDeletion']);
        $r->get('/privacy/delete-status', [ComplianceController::class, 'deletionStatus']);
        $r->get('/privacy/consents', [ComplianceController::class, 'myConsents']);
        $r->post('/privacy/consents', [ComplianceController::class, 'updateConsent']);

        // Content Calendar
        $r->get('/content-calendar', [AddOnController::class, 'contentIndex']);
        $r->post('/content-calendar', [AddOnController::class, 'contentCreate']);
        $r->patch('/content-calendar/{id}', [AddOnController::class, 'contentUpdate']);
        $r->delete('/content-calendar/{id}', [AddOnController::class, 'contentDelete']);
        $r->get('/content-calendar/stats', [AddOnController::class, 'contentStats']);
        $r->post('/content-calendar/ai-ideas', [AddOnController::class, 'contentAiIdeas']);
        $r->post('/content-calendar/ai-caption', [AddOnController::class, 'contentAiCaption']);
        $r->patch('/content-calendar/{id}/schedule', [AddOnController::class, 'contentSchedule']);
        $r->patch('/content-calendar/{id}/publish', [AddOnController::class, 'contentPublish']);

        // CRM
        $r->get('/crm/leads', [AddOnController::class, 'crmLeads']);
        $r->post('/crm/leads', [AddOnController::class, 'crmCreateLead']);
        $r->patch('/crm/leads/{id}', [AddOnController::class, 'crmUpdateLead']);
        $r->delete('/crm/leads/{id}', [AddOnController::class, 'crmDeleteLead']);
        $r->get('/crm/leads/{id}/activities', [AddOnController::class, 'crmActivities']);
        $r->post('/crm/leads/{id}/activities', [AddOnController::class, 'crmAddActivity']);
        $r->post('/crm/leads/{id}/ai-score', [AddOnController::class, 'crmAiScore']);
        $r->post('/crm/leads/{id}/ai-email', [AddOnController::class, 'crmAiEmail']);
        $r->get('/crm/pipeline', [AddOnController::class, 'crmPipeline']);
        $r->get('/crm/stats', [AddOnController::class, 'crmStats']);
        $r->post('/crm/import', [AddOnController::class, 'crmImport']);

        // Booking
        $r->get('/booking/my-appointments', [BookingController::class, 'bookingMyAppointments']);
        $r->patch('/booking/appointments/{id}/cancel', [BookingController::class, 'bookingCancelMember']);

        // Misc
        $r->get('/tutorial-videos/page', [TutorialVideoController::class, 'getForPage']);

        // Agent Assets
        $r->post('/agent/assets/create-package', [AssetController::class, 'agentCreatePackage']);
        $r->post('/agent/assets/{id}/add-item', [AssetController::class, 'agentAddItem']);
        $r->post('/agent/assets/{id}/add-instruction', [AssetController::class, 'agentAddInstruction']);
        $r->post('/agent/assets/{id}/finalize', [AssetController::class, 'agentFinalize']);
        $r->get('/agent/assets/user/{userId}', [AssetController::class, 'agentUserPackages']);

        // Gamification
        $r->get('/gamification/balance', [GamificationController::class, 'balance']);
        $r->get('/gamification/history', [GamificationController::class, 'history']);
        $r->get('/gamification/rewards', [GamificationController::class, 'rewards']);
        $r->post('/gamification/redeem/{id}', [GamificationController::class, 'redeem']);
        $r->get('/gamification/my-redemptions', [GamificationController::class, 'myRedemptions']);

        // ─── Produktkatalog (Member-Ansicht + Punkte-Einlösung) ───
        $r->get('/products', [ProductAgentController::class, 'memberProducts']);
        $r->post('/products/{id}/redeem', [ProductAgentController::class, 'redeemWithPoints']);
        $r->post('/products/track/{id}/click', [ProductAgentController::class, 'memberTrackClick']);

    }, [new AuthMiddleware()]);
};

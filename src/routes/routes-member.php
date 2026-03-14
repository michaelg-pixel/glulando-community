<?php
/**
 * glulando — Member Routes v2.9 (Auth Required, kein Admin)
 * v2.9: ContentFlow Auto-Pilot Endpoints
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
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\AddOnController;
use Glulando\Controllers\ContentCalendarController;
use Glulando\Controllers\ContentAutoPilotController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\VideoPlayerController;
use Glulando\Controllers\CertificateController;
use Glulando\Controllers\ProductAgentController;
use Glulando\Controllers\TelephonyController;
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

        // Webinars & VSLs
        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->get('/webinars/{id}', [WebinarController::class, 'show']);
        $r->post('/webinars/{id}/register', [WebinarController::class, 'register']);
        $r->get('/vsls/{id}', [VslController::class, 'show']);

        // Member VSLs
        $r->get('/my-vsls', [MemberVslController::class, 'index']);
        $r->get('/my-vsls/{id}', [MemberVslController::class, 'show']);
        $r->get('/my-vsls/{id}/status', [MemberVslController::class, 'status']);

        // Video Player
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

        // Telephony — Member
        $r->get('/telephony/consents', [TelephonyController::class, 'memberGetConsents']);
        $r->post('/telephony/consents', [TelephonyController::class, 'memberUpdateConsent']);
        $r->post('/telephony/call', [TelephonyController::class, 'memberStartCall']);
        $r->get('/telephony/my-calls', [TelephonyController::class, 'memberCalls']);
        $r->post('/telephony/delete-data', [TelephonyController::class, 'memberDeleteData']);

        // Content Calendar — Auto-Pilot
        $r->post('/content-calendar/autopilot/plan', [ContentAutoPilotController::class, 'planStrategy']);
        $r->post('/content-calendar/autopilot/execute-item', [ContentAutoPilotController::class, 'executeItem']);
        $r->post('/content-calendar/autopilot/download', [ContentAutoPilotController::class, 'downloadPlan']);

        // Content Calendar
        $r->get('/content-calendar/stats', [ContentCalendarController::class, 'stats']);
        $r->get('/content-calendar/media-formats', [ContentCalendarController::class, 'mediaFormats']);
        $r->post('/content-calendar/generate-media', [ContentCalendarController::class, 'generateMedia']);
        $r->post('/content-calendar/ai-ideas', [ContentCalendarController::class, 'aiIdeas']);
        $r->post('/content-calendar/ai-caption', [ContentCalendarController::class, 'aiCaption']);
        $r->post('/content-calendar/ai-hashtags', [ContentCalendarController::class, 'aiHashtags']);
        $r->get('/content-calendar/{id}', [ContentCalendarController::class, 'show']);
        $r->get('/content-calendar', [ContentCalendarController::class, 'index']);
        $r->post('/content-calendar', [ContentCalendarController::class, 'store']);
        $r->patch('/content-calendar/{id}', [ContentCalendarController::class, 'update']);
        $r->patch('/content-calendar/{id}/publish', [ContentCalendarController::class, 'publish']);
        $r->delete('/content-calendar/{id}', [ContentCalendarController::class, 'delete']);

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

        // Gamification
        $r->get('/gamification/balance', [GamificationController::class, 'balance']);
        $r->get('/gamification/history', [GamificationController::class, 'history']);
        $r->get('/gamification/rewards', [GamificationController::class, 'rewards']);
        $r->post('/gamification/redeem/{id}', [GamificationController::class, 'redeem']);
        $r->get('/gamification/my-redemptions', [GamificationController::class, 'myRedemptions']);

        // Produktkatalog
        $r->get('/products', [ProductAgentController::class, 'memberProducts']);
        $r->post('/products/{id}/redeem', [ProductAgentController::class, 'redeemWithPoints']);
        $r->post('/products/track/{id}/click', [ProductAgentController::class, 'memberTrackClick']);

    }, [new AuthMiddleware()]);
};

<?php
/**
 * glulando — Member Routes v6.1 (Auth Required)
 * v6.1: + GET /users/{id}/public-profile (oeffentliches Profil)
 * v6.0: + GET/POST /chat-rooms/{id}/feed (Gruppen-Feed)
 * v5.9: + DELETE /chat/messages/{id} (einzelne Nachricht loeschen)
 * + DELETE /chat-rooms/{id}/delete-group (v1.6 Owner-Loeschung ohne Body)
 */

use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\BrandingPublicController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\OnboardingController;
use Glulando\Controllers\ChatController;
use Glulando\Controllers\ChatStreamController;
use Glulando\Controllers\ChatRoomController;
use Glulando\Controllers\ChatRoomMessageController;
use Glulando\Controllers\ChatRoomInviteController;
use Glulando\Controllers\ChatRoomFeedController;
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
use Glulando\Controllers\CoachingCheckoutController;
use Glulando\Controllers\QuizController;
use Glulando\Controllers\QuizRagController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\CrmController;
use Glulando\Controllers\ContentCalendarController;
use Glulando\Controllers\ContentAutoPilotController;
use Glulando\Controllers\ContentStrategyWizardController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\ReferralController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\VideoPlayerController;
use Glulando\Controllers\CertificateController;
use Glulando\Controllers\ProductAgentController;
use Glulando\Controllers\TelephonyController;
use Glulando\Controllers\CommunityAiController;
use Glulando\Controllers\MemberEngagementController;
use Glulando\Controllers\SpacesController;
use Glulando\Controllers\DashboardFeedController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    $router->group('/api/v1', function ($r) {
        $r->get('/users/me', [AuthController::class, 'me']);
        $r->patch('/users/me', [AuthController::class, 'updateMe']);
        $r->get('/users', [UserController::class, 'index']);
        $r->get('/users/{id}/public-profile', [UserController::class, 'publicProfile']);
        $r->get('/users/{id}/credits', [UserController::class, 'credits']);
        $r->get('/users/{id}', [UserController::class, 'show']);
        $r->patch('/users/{id}', [UserController::class, 'update']);
        $r->delete('/users/{id}', [UserController::class, 'delete']);
        $r->get('/webapp', [WebAppController::class, 'current']);
        $r->patch('/webapp', [WebAppController::class, 'update']);
        $r->get('/webapp/stats', [WebAppController::class, 'stats']);
        $r->get('/webapp/branding', [BrandingPublicController::class, 'get']);
        $r->get('/features', [FeatureController::class, 'index']);
        $r->get('/domains', [CustomDomainController::class, 'index']);
        $r->post('/upload/voice', [UploadController::class, 'uploadVoice']);
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);

        $r->get('/dashboard/feed', [DashboardFeedController::class, 'feed']);
        $r->post('/dashboard/welcome-seen', [DashboardFeedController::class, 'welcomeSeen']);
        $r->get('/dashboard/widgets', [WebAppController::class, 'getWidgets']);
        $r->post('/dashboard/widgets', [WebAppController::class, 'addWidget']);
        $r->delete('/dashboard/widgets', [WebAppController::class, 'removeWidget']);
        $r->patch('/dashboard/widgets/reorder', [WebAppController::class, 'reorderWidgets']);

        $r->get('/engagement/achievements', [MemberEngagementController::class, 'achievements']);
        $r->get('/engagement/weekly-report', [MemberEngagementController::class, 'weeklyReport']);
        $r->get('/engagement/goals', [MemberEngagementController::class, 'getGoals']);
        $r->post('/engagement/goals', [MemberEngagementController::class, 'createGoal']);
        $r->patch('/engagement/goals/{id}', [MemberEngagementController::class, 'updateGoal']);
        $r->delete('/engagement/goals/{id}', [MemberEngagementController::class, 'deleteGoal']);
        $r->get('/engagement/buddies', [MemberEngagementController::class, 'buddies']);
        $r->get('/engagement/tour-status', [MemberEngagementController::class, 'tourStatus']);
        $r->post('/engagement/tour-complete', [MemberEngagementController::class, 'tourComplete']);

        $r->get('/referral/my', [ReferralController::class, 'memberDashboard']);
        $r->get('/affiliate/dashboard', [AffiliateController::class, 'dashboard']);
        $r->post('/affiliate/register', [AffiliateController::class, 'register']);
        $r->patch('/affiliate/settings', [AffiliateController::class, 'updateSettings']);
        $r->get('/affiliate/links', [AffiliateController::class, 'generateLinks']);
        $r->get('/affiliate/assets', [AffiliateController::class, 'assets']);

        $r->get('/onboarding/status', [OnboardingController::class, 'status']);
        $r->get('/onboarding/greeting', [OnboardingController::class, 'greeting']);
        $r->get('/onboarding/plan', [OnboardingController::class, 'plan']);
        $r->post('/onboarding/start', [OnboardingController::class, 'start']);
        $r->post('/onboarding/message', [OnboardingController::class, 'message']);
        $r->post('/onboarding/complete', [OnboardingController::class, 'complete']);
        $r->post('/onboarding/quick-win', [OnboardingController::class, 'quickWin']);
        $r->post('/onboarding/reset', [OnboardingController::class, 'reset']);

        // Chat
        $r->post('/chat/stream', [ChatStreamController::class, 'stream']);
        $r->post('/chat/message', [ChatController::class, 'message']);
        $r->post('/chat/upload-image', [ChatController::class, 'uploadImage']);
        $r->get('/chat/history', [ChatController::class, 'history']);
        $r->get('/chat/agents', [ChatController::class, 'agents']);
        $r->get('/chat/models', [ChatController::class, 'availableModels']);
        $r->delete('/chat/history', [ChatController::class, 'clearHistory']);
        $r->delete('/chat/messages/{id}', [ChatController::class, 'deleteMessage']);
        $r->get('/chat/memory', [ChatController::class, 'getMemory']);
        $r->delete('/chat/memory', [ChatController::class, 'clearMemory']);
        $r->delete('/chat/memory/{key}', [ChatController::class, 'deleteMemoryKey']);

        // Chat Rooms — statische Routen ZUERST, dann Wildcards
        $r->get('/chat-rooms/unread-count', [ChatRoomController::class, 'unreadCount']);
        $r->post('/chat-rooms/dm/{id}', [ChatRoomController::class, 'startDm']);
        $r->post('/chat-rooms/join/{id}', [ChatRoomInviteController::class, 'joinViaToken']);
        $r->get('/chat-rooms', [ChatRoomController::class, 'index']);
        $r->post('/chat-rooms', [ChatRoomController::class, 'create']);
        $r->delete('/chat-rooms/{id}/delete-group', [ChatRoomController::class, 'deleteGroup']);
        $r->get('/chat-rooms/{id}/feed', [ChatRoomFeedController::class, 'feed']);
        $r->post('/chat-rooms/{id}/feed', [ChatRoomFeedController::class, 'createPost']);
        $r->get('/chat-rooms/{id}/messages', [ChatRoomMessageController::class, 'getMessages']);
        $r->post('/chat-rooms/{id}/messages', [ChatRoomMessageController::class, 'send']);
        $r->post('/chat-rooms/{id}/invite-link', [ChatRoomInviteController::class, 'generateLink']);
        $r->post('/chat-rooms/{id}/revoke-invite', [ChatRoomInviteController::class, 'revokeLink']);
        $r->post('/chat-rooms/{id}/members', [ChatRoomMessageController::class, 'addMember']);
        $r->delete('/chat-rooms/{id}/members/{uid}', [ChatRoomMessageController::class, 'removeMember']);
        $r->patch('/chat-rooms/{id}/mute', [ChatRoomMessageController::class, 'mute']);
        $r->post('/chat-rooms/{id}/read', [ChatRoomMessageController::class, 'markRead']);
        $r->patch('/chat-rooms/{id}', [ChatRoomController::class, 'update']);
        $r->delete('/chat-rooms/{id}', [ChatRoomController::class, 'leave']);
        $r->patch('/chat-rooms/messages/{id}', [ChatRoomMessageController::class, 'edit']);
        $r->delete('/chat-rooms/messages/{id}', [ChatRoomMessageController::class, 'delete']);

        $r->get('/spaces', [SpacesController::class, 'memberList']);
        $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
        $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);

        $r->get('/feed', [PostController::class, 'feed']);
        $r->post('/posts', [PostController::class, 'create']);
        $r->get('/posts/{id}', [PostController::class, 'show']);
        $r->patch('/posts/{id}', [PostController::class, 'update']);
        $r->delete('/posts/{id}', [PostController::class, 'delete']);
        $r->post('/posts/{id}/like', [LikeController::class, 'toggle']);
        $r->post('/posts/{id}/react', [LikeController::class, 'react']);
        $r->post('/posts/{id}/pin', [PostController::class, 'pin']);
        $r->post('/posts/{id}/bookmark', [PostController::class, 'toggleBookmark']);
        $r->get('/bookmarks', [PostController::class, 'bookmarks']);
        $r->post('/posts/{id}/comments', [CommentController::class, 'create']);
        $r->patch('/comments/{id}', [CommentController::class, 'update']);
        $r->delete('/comments/{id}', [CommentController::class, 'delete']);

        $r->post('/community/improve-text', [CommunityAiController::class, 'improveText']);
        $r->post('/community/ai-reply/{commentId}', [CommunityAiController::class, 'replyToComment']);

        $r->get('/coaching/sessions', [CoachingController::class, 'memberSessions']);
        $r->get('/coaching/sessions/{id}', [CoachingController::class, 'memberShowSession']);
        $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'memberSendMessage']);
        $r->post('/coaching/sessions/{id}/read', [CoachingController::class, 'memberMarkRead']);

        $r->get('/group-coaching', [GroupCoachingController::class, 'listAvailableRooms']);
        $r->post('/group-coaching/{id}/join', [GroupCoachingController::class, 'joinRoom']);
        $r->post('/group-coaching/{id}/leave', [GroupCoachingController::class, 'leaveRoom']);
        $r->post('/group-coaching/{id}/messages', [GroupCoachingController::class, 'sendMessage']);
        $r->get('/group-coaching/{id}/messages', [GroupCoachingController::class, 'getMessages']);
        $r->post('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'raiseHand']);
        $r->delete('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'lowerHand']);
        $r->post('/group-coaching/{id}/waitlist', [GroupCoachingController::class, 'joinWaitlist']);
        $r->get('/group-coaching/{id}/pre-questions', [GroupCoachingController::class, 'getPreQuestions']);
        $r->post('/group-coaching/{id}/pre-questions', [GroupCoachingController::class, 'submitPreQuestion']);
        $r->post('/group-coaching/pre-questions/{questionId}/upvote', [GroupCoachingController::class, 'upvotePreQuestion']);
        $r->post('/coaching/{id}/checkout', [CoachingCheckoutController::class, 'createCheckout']);
        $r->get('/coaching/{id}/booking-status', [CoachingCheckoutController::class, 'bookingStatus']);

        $r->post('/credits/estimate', [CreditController::class, 'estimate']);
        $r->get('/credits/costs', [CreditController::class, 'costs']);
        $r->get('/credits/balance', [CreditController::class, 'balance']);
        $r->get('/credits/history', [CreditController::class, 'history']);
        $r->get('/credits/packages', [CreditController::class, 'packages']);
        $r->post('/credits/purchase', [CreditController::class, 'purchase']);
        $r->get('/credits/verify/{session}', [CreditController::class, 'verify']);

        $r->get('/notifications', [NotificationController::class, 'index']);
        $r->patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        $r->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        $r->get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);

        $r->get('/courses', [CourseController::class, 'index']);
        $r->get('/courses/my/progress', [CourseController::class, 'myProgress']);
        $r->get('/courses/{id}', [CourseController::class, 'show']);
        $r->post('/courses/{id}/progress', [CourseController::class, 'saveProgress']);
        $r->post('/courses/{id}/complete', [CourseController::class, 'completeVideo']);

        $r->get('/quizzes/course/{courseId}', [QuizController::class, 'byCourse']);
        $r->get('/quizzes/{id}', [QuizController::class, 'memberShow']);
        $r->post('/quizzes/{id}/start', [QuizController::class, 'start']);
        $r->post('/quizzes/{id}/submit', [QuizController::class, 'submit']);
        $r->get('/quizzes/{id}/attempts', [QuizController::class, 'myAttempts']);
        $r->get('/quizzes/{id}/gate-status', [QuizController::class, 'gateStatus']);
        $r->post('/quizzes/question/{id}/explain', [QuizRagController::class, 'explainAnswer']);

        $r->get('/courses/{courseId}/certificate/status', [CertificateController::class, 'memberStatus']);
        $r->post('/courses/{courseId}/certificate/claim', [CertificateController::class, 'claim']);
        $r->get('/certificates/{number}', [CertificateController::class, 'renderHtml']);

        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->get('/webinars/{id}', [WebinarController::class, 'show']);
        $r->post('/webinars/{id}/register', [WebinarController::class, 'register']);
        $r->get('/vsls/{id}', [VslController::class, 'show']);

        $r->get('/my-vsls', [MemberVslController::class, 'index']);
        $r->get('/my-vsls/{id}', [MemberVslController::class, 'show']);
        $r->get('/my-vsls/{id}/status', [MemberVslController::class, 'status']);

        $r->get('/member/watch-progress/{video_id}', [VideoPlayerController::class, 'getProgress']);
        $r->post('/member/watch-progress', [VideoPlayerController::class, 'saveProgress']);
        $r->post('/agent/video-complete', [VideoPlayerController::class, 'videoComplete']);
        $r->get('/member/webinar/{id}/config', [VideoPlayerController::class, 'webinarConfig']);
        $r->post('/member/webinar/{id}/progress', [VideoPlayerController::class, 'saveWebinarProgress']);
        $r->post('/member/webinar-expired', [VideoPlayerController::class, 'webinarExpired']);

        $r->post('/support/tickets', [SupportController::class, 'createTicket']);
        $r->get('/support/tickets', [SupportController::class, 'myTickets']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'showTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'sendMessage']);
        $r->post('/support/tickets/{id}/rate', [SupportController::class, 'rateTicket']);
        $r->post('/support/tickets/{id}/close', [SupportController::class, 'closeTicket']);

        $r->get('/privacy/my-data', [ComplianceController::class, 'exportMyData']);
        $r->post('/privacy/delete-request', [ComplianceController::class, 'requestDeletion']);
        $r->get('/privacy/delete-status', [ComplianceController::class, 'deletionStatus']);
        $r->get('/privacy/consents', [ComplianceController::class, 'myConsents']);
        $r->post('/privacy/consents', [ComplianceController::class, 'updateConsent']);

        $r->get('/telephony/consents', [TelephonyController::class, 'memberGetConsents']);
        $r->post('/telephony/consents', [TelephonyController::class, 'memberUpdateConsent']);
        $r->post('/telephony/call', [TelephonyController::class, 'memberStartCall']);
        $r->get('/telephony/my-calls', [TelephonyController::class, 'memberCalls']);
        $r->post('/telephony/delete-data', [TelephonyController::class, 'memberDeleteData']);

        $r->post('/content-calendar/strategy/chat', [ContentStrategyWizardController::class, 'chat']);
        $r->post('/content-calendar/autopilot/plan', [ContentAutoPilotController::class, 'planStrategy']);
        $r->post('/content-calendar/autopilot/execute-item', [ContentAutoPilotController::class, 'executeItem']);
        $r->post('/content-calendar/autopilot/download', [ContentAutoPilotController::class, 'downloadPlan']);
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

        $r->get('/crm/pipeline', [CrmController::class, 'pipeline']);
        $r->get('/crm/stats', [CrmController::class, 'stats']);
        $r->get('/crm/leads', [CrmController::class, 'leads']);
        $r->post('/crm/leads', [CrmController::class, 'createLead']);
        $r->get('/crm/leads/{id}', [CrmController::class, 'showLead']);
        $r->patch('/crm/leads/{id}', [CrmController::class, 'updateLead']);
        $r->delete('/crm/leads/{id}', [CrmController::class, 'deleteLead']);
        $r->patch('/crm/leads/{id}/stage', [CrmController::class, 'moveStage']);
        $r->get('/crm/leads/{id}/activities', [CrmController::class, 'activities']);
        $r->post('/crm/leads/{id}/activities', [CrmController::class, 'addActivity']);
        $r->post('/crm/leads/{id}/ai-score', [CrmController::class, 'aiScore']);
        $r->post('/crm/leads/{id}/ai-email', [CrmController::class, 'aiEmail']);
        $r->post('/crm/leads/{id}/send-email', [CrmController::class, 'sendEmail']);
        $r->post('/crm/leads/{id}/trigger-call', [CrmController::class, 'triggerCall']);
        $r->post('/crm/ai-analyse', [CrmController::class, 'aiAnalyse']);
        $r->post('/crm/leads/{id}/telephony-schedule', [CrmController::class, 'telephonySchedule']);
        $r->get('/crm/telephony-status', [CrmController::class, 'telephonyStatus']);
        $r->post('/crm/import', [CrmController::class, 'import']);

        $r->get('/booking/my-appointments', [BookingController::class, 'bookingMyAppointments']);
        $r->patch('/booking/appointments/{id}/cancel', [BookingController::class, 'bookingCancelMember']);

        $r->get('/tutorial-videos/page', [TutorialVideoController::class, 'getForPage']);

        $r->get('/gamification/balance', [GamificationController::class, 'balance']);
        $r->get('/gamification/history', [GamificationController::class, 'history']);
        $r->get('/gamification/rewards', [GamificationController::class, 'rewards']);
        $r->post('/gamification/redeem/{id}', [GamificationController::class, 'redeem']);
        $r->get('/gamification/my-redemptions', [GamificationController::class, 'myRedemptions']);

        $r->get('/products', [ProductAgentController::class, 'memberProducts']);
        $r->post('/products/{id}/redeem', [ProductAgentController::class, 'redeemWithPoints']);
        $r->post('/products/track/{id}/click', [ProductAgentController::class, 'memberTrackClick']);

    }, [new AuthMiddleware()]);
};

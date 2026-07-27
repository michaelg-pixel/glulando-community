<?php
/**
 * glulando — Member Routes v9.1 (Lite)
 * v9.1 27.07.2026: + GET /chat-rooms/discover, POST /chat-rooms/{id}/join-public,
 *      POST /chat-rooms/{id}/summary, POST /chat-rooms/from-post/{id},
 *      POST /chat-rooms/messages/{id}/share.
 * v9.0 27.07.2026: + POST /chat-rooms/messages/{id}/react + GET /chat-rooms/messages/reactions.
 * v8.9 13.06.2026: + GET /member/welcome-popup + POST /member/welcome-popup/seen.
 * v8.8 07.06.2026: + GET /referral/ds24-status + POST /referral/ds24-link.
 * v8.7 16.05.2026: + POST /chat-rooms/{id}/pin — Toggle Pin pro Mitglied
 * v8.6 16.05.2026: + POST /privacy/delete-cancel
 * v8.5: + PATCH /users/me/password — dedizierte Passwort-Änderung mit Session-Revoke
 * v8.4: + GET /gamification/perks (eigene aktive Perks) + GET /gamification/perks/public
 * v8.3: + POST /posts/{id}/rsvp  + GET /posts/{id}/rsvps (Event-Posts)
 * v8.2: + GET/POST/PATCH/DELETE /me/widgets — User-eigene Widgets
 * v8.1: + GET /community/widgets — Member Widget-Sidebar
 */

use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\PasswordController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\BrandingPublicController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\UpgradeCheckoutController;
use Glulando\Controllers\OnboardingController;
use Glulando\Controllers\ChatController;
use Glulando\Controllers\ChatStreamController;
use Glulando\Controllers\ChatRoomController;
use Glulando\Controllers\ChatRoomMessageController;
use Glulando\Controllers\ChatRoomInviteController;
use Glulando\Controllers\ChatRoomFeedController;
use Glulando\Controllers\ChatRoomReactionController;
use Glulando\Controllers\ChatRoomExtrasController;
use Glulando\Controllers\PostController;
use Glulando\Controllers\PostRsvpController;
use Glulando\Controllers\CommentController;
use Glulando\Controllers\LikeController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\ReferralController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\MemberWelcomePopupController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\ProductAgentController;
use Glulando\Controllers\CommunityAiController;
use Glulando\Controllers\MemberEngagementController;
use Glulando\Controllers\SpacesController;
use Glulando\Controllers\DashboardFeedController;
use Glulando\Controllers\CommunityWidgetController;
use Glulando\Controllers\UserWidgetController;
use Glulando\Middleware\AuthMiddleware;

return function ($router) {

    $router->group('/api/v1', function ($r) {

        // === USER & PROFILE ===
        $r->get('/profile', [UserController::class, 'getProfile']);
        $r->patch('/profile', [UserController::class, 'updateProfile']);
        $r->get('/users/me', [AuthController::class, 'me']);
        $r->patch('/users/me', [AuthController::class, 'updateMe']);
        $r->patch('/users/me/password', [PasswordController::class, 'change']);
        $r->get('/members/search', [UserController::class, 'searchMembers']);
        $r->get('/users', [UserController::class, 'index']);
        $r->get('/users/{id}/public-profile', [UserController::class, 'publicProfile']);
        $r->get('/users/{id}', [UserController::class, 'show']);
        $r->patch('/users/{id}', [UserController::class, 'update']);
        $r->delete('/users/{id}', [UserController::class, 'delete']);

        // === USER WIDGETS (persoenlich, je Webapp) ===
        $r->get('/me/widgets/catalog', [UserWidgetController::class, 'catalog']);
        $r->get('/me/widgets', [UserWidgetController::class, 'list']);
        $r->post('/me/widgets', [UserWidgetController::class, 'create']);
        $r->patch('/me/widgets/{id}', [UserWidgetController::class, 'update']);
        $r->delete('/me/widgets/{id}', [UserWidgetController::class, 'delete']);

        // === WEBAPP / BRANDING / FEATURES ===
        $r->get('/webapp', [WebAppController::class, 'current']);
        $r->patch('/webapp', [WebAppController::class, 'update']);
        $r->get('/webapp/stats', [WebAppController::class, 'stats']);
        $r->get('/webapp/branding', [BrandingPublicController::class, 'get']);
        $r->get('/features/my', [FeatureController::class, 'my']);
        $r->get('/features', [FeatureController::class, 'index']);
        $r->get('/upgrade-checkout/{feature_key}', [UpgradeCheckoutController::class, 'checkout']);
        $r->get('/domains', [CustomDomainController::class, 'index']);

        // === UPLOADS ===
        $r->post('/upload/voice', [UploadController::class, 'uploadVoice']);
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);

        // === DASHBOARD ===
        $r->get('/dashboard/feed', [DashboardFeedController::class, 'feed']);
        $r->post('/dashboard/welcome-seen', [DashboardFeedController::class, 'welcomeSeen']);
        $r->get('/dashboard/widgets', [WebAppController::class, 'getWidgets']);
        $r->post('/dashboard/widgets', [WebAppController::class, 'addWidget']);
        $r->delete('/dashboard/widgets', [WebAppController::class, 'removeWidget']);
        $r->patch('/dashboard/widgets/reorder', [WebAppController::class, 'reorderWidgets']);

        // === MEMBER WELCOME-POPUP (einmalig, erster Login) ===
        $r->get('/member/welcome-popup', [MemberWelcomePopupController::class, 'get']);
        $r->post('/member/welcome-popup/seen', [MemberWelcomePopupController::class, 'markSeen']);

        // === COMMUNITY WIDGETS (Admin-weit, rechte Sidebar im Feed) ===
        $r->get('/community/widgets', [CommunityWidgetController::class, 'memberList']);
        $r->get('/community/widgets/catalog', [CommunityWidgetController::class, 'catalog']);

        // === ENGAGEMENT ===
        $r->get('/engagement/achievements', [MemberEngagementController::class, 'achievements']);
        $r->get('/engagement/weekly-report', [MemberEngagementController::class, 'weeklyReport']);
        $r->get('/engagement/goals', [MemberEngagementController::class, 'getGoals']);
        $r->post('/engagement/goals', [MemberEngagementController::class, 'createGoal']);
        $r->patch('/engagement/goals/{id}', [MemberEngagementController::class, 'updateGoal']);
        $r->delete('/engagement/goals/{id}', [MemberEngagementController::class, 'deleteGoal']);
        $r->get('/engagement/buddies', [MemberEngagementController::class, 'buddies']);
        $r->get('/engagement/tour-status', [MemberEngagementController::class, 'tourStatus']);
        $r->post('/engagement/tour-complete', [MemberEngagementController::class, 'tourComplete']);

        // === REFERRAL & AFFILIATE ===
        $r->get('/referral/my', [ReferralController::class, 'memberDashboard']);
        $r->post('/referral/ai-text', [ReferralController::class, 'aiText']);
        $r->get('/referral/ds24-status', [ReferralController::class, 'ds24Status']);
        $r->post('/referral/ds24-link', [ReferralController::class, 'ds24Link']);
        $r->get('/affiliate/dashboard', [AffiliateController::class, 'dashboard']);
        $r->post('/affiliate/register', [AffiliateController::class, 'register']);
        $r->patch('/affiliate/settings', [AffiliateController::class, 'updateSettings']);
        $r->get('/affiliate/links', [AffiliateController::class, 'generateLinks']);
        $r->get('/affiliate/assets', [AffiliateController::class, 'assets']);

        // === ONBOARDING ===
        $r->get('/onboarding/status', [OnboardingController::class, 'status']);
        $r->get('/onboarding/greeting', [OnboardingController::class, 'greeting']);
        $r->get('/onboarding/plan', [OnboardingController::class, 'plan']);
        $r->post('/onboarding/start', [OnboardingController::class, 'start']);
        $r->post('/onboarding/message', [OnboardingController::class, 'message']);
        $r->post('/onboarding/complete', [OnboardingController::class, 'complete']);
        $r->post('/onboarding/quick-win', [OnboardingController::class, 'quickWin']);
        $r->post('/onboarding/reset', [OnboardingController::class, 'reset']);

        // === CHAT ===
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

        // === CHAT-ROOMS ===
        // Statische Segmente zuerst, danach Wildcards
        $r->get('/chat-rooms/unread-count', [ChatRoomController::class, 'unreadCount']);
        $r->get('/chat-rooms/discover', [ChatRoomInviteController::class, 'discover']);
        $r->get('/chat-rooms/messages/reactions', [ChatRoomReactionController::class, 'forMessages']);
        $r->post('/chat-rooms/messages/{id}/react', [ChatRoomReactionController::class, 'toggle']);
        $r->post('/chat-rooms/messages/{id}/share', [ChatRoomExtrasController::class, 'shareToFeed']);
        $r->post('/chat-rooms/from-post/{id}', [ChatRoomExtrasController::class, 'fromPost']);
        $r->post('/chat-rooms/dm/{id}', [ChatRoomController::class, 'startDm']);
        $r->post('/chat-rooms/join/{id}', [ChatRoomInviteController::class, 'joinViaToken']);
        $r->get('/chat-rooms', [ChatRoomController::class, 'index']);
        $r->post('/chat-rooms', [ChatRoomController::class, 'create']);
        $r->delete('/chat-rooms/{id}/delete-group', [ChatRoomController::class, 'deleteGroup']);
        $r->get('/chat-rooms/{id}/feed', [ChatRoomFeedController::class, 'feed']);
        $r->post('/chat-rooms/{id}/feed', [ChatRoomFeedController::class, 'createPost']);
        $r->get('/chat-rooms/{id}/messages', [ChatRoomMessageController::class, 'getMessages']);
        $r->post('/chat-rooms/{id}/messages', [ChatRoomMessageController::class, 'send']);
        $r->post('/chat-rooms/{id}/summary', [ChatRoomExtrasController::class, 'summary']);
        $r->post('/chat-rooms/{id}/join-public', [ChatRoomInviteController::class, 'joinPublic']);
        $r->post('/chat-rooms/{id}/invite-link', [ChatRoomInviteController::class, 'generateLink']);
        $r->post('/chat-rooms/{id}/revoke-invite', [ChatRoomInviteController::class, 'revokeLink']);
        $r->post('/chat-rooms/{id}/members', [ChatRoomMessageController::class, 'addMember']);
        $r->delete('/chat-rooms/{id}/members/{uid}', [ChatRoomMessageController::class, 'removeMember']);
        $r->patch('/chat-rooms/{id}/mute', [ChatRoomMessageController::class, 'mute']);
        $r->post('/chat-rooms/{id}/pin', [ChatRoomController::class, 'togglePin']);
        $r->post('/chat-rooms/{id}/read', [ChatRoomMessageController::class, 'markRead']);
        $r->patch('/chat-rooms/{id}', [ChatRoomController::class, 'update']);
        $r->delete('/chat-rooms/{id}', [ChatRoomController::class, 'leave']);
        $r->patch('/chat-rooms/messages/{id}', [ChatRoomMessageController::class, 'edit']);
        $r->delete('/chat-rooms/messages/{id}', [ChatRoomMessageController::class, 'delete']);

        // === SPACES ===
        $r->get('/spaces', [SpacesController::class, 'memberList']);
        $r->post('/spaces/{id}/join', [SpacesController::class, 'memberJoin']);
        $r->get('/spaces/{id}/feed', [SpacesController::class, 'memberFeed']);

        // === COMMUNITY-FEED ===
        $r->get('/feed', [PostController::class, 'feed']);
        $r->post('/posts', [PostController::class, 'create']);
        $r->get('/posts/{id}', [PostController::class, 'show']);
        $r->patch('/posts/{id}', [PostController::class, 'update']);
        $r->delete('/posts/{id}', [PostController::class, 'delete']);
        $r->post('/posts/{id}/like', [LikeController::class, 'toggle']);
        $r->post('/posts/{id}/react', [LikeController::class, 'react']);
        $r->post('/posts/{id}/pin', [PostController::class, 'pin']);
        $r->post('/posts/{id}/bookmark', [PostController::class, 'toggleBookmark']);
        $r->post('/posts/{id}/rsvp', [PostRsvpController::class, 'set']);
        $r->get('/posts/{id}/rsvps', [PostRsvpController::class, 'list']);
        $r->get('/bookmarks', [PostController::class, 'bookmarks']);
        $r->post('/posts/{id}/comments', [CommentController::class, 'create']);
        $r->patch('/comments/{id}', [CommentController::class, 'update']);
        $r->delete('/comments/{id}', [CommentController::class, 'delete']);

        // === COMMUNITY AI ===
        $r->post('/community/improve-text', [CommunityAiController::class, 'improveText']);
        $r->post('/community/ai-reply/{commentId}', [CommunityAiController::class, 'replyToComment']);

        // === NOTIFICATIONS ===
        $r->get('/notifications', [NotificationController::class, 'index']);
        $r->patch('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        $r->post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        $r->get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);

        // === SUPPORT ===
        $r->post('/support/tickets', [SupportController::class, 'createTicket']);
        $r->get('/support/tickets', [SupportController::class, 'myTickets']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'showTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'sendMessage']);
        $r->post('/support/tickets/{id}/rate', [SupportController::class, 'rateTicket']);
        $r->post('/support/tickets/{id}/close', [SupportController::class, 'closeTicket']);

        // === DSGVO / PRIVACY ===
        $r->get('/privacy/my-data', [ComplianceController::class, 'exportMyData']);
        $r->post('/privacy/delete-request', [ComplianceController::class, 'requestDeletion']);
        $r->post('/privacy/delete-cancel', [ComplianceController::class, 'cancelMyDeletion']);
        $r->get('/privacy/delete-status', [ComplianceController::class, 'deletionStatus']);
        $r->get('/privacy/consents', [ComplianceController::class, 'myConsents']);
        $r->post('/privacy/consents', [ComplianceController::class, 'updateConsent']);

        // === TUTORIAL-VIDEOS ===
        $r->get('/tutorial-videos/page', [TutorialVideoController::class, 'getForPage']);

        // === GAMIFICATION ===
        $r->get('/gamification/balance', [GamificationController::class, 'balance']);
        $r->get('/gamification/history', [GamificationController::class, 'history']);
        $r->get('/gamification/rewards', [GamificationController::class, 'rewards']);
        $r->post('/gamification/redeem/{id}', [GamificationController::class, 'redeem']);
        $r->get('/gamification/my-redemptions', [GamificationController::class, 'myRedemptions']);
        $r->get('/gamification/perks', [GamificationController::class, 'myPerks']);
        $r->get('/gamification/perks/public', [GamificationController::class, 'publicPerks']);

        // === PRODUCTS ===
        $r->get('/products', [ProductAgentController::class, 'memberProducts']);
        $r->post('/products/{id}/redeem', [ProductAgentController::class, 'redeemWithPoints']);
        $r->post('/products/track/{id}/click', [ProductAgentController::class, 'memberTrackClick']);

    }, [new AuthMiddleware()]);
};

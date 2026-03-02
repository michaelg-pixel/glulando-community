<?php
/**
 * glulando.de — Route Definitions v3.6
 * UPDATE 02.03.2026: PlanController — Feature-Gating Endpoints
 * UPDATE 02.03.2026: Tutorial Videos für Admin-Seiten (SuperAdmin verwaltet)
 * UPDATE 02.03.2026: RAG Wissensdatenbank Endpoints
 */

use Glulando\Core\Router;
use Glulando\Controllers\AuthController;
use Glulando\Controllers\UserController;
use Glulando\Controllers\WebAppController;
use Glulando\Controllers\FeatureController;
use Glulando\Controllers\AdminController;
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
use Glulando\Controllers\LandingPageController;
use Glulando\Controllers\ContentGeneratorController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\AffiliateController;
use Glulando\Controllers\SuperAdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\AdminSettingsExtraController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\AddOnController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\SkillController;
use Glulando\Controllers\CreditSettingsController;
use Glulando\Controllers\CreditCalcController;
use Glulando\Controllers\ApiIntegrationController;
use Glulando\Controllers\AgentToolController;
use Glulando\Controllers\CoachingController;
use Glulando\Controllers\GroupCoachingController;
use Glulando\Controllers\QuizController;
use Glulando\Controllers\AssetController;
use Glulando\Controllers\RagController;
use Glulando\Controllers\TutorialVideoController;
use Glulando\Controllers\PlanController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function (Router $router) {

    // Auth
    $router->post('/api/v1/auth/register', [AuthController::class, 'register']);
    $router->post('/api/v1/auth/login', [AuthController::class, 'login']);
    $router->post('/api/v1/auth/logout', [AuthController::class, 'logout']);
    $router->post('/api/v1/auth/refresh', [AuthController::class, 'refresh']);
    $router->post('/api/v1/auth/forgot-password', [AuthController::class, 'forgotPassword']);
    $router->post('/api/v1/auth/reset-password', [AuthController::class, 'resetPassword']);

    // Webhooks
    $router->post('/api/v1/webhooks/stripe', [BillingController::class, 'stripeWebhook']);
    $router->post('/api/webhooks/stripe', [BillingController::class, 'stripeWebhook']);
    $router->post('/api/v1/webhooks/digistore24', [BillingController::class, 'digistore24Webhook']);
    $router->post('/api/webhooks/digistore24', [BillingController::class, 'digistore24Webhook']);
    $router->get('/ref/{code}', [AffiliateController::class, 'trackClick']);
    $router->get('/api/v1/internal/domain-lookup', [CustomDomainController::class, 'lookup']);

    // Legal
    $router->get('/api/v1/legal/{type}', [ComplianceController::class, 'legalPage']);
    $router->post('/api/v1/cookie-consent', [ComplianceController::class, 'cookieConsent']);
    $router->get('/api/v1/email/confirm/{token}', [ComplianceController::class, 'confirmOptIn']);
    $router->get('/api/v1/launch/health', [ComplianceController::class, 'healthCheck']);

    // Landing Pages public
    $router->get('/api/v1/p/{slug}', [LandingPageController::class, 'showPublic']);
    $router->post('/api/v1/p/{slug}/optin', [LandingPageController::class, 'optinSubmit']);

    // SmartBooking public
    $router->get('/api/v1/booking/{slug}/available', [AddOnController::class, 'bookingAvailable']);
    $router->post('/api/v1/booking/{slug}/book', [AddOnController::class, 'bookingBook']);
    $router->post('/api/v1/booking/{id}/cancel', [AddOnController::class, 'bookingCancel']);

    // === AUTH REQUIRED ===
    $router->group('/api/v1', function ($r) {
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
        $r->get('/affiliate/dashboard', [AffiliateController::class, 'dashboard']);
        $r->post('/affiliate/register', [AffiliateController::class, 'register']);
        $r->patch('/affiliate/settings', [AffiliateController::class, 'updateSettings']);
        $r->get('/affiliate/links', [AffiliateController::class, 'generateLinks']);
        $r->get('/affiliate/assets', [AffiliateController::class, 'assets']);
        $r->get('/onboarding/status', [OnboardingController::class, 'status']);
        $r->post('/onboarding/start', [OnboardingController::class, 'start']);
        $r->post('/onboarding/message', [OnboardingController::class, 'message']);
        $r->post('/onboarding/complete', [OnboardingController::class, 'complete']);
        $r->post('/onboarding/quick-win', [OnboardingController::class, 'quickWin']);
        // Chat (v3.3 mit Bild-Upload)
        $r->post('/chat/message', [ChatController::class, 'message']);
        $r->post('/chat/upload-image', [ChatController::class, 'uploadImage']);
        $r->get('/chat/history', [ChatController::class, 'history']);
        $r->get('/chat/agents', [ChatController::class, 'agents']);
        $r->get('/chat/models', [ChatController::class, 'availableModels']);
        $r->delete('/chat/history', [ChatController::class, 'clearHistory']);
        $r->get('/chat/memory', [ChatController::class, 'getMemory']);
        $r->delete('/chat/memory', [ChatController::class, 'clearMemory']);
        $r->delete('/chat/memory/{key}', [ChatController::class, 'deleteMemoryKey']);
        // Community Feed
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
        // 1:1 Coaching (Member)
        $r->get('/coaching/sessions', [CoachingController::class, 'memberSessions']);
        $r->get('/coaching/sessions/{id}', [CoachingController::class, 'memberShowSession']);
        $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'memberSendMessage']);
        $r->post('/coaching/sessions/{id}/read', [CoachingController::class, 'memberMarkRead']);
        // Gruppen-Coaching (Member)
        $r->get('/group-coaching', [GroupCoachingController::class, 'listAvailableRooms']);
        $r->post('/group-coaching/{id}/join', [GroupCoachingController::class, 'joinRoom']);
        $r->post('/group-coaching/{id}/leave', [GroupCoachingController::class, 'leaveRoom']);
        $r->post('/group-coaching/{id}/messages', [GroupCoachingController::class, 'sendMessage']);
        $r->get('/group-coaching/{id}/messages', [GroupCoachingController::class, 'getMessages']);
        $r->post('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'raiseHand']);
        $r->delete('/group-coaching/{id}/hand-raise', [GroupCoachingController::class, 'lowerHand']);
        // Credits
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
        // Quizzes (Member)
        $r->get('/quizzes/course/{courseId}', [QuizController::class, 'byCourse']);
        $r->get('/quizzes/{id}', [QuizController::class, 'memberShow']);
        $r->post('/quizzes/{id}/start', [QuizController::class, 'start']);
        $r->post('/quizzes/{id}/submit', [QuizController::class, 'submit']);
        $r->get('/quizzes/{id}/attempts', [QuizController::class, 'myAttempts']);
        $r->get('/quizzes/{id}/gate-status', [QuizController::class, 'gateStatus']);
        // Asset-Delivery-Center (Member)
        $r->get('/assets', [AssetController::class, 'index']);
        $r->get('/assets/stats', [AssetController::class, 'stats']);
        $r->get('/assets/{id}', [AssetController::class, 'show']);
        $r->get('/assets/{id}/download', [AssetController::class, 'download']);
        $r->get('/assets/{id}/items/{itemId}', [AssetController::class, 'downloadItem']);
        $r->delete('/assets/{id}', [AssetController::class, 'delete']);
        // Webinars
        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->get('/webinars/{id}', [WebinarController::class, 'show']);
        $r->post('/webinars/{id}/register', [WebinarController::class, 'register']);
        $r->get('/vsls/{id}', [VslController::class, 'show']);
        // Support
        $r->post('/support/tickets', [SupportController::class, 'createTicket']);
        $r->get('/support/tickets', [SupportController::class, 'myTickets']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'showTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'sendMessage']);
        $r->post('/support/tickets/{id}/rate', [SupportController::class, 'rateTicket']);
        $r->post('/support/tickets/{id}/close', [SupportController::class, 'closeTicket']);
        // Privacy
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
        $r->get('/booking/my-appointments', [AddOnController::class, 'bookingMyAppointments']);
        $r->patch('/booking/appointments/{id}/cancel', [AddOnController::class, 'bookingCancelMember']);
        // Tutorial Videos (Admin+SuperAdmin lesend)
        $r->get('/tutorial-videos/page', [TutorialVideoController::class, 'getForPage']);
        // Agent Tool Endpoints (intern — für KI-Agent Tool Calling)
        $r->post('/agent/assets/create-package', [AssetController::class, 'agentCreatePackage']);
        $r->post('/agent/assets/{id}/add-item', [AssetController::class, 'agentAddItem']);
        $r->post('/agent/assets/{id}/add-instruction', [AssetController::class, 'agentAddInstruction']);
        $r->post('/agent/assets/{id}/finalize', [AssetController::class, 'agentFinalize']);
        $r->get('/agent/assets/user/{userId}', [AssetController::class, 'agentUserPackages']);
    }, [new AuthMiddleware()]);

    // === ADMIN ===
    $router->group('/api/v1/admin', function ($r) {
        $r->get('/tenants', [AdminController::class, 'tenants']);
        $r->get('/tenants/{id}', [AdminController::class, 'tenant']);
        $r->patch('/tenants/{id}', [AdminController::class, 'updateTenant']);
        $r->get('/stats', [AdminController::class, 'platformStats']);
        $r->get('/dashboard', [CustomerAdminController::class, 'dashboard']);
        $r->get('/analytics', [CustomerAdminController::class, 'analytics']);
        $r->get('/members', [CustomerAdminController::class, 'members']);
        $r->post('/members', [CustomerAdminController::class, 'addMember']);
        $r->patch('/members/{id}', [CustomerAdminController::class, 'updateMember']);
        $r->delete('/members/{id}', [CustomerAdminController::class, 'deleteMember']);
        $r->get('/members/export', [CustomerAdminController::class, 'exportMembers']);
        // Settings
        $r->get('/settings/general', [CustomerAdminController::class, 'getGeneralSettings']);
        $r->patch('/settings/general', [CustomerAdminController::class, 'updateGeneralSettings']);
        $r->get('/settings/api-keys', [CustomerAdminController::class, 'getApiKeys']);
        $r->patch('/settings/api-keys', [CustomerAdminController::class, 'updateApiKeys']);
        $r->post('/settings/api-keys/test', [CustomerAdminController::class, 'testApiKey']);
        $r->get('/settings/ai', [CustomerAdminController::class, 'getAiSettings']);
        $r->patch('/settings/ai', [CustomerAdminController::class, 'updateAiSettings']);
        $r->get('/settings/digistore', [CustomerAdminController::class, 'getDigistoreSettings']);
        $r->patch('/settings/digistore', [CustomerAdminController::class, 'updateDigistoreSettings']);
        $r->post('/settings/digistore/products', [CustomerAdminController::class, 'addDigistoreProduct']);
        $r->delete('/settings/digistore/products/{id}', [CustomerAdminController::class, 'deleteDigistoreProduct']);
        $r->get('/settings/email', [CustomerAdminController::class, 'getEmailSettings']);
        $r->patch('/settings/email', [CustomerAdminController::class, 'updateEmailSettings']);
        $r->post('/settings/email/test', [CustomerAdminController::class, 'testEmailSettings']);
        $r->patch('/settings/email/templates/{type}', [CustomerAdminController::class, 'updateEmailTemplate']);
        $r->get('/settings/credits', [AdminSettingsExtraController::class, 'getCreditSettings']);
        $r->patch('/settings/credits', [AdminSettingsExtraController::class, 'updateCreditSettings']);
        $r->get('/settings/notifications', [AdminSettingsExtraController::class, 'getNotificationSettings']);
        $r->patch('/settings/notifications', [AdminSettingsExtraController::class, 'updateNotificationSettings']);
        // Autoresponder
        $r->get('/settings/autoresponder', [CustomerAdminController::class, 'getAutoresponderSettings']);
        $r->patch('/settings/autoresponder', [CustomerAdminController::class, 'updateAutoresponderSettings']);
        $r->post('/settings/autoresponder/test', [CustomerAdminController::class, 'testAutoresponder']);
        // Plan & Feature Gating
        $r->get('/plan/current', [PlanController::class, 'current']);
        $r->get('/plan/features', [PlanController::class, 'features']);
        $r->post('/plan/check', [PlanController::class, 'check']);
        $r->get('/plan/usage', [PlanController::class, 'usage']);
        // Upload
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);
        // Content Generator
        $r->post('/generate/webinar', [ContentGeneratorController::class, 'generateWebinar']);
        $r->post('/generate/course', [ContentGeneratorController::class, 'generateCourse']);
        $r->post('/generate/vsl', [ContentGeneratorController::class, 'generateVsl']);
        $r->post('/generate/landing', [ContentGeneratorController::class, 'generateLanding']);
        $r->post('/generate/emails', [ContentGeneratorController::class, 'generateEmails']);
        $r->get('/generate/jobs', [ContentGeneratorController::class, 'jobs']);
        $r->get('/generate/jobs/{id}', [ContentGeneratorController::class, 'jobDetail']);
        // Skills
        $r->get('/skills', [SkillController::class, 'index']);
        $r->post('/skills', [SkillController::class, 'create']);
        $r->patch('/skills/{id}', [SkillController::class, 'update']);
        $r->delete('/skills/{id}', [SkillController::class, 'delete']);
        $r->patch('/skills/{id}/toggle', [SkillController::class, 'toggle']);
        $r->get('/skills/templates', [SkillController::class, 'templates']);
        $r->post('/skills/import', [SkillController::class, 'importTemplate']);
        $r->post('/skills/interview', [SkillController::class, 'processInterview']);
        $r->get('/skills/analytics', [SkillController::class, 'analytics']);
        $r->get('/skills/gaps', [SkillController::class, 'gaps']);
        // RAG Wissensdatenbank
        $r->get('/rag/stats', [RagController::class, 'stats']);
        $r->get('/rag/sources', [RagController::class, 'listSources']);
        $r->post('/rag/sources/text', [RagController::class, 'importText']);
        $r->post('/rag/sources/pdf', [RagController::class, 'importPdf']);
        $r->post('/rag/sources/youtube', [RagController::class, 'importYouTube']);
        $r->post('/rag/sources/url', [RagController::class, 'importUrl']);
        $r->delete('/rag/sources/{id}', [RagController::class, 'deleteSource']);
        $r->post('/rag/sources/{id}/reindex', [RagController::class, 'reindexSource']);
        $r->get('/rag/settings', [RagController::class, 'getSettings']);
        $r->patch('/rag/settings', [RagController::class, 'updateSettings']);
        // Credits
        $r->get('/credits/packages', [CreditSettingsController::class, 'packages']);
        $r->post('/credits/packages', [CreditSettingsController::class, 'createPackage']);
        $r->patch('/credits/packages/{id}', [CreditSettingsController::class, 'updatePackage']);
        $r->delete('/credits/packages/{id}', [CreditSettingsController::class, 'deletePackage']);
        $r->get('/credits/stats', [CreditSettingsController::class, 'stats']);
        $r->get('/credits/costs', [CreditCalcController::class, 'listCosts']);
        $r->get('/credits/costs/{key}', [CreditCalcController::class, 'getCost']);
        $r->post('/credits/costs/{key}', [CreditCalcController::class, 'setCost']);
        $r->delete('/credits/costs/{key}', [CreditCalcController::class, 'removeCost']);
        $r->get('/credits/calculator', [CreditCalcController::class, 'calculator']);
        $r->get('/credits/overview', [CreditCalcController::class, 'overview']);
        $r->get('/credits/providers', [CreditCalcController::class, 'providers']);
        // API Integrations
        $r->get('/integrations', [ApiIntegrationController::class, 'index']);
        $r->get('/integrations/catalog', [ApiIntegrationController::class, 'catalog']);
        $r->post('/integrations', [ApiIntegrationController::class, 'create']);
        $r->patch('/integrations/{id}', [ApiIntegrationController::class, 'update']);
        $r->delete('/integrations/{id}', [ApiIntegrationController::class, 'delete']);
        $r->post('/integrations/{id}/test', [ApiIntegrationController::class, 'test']);
        $r->get('/integrations/{id}/functions', [ApiIntegrationController::class, 'functions']);
        // Agent Tools
        $r->post('/integrations/{id}/analyze', [AgentToolController::class, 'analyze']);
        $r->get('/integrations/{id}/tools', [AgentToolController::class, 'tools']);
        $r->patch('/tools/{id}', [AgentToolController::class, 'updateTool']);
        $r->delete('/tools/{id}', [AgentToolController::class, 'deleteTool']);
        $r->get('/tools/overview', [AgentToolController::class, 'overview']);
        $r->get('/agent-prompt-preview/{agentType}', [AgentToolController::class, 'promptPreview']);
        // 1:1 Coaching (Admin)
        $r->get('/coaching/sessions', [CoachingController::class, 'adminSessions']);
        $r->post('/coaching/sessions', [CoachingController::class, 'adminCreateSession']);
        $r->get('/coaching/sessions/{id}', [CoachingController::class, 'adminShowSession']);
        $r->patch('/coaching/sessions/{id}', [CoachingController::class, 'adminUpdateSession']);
        $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'adminSendMessage']);
        $r->post('/coaching/sessions/{id}/end', [CoachingController::class, 'adminEndSession']);
        // Gruppen-Coaching (Admin)
        $r->get('/group-coaching', [GroupCoachingController::class, 'adminListRooms']);
        $r->post('/group-coaching', [GroupCoachingController::class, 'adminCreateRoom']);
        $r->patch('/group-coaching/{id}', [GroupCoachingController::class, 'adminUpdateRoom']);
        $r->patch('/group-coaching/{id}/status', [GroupCoachingController::class, 'adminUpdateRoomStatus']);
        $r->get('/group-coaching/{id}/participants', [GroupCoachingController::class, 'adminParticipants']);
        $r->patch('/group-coaching/{id}/participants/{userId}/status', [GroupCoachingController::class, 'adminUpdateParticipant']);
        $r->patch('/group-coaching/{id}/hand-raises/{raiseId}', [GroupCoachingController::class, 'adminHandleHandRaise']);
        $r->patch('/group-coaching/{id}/moderation/{messageId}', [GroupCoachingController::class, 'adminModerateMessage']);
        // Quizzes (Admin)
        $r->get('/quizzes', [QuizController::class, 'index']);
        $r->get('/quizzes/{id}', [QuizController::class, 'show']);
        $r->post('/quizzes', [QuizController::class, 'store']);
        $r->patch('/quizzes/{id}', [QuizController::class, 'update']);
        $r->delete('/quizzes/{id}', [QuizController::class, 'destroy']);
        $r->patch('/quizzes/{id}/publish', [QuizController::class, 'togglePublish']);
        $r->post('/quizzes/{id}/questions', [QuizController::class, 'addQuestion']);
        $r->patch('/questions/{id}', [QuizController::class, 'updateQuestion']);
        $r->delete('/questions/{id}', [QuizController::class, 'deleteQuestion']);
        $r->patch('/quizzes/{id}/questions/reorder', [QuizController::class, 'reorderQuestions']);
        $r->post('/quizzes/{id}/generate', [QuizController::class, 'generate']);
        $r->post('/quizzes/{id}/import', [QuizController::class, 'importGenerated']);
        $r->get('/quizzes/{id}/stats', [QuizController::class, 'stats']);
        // Asset-Delivery-Center (Admin)
        $r->get('/assets', [AssetController::class, 'adminIndex']);
        $r->get('/assets/stats', [AssetController::class, 'adminStats']);
        $r->delete('/assets/{id}', [AssetController::class, 'adminDelete']);
        // Mail
        $r->post('/mail/welcome', [NotificationController::class, 'sendWelcome']);
        $r->post('/mail/nurture', [NotificationController::class, 'triggerNurture']);
        $r->post('/mail/credit-warning', [NotificationController::class, 'triggerCreditWarning']);
        $r->post('/mail/re-engage', [NotificationController::class, 'triggerReEngage']);
        $r->post('/mail/ki-notification', [CustomerAdminController::class, 'sendKiNotification']);
        // Domains
        $r->post('/domains', [CustomDomainController::class, 'create']);
        $r->patch('/domains/{id}', [CustomDomainController::class, 'update']);
        $r->delete('/domains/{id}', [CustomDomainController::class, 'delete']);
        $r->post('/domains/{id}/verify', [CustomDomainController::class, 'verify']);
        $r->get('/domains/{id}/status', [CustomDomainController::class, 'status']);
        // Billing
        $r->get('/billing/plan', [BillingController::class, 'currentPlan']);
        $r->get('/billing/plans', [BillingController::class, 'availablePlans']);
        $r->post('/billing/checkout', [BillingController::class, 'createCheckout']);
        $r->post('/billing/portal', [BillingController::class, 'customerPortal']);
        // Content
        $r->get('/courses', [CourseController::class, 'index']);
        $r->post('/courses', [CourseController::class, 'create']);
        $r->patch('/courses/{id}', [CourseController::class, 'update']);
        $r->delete('/courses/{id}', [CourseController::class, 'delete']);
        $r->patch('/courses/{id}/publish', [CourseController::class, 'togglePublish']);
        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->post('/webinars', [WebinarController::class, 'create']);
        $r->patch('/webinars/{id}', [WebinarController::class, 'update']);
        $r->delete('/webinars/{id}', [WebinarController::class, 'delete']);
        $r->patch('/webinars/{id}/status', [WebinarController::class, 'setStatus']);
        $r->get('/vsls', [VslController::class, 'index']);
        $r->post('/vsls', [VslController::class, 'create']);
        $r->patch('/vsls/{id}', [VslController::class, 'update']);
        $r->delete('/vsls/{id}', [VslController::class, 'delete']);
        $r->patch('/vsls/{id}/publish', [VslController::class, 'togglePublish']);
        $r->get('/landing-pages', [LandingPageController::class, 'index']);
        $r->post('/landing-pages', [LandingPageController::class, 'create']);
        $r->get('/landing-pages/{id}', [LandingPageController::class, 'show']);
        $r->patch('/landing-pages/{id}', [LandingPageController::class, 'update']);
        $r->delete('/landing-pages/{id}', [LandingPageController::class, 'delete']);
        // Support
        $r->get('/support/tickets', [SupportController::class, 'adminTickets']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'adminShowTicket']);
        $r->patch('/support/tickets/{id}', [SupportController::class, 'adminUpdateTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'adminSendMessage']);
        $r->post('/support/tickets/{id}/escalate', [SupportController::class, 'adminEscalate']);
        $r->post('/support/tickets/{id}/voice-url', [SupportController::class, 'adminVoiceUrl']);
        $r->post('/support/tickets/{id}/tts', [SupportController::class, 'adminTts']);
        $r->get('/support/stats', [SupportController::class, 'adminStats']);
        $r->get('/support/escalation-rules', [SupportController::class, 'getEscalationRules']);
        $r->patch('/support/escalation-rules', [SupportController::class, 'updateEscalationRules']);
        $r->get('/support/canned-responses', [SupportController::class, 'getCannedResponses']);
        $r->post('/support/canned-responses', [SupportController::class, 'createCannedResponse']);
        $r->delete('/support/canned-responses/{id}', [SupportController::class, 'deleteCannedResponse']);
        // Legal
        $r->get('/legal', [ComplianceController::class, 'adminLegalPages']);
        $r->post('/legal', [ComplianceController::class, 'adminSaveLegalPage']);
        $r->patch('/legal/{id}/publish', [ComplianceController::class, 'adminPublishLegalPage']);
        $r->get('/compliance/consents', [ComplianceController::class, 'adminConsentOverview']);
        $r->get('/compliance/opt-ins', [ComplianceController::class, 'adminOptInStatus']);
        // Booking
        $r->get('/booking/slots', [AddOnController::class, 'bookingSlots']);
        $r->post('/booking/slots', [AddOnController::class, 'bookingCreateSlot']);
        $r->patch('/booking/slots/{id}', [AddOnController::class, 'bookingUpdateSlot']);
        $r->delete('/booking/slots/{id}', [AddOnController::class, 'bookingDeleteSlot']);
        $r->get('/booking/appointments', [AddOnController::class, 'bookingAppointments']);
        $r->patch('/booking/appointments/{id}', [AddOnController::class, 'bookingUpdateAppointment']);
        $r->get('/booking/stats', [AddOnController::class, 'bookingStats']);
    }, [new AuthMiddleware(), RoleMiddleware::admin()]);

    // === SUPERADMIN ===
    $router->group('/api/v1/superadmin', function ($r) {
        $r->get('/dashboard', [SuperAdminController::class, 'dashboard']);
        $r->get('/search', [SuperAdminController::class, 'globalSearch']);
        $r->get('/tenants', [SuperAdminController::class, 'tenants']);
        $r->post('/tenants', [SuperAdminController::class, 'createTenant']);
        $r->patch('/tenants/{id}', [SuperAdminController::class, 'updateTenantStatus']);
        $r->get('/tenants/{id}/detail', [SuperAdminController::class, 'tenantDetail']);
        $r->post('/tenants/{id}/suspend', [SuperAdminController::class, 'suspendTenant']);
        $r->post('/tenants/{id}/reactivate', [SuperAdminController::class, 'reactivateTenant']);
        $r->post('/tenants/{id}/impersonate', [SuperAdminController::class, 'impersonate']);
        $r->get('/webapps', [SuperAdminController::class, 'webapps']);
        $r->get('/webapps/{id}/features', [SuperAdminController::class, 'webappFeatures']);
        $r->patch('/webapps/{id}/features', [SuperAdminController::class, 'toggleFeature']);
        $r->get('/contracts', [SuperAdminController::class, 'contracts']);
        $r->post('/contracts/remind', [SuperAdminController::class, 'remindContracts']);
        $r->get('/credits', [SuperAdminController::class, 'creditsOverview']);
        $r->post('/credits/adjust', [SuperAdminController::class, 'adjustCredits']);
        $r->get('/settings', [SuperAdminController::class, 'settings']);
        $r->patch('/settings', [SuperAdminController::class, 'updateSettings']);
        $r->post('/maintenance', [SuperAdminController::class, 'toggleMaintenance']);
        $r->get('/audit-log', [SuperAdminController::class, 'auditLog']);
        $r->get('/domains', [CustomDomainController::class, 'superadminIndex']);
        $r->post('/domains/{id}/retry-ssl', [CustomDomainController::class, 'retrySsl']);
        $r->get('/billing/revenue', [BillingController::class, 'revenue']);
        $r->post('/billing/activate', [BillingController::class, 'manualActivate']);
        $r->get('/billing/plans', [BillingController::class, 'availablePlans']);
        $r->get('/affiliates', [AffiliateController::class, 'superadminIndex']);
        $r->patch('/affiliates/{id}', [AffiliateController::class, 'superadminUpdate']);
        $r->post('/affiliates/assets', [AffiliateController::class, 'superadminCreateAsset']);
        $r->get('/affiliates/top', [AffiliateController::class, 'superadminTopAffiliates']);
        $r->get('/compliance/deletions', [ComplianceController::class, 'superadminDeletions']);
        $r->patch('/compliance/deletions/{id}', [ComplianceController::class, 'superadminProcessDeletion']);
        $r->post('/compliance/data-export/{uid}', [ComplianceController::class, 'superadminDataExport']);
        $r->get('/compliance/consent-stats', [ComplianceController::class, 'superadminConsentStats']);
        $r->get('/launch/checklist', [ComplianceController::class, 'launchChecklist']);
        $r->get('/launch/readiness', [ComplianceController::class, 'launchReadiness']);
        $r->get('/support/tickets', [SupportController::class, 'saTickets']);
        $r->post('/support/tickets', [SupportController::class, 'saCreateTicket']);
        $r->get('/support/tickets/{id}', [SupportController::class, 'saShowTicket']);
        $r->patch('/support/tickets/{id}', [SupportController::class, 'saUpdateTicket']);
        $r->post('/support/tickets/{id}/messages', [SupportController::class, 'saSendMessage']);
        $r->get('/support/stats', [SupportController::class, 'saStats']);
        // Tutorial Videos (SuperAdmin verwaltet)
        $r->get('/tutorial-videos', [TutorialVideoController::class, 'index']);
        $r->post('/tutorial-videos', [TutorialVideoController::class, 'upsert']);
        $r->delete('/tutorial-videos/{page_key}', [TutorialVideoController::class, 'delete']);
        $r->patch('/tutorial-videos/{id}/toggle', [TutorialVideoController::class, 'toggle']);
    }, [new AuthMiddleware(), RoleMiddleware::superadmin()]);

    // Health
    $router->get('/api/health', function () {
        \Glulando\Core\Response::success(['status' => 'ok', 'version' => '3.6.0', 'time' => date('c')]);
    });
    $router->get('/api/v1/health', function () {
        \Glulando\Core\Response::success(['status' => 'ok', 'version' => '3.6.0', 'time' => date('c')]);
    });
    $router->get('/api/v1/platform/info', function () {
        $db = \Glulando\Core\Database::getInstance();
        $s = $db->query("SELECT `key`,`value` FROM platform_settings WHERE `key` IN ('platform_version','maintenance_mode','signup_credits')");
        $i = []; foreach ($s as $r) { $i[$r->key] = $r->value; }
        \Glulando\Core\Response::success(['platform'=>'glulando','version'=>$i['platform_version']??'3.6.0','maintenance'=>($i['maintenance_mode']??'false')==='true','signup_credits'=>(int)($i['signup_credits']??10)]);
    });
};

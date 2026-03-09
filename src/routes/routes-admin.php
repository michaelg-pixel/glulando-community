<?php
/**
 * glulando — Admin Routes (Admin-Rolle erforderlich)
 */

use Glulando\Controllers\AdminController;
use Glulando\Controllers\CustomerAdminController;
use Glulando\Controllers\AdminSettingsExtraController;
use Glulando\Controllers\AdminMemberExtController;
use Glulando\Controllers\MemberDetailController;
use Glulando\Controllers\PlanController;
use Glulando\Controllers\UploadController;
use Glulando\Controllers\ContentGeneratorController;
use Glulando\Controllers\CourseGeneratorController;
use Glulando\Controllers\CourseWizardController;
use Glulando\Controllers\WebinarWizardController;
use Glulando\Controllers\QuizWizardController;
use Glulando\Controllers\LandingPageWizardController;
use Glulando\Controllers\LandingPageBuilderController;
use Glulando\Controllers\WebinarLandingGeneratorController;
use Glulando\Controllers\SkillController;
use Glulando\Controllers\RagController;
use Glulando\Controllers\RagImageController;
use Glulando\Controllers\LegalGeneratorController;
use Glulando\Controllers\CreditSettingsController;
use Glulando\Controllers\CreditCalcController;
use Glulando\Controllers\ApiIntegrationController;
use Glulando\Controllers\AgentToolController;
use Glulando\Controllers\CoachingController;
use Glulando\Controllers\CoachingAgentController;
use Glulando\Controllers\GroupCoachingController;
use Glulando\Controllers\QuizController;
use Glulando\Controllers\AssetController;
use Glulando\Controllers\NotificationController;
use Glulando\Controllers\CustomDomainController;
use Glulando\Controllers\BillingController;
use Glulando\Controllers\CourseController;
use Glulando\Controllers\WebinarController;
use Glulando\Controllers\VslController;
use Glulando\Controllers\LandingPageController;
use Glulando\Controllers\SupportController;
use Glulando\Controllers\ComplianceController;
use Glulando\Controllers\BookingController;
use Glulando\Controllers\GamificationController;
use Glulando\Controllers\StripeProductController;
use Glulando\Controllers\TranscribeController;
use Glulando\Controllers\CertificateController;
use Glulando\Controllers\ProductCatalogController;
use Glulando\Controllers\TelephonyController;
use Glulando\Middleware\AuthMiddleware;
use Glulando\Middleware\RoleMiddleware;

return function ($router) {

    $router->group('/api/v1/admin', function ($r) {
        // Dashboard & Stats
        $r->get('/tenants', [AdminController::class, 'tenants']);
        $r->get('/tenants/{id}', [AdminController::class, 'tenant']);
        $r->patch('/tenants/{id}', [AdminController::class, 'updateTenant']);
        $r->get('/stats', [AdminController::class, 'platformStats']);
        $r->get('/dashboard', [CustomerAdminController::class, 'dashboard']);
        $r->get('/analytics', [CustomerAdminController::class, 'analytics']);

        // Members (static paths FIRST)
        $r->get('/members/extended', [AdminMemberExtController::class, 'extendedList']);
        $r->get('/members/add-info', [CustomerAdminController::class, 'addMemberInfo']);
        $r->get('/members/export', [CustomerAdminController::class, 'exportMembers']);
        $r->get('/members', [CustomerAdminController::class, 'members']);
        $r->get('/members/{id}/detail', [MemberDetailController::class, 'detail']);
        $r->get('/members/{id}/avv-download', [AdminMemberExtController::class, 'avvDownload']);
        $r->post('/members/{id}/login-as', [AdminMemberExtController::class, 'loginAsMember']);
        $r->post('/members', [CustomerAdminController::class, 'addMember']);
        $r->patch('/members/{id}', [CustomerAdminController::class, 'updateMember']);
        $r->delete('/members/{id}', [CustomerAdminController::class, 'deleteMember']);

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
        $r->get('/settings/autoresponder', [CustomerAdminController::class, 'getAutoresponderSettings']);
        $r->patch('/settings/autoresponder', [CustomerAdminController::class, 'updateAutoresponderSettings']);
        $r->post('/settings/autoresponder/test', [CustomerAdminController::class, 'testAutoresponder']);

        // Plan & Features
        $r->get('/plan/current', [PlanController::class, 'current']);
        $r->get('/plan/features', [PlanController::class, 'features']);
        $r->post('/plan/check', [PlanController::class, 'check']);
        $r->get('/plan/usage', [PlanController::class, 'usage']);
        $r->get('/plan/access', [PlanController::class, 'getAccess']);
        $r->patch('/plan/access', [PlanController::class, 'updateAccess']);
        $r->patch('/plan/features/{feature}', [PlanController::class, 'toggleFeature']);

        // Uploads
        $r->post('/upload/image', [UploadController::class, 'uploadImage']);
        $r->post('/upload/media', [UploadController::class, 'uploadMedia']);

        // Content Generator
        $r->post('/generate/webinar', [ContentGeneratorController::class, 'generateWebinar']);
        $r->post('/generate/webinar-landing', [WebinarLandingGeneratorController::class, 'generate']);
        $r->post('/generate/course', [ContentGeneratorController::class, 'generateCourse']);
        $r->post('/generate/vsl', [ContentGeneratorController::class, 'generateVsl']);
        $r->post('/generate/landing', [ContentGeneratorController::class, 'generateLanding']);
        $r->post('/generate/emails', [ContentGeneratorController::class, 'generateEmails']);
        $r->post('/generate/image', [ContentGeneratorController::class, 'generateImage']);
        $r->get('/generate/jobs', [ContentGeneratorController::class, 'jobs']);
        $r->get('/generate/jobs/{id}', [ContentGeneratorController::class, 'jobDetail']);

        // Video-Kurs-Pipeline
        $r->post('/generate/course-complete', [CourseGeneratorController::class, 'generateComplete']);
        $r->get('/generate/course-progress/{id}', [CourseGeneratorController::class, 'getProgress']);
        $r->get('/generate/tts-providers', [CourseGeneratorController::class, 'ttsProviders']);

        // Course Wizard (KI-Chat-Wizard)
        $r->post('/course-wizard/chat', [CourseWizardController::class, 'chat']);
        $r->post('/course-wizard/start', [CourseWizardController::class, 'startPipeline']);

        // Webinar Wizard (KI-Chat-Wizard)
        $r->post('/webinar-wizard/chat', [WebinarWizardController::class, 'chat']);
        $r->post('/webinar-wizard/create', [WebinarWizardController::class, 'create']);

        // Landing Page Wizard (KI-Chat-Wizard)
        $r->post('/landing-wizard/chat', [LandingPageWizardController::class, 'chat']);
        $r->post('/landing-wizard/preview', [LandingPageWizardController::class, 'generatePreview']);
        $r->post('/landing-wizard/create', [LandingPageWizardController::class, 'create']);

        // Visual Page Builder (Drag & Drop)
        $r->get('/lp-builder/{id}', [LandingPageBuilderController::class, 'load']);
        $r->post('/lp-builder/{id}/save', [LandingPageBuilderController::class, 'save']);
        $r->post('/lp-builder/{id}/publish', [LandingPageBuilderController::class, 'publish']);
        $r->post('/lp-builder/upload', [LandingPageBuilderController::class, 'upload']);

        // Quiz Wizard (KI-Chat-Wizard)
        $r->post('/quiz-wizard/chat', [QuizWizardController::class, 'chat']);
        $r->post('/quiz-wizard/create', [QuizWizardController::class, 'create']);

        // Transcribe (Video → Text via Whisper)
        $r->post('/courses/transcribe', [TranscribeController::class, 'transcribe']);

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

        // RAG
        $r->get('/rag/stats', [RagController::class, 'stats']);
        $r->get('/rag/sources', [RagController::class, 'listSources']);
        $r->post('/rag/sources/text', [RagController::class, 'importText']);
        $r->post('/rag/sources/pdf', [RagController::class, 'importPdf']);
        $r->post('/rag/sources/youtube', [RagController::class, 'importYouTube']);
        $r->post('/rag/sources/url', [RagController::class, 'importUrl']);
        $r->post('/rag/sources/image', [RagImageController::class, 'importImage']);
        $r->delete('/rag/sources/{id}', [RagController::class, 'deleteSource']);
        $r->post('/rag/sources/{id}/reindex', [RagController::class, 'reindexSource']);
        $r->get('/rag/settings', [RagController::class, 'getSettings']);
        $r->patch('/rag/settings', [RagController::class, 'updateSettings']);

        // Legal / Compliance
        $r->post('/legal/generate', [LegalGeneratorController::class, 'generate']);
        $r->post('/legal/disclaimer', [LegalGeneratorController::class, 'logDisclaimer']);
        $r->get('/legal', [ComplianceController::class, 'adminLegalPages']);
        $r->post('/legal', [ComplianceController::class, 'adminSaveLegalPage']);
        $r->patch('/legal/{id}/publish', [ComplianceController::class, 'adminPublishLegalPage']);
        $r->get('/compliance/consents', [ComplianceController::class, 'adminConsentOverview']);
        $r->get('/compliance/opt-ins', [ComplianceController::class, 'adminOptInStatus']);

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

        // Integrations & Agent Tools
        $r->get('/integrations', [ApiIntegrationController::class, 'index']);
        $r->get('/integrations/catalog', [ApiIntegrationController::class, 'catalog']);
        $r->post('/integrations', [ApiIntegrationController::class, 'create']);
        $r->patch('/integrations/{id}', [ApiIntegrationController::class, 'update']);
        $r->delete('/integrations/{id}', [ApiIntegrationController::class, 'delete']);
        $r->post('/integrations/{id}/test', [ApiIntegrationController::class, 'test']);
        $r->get('/integrations/{id}/functions', [ApiIntegrationController::class, 'functions']);
        $r->post('/integrations/{id}/analyze', [AgentToolController::class, 'analyze']);
        $r->get('/integrations/{id}/tools', [AgentToolController::class, 'tools']);
        $r->patch('/tools/{id}', [AgentToolController::class, 'updateTool']);
        $r->delete('/tools/{id}', [AgentToolController::class, 'deleteTool']);
        $r->get('/tools/overview', [AgentToolController::class, 'overview']);
        $r->get('/agent-prompt-preview/{agentType}', [AgentToolController::class, 'promptPreview']);

        // Coaching Agent Config
        $r->get('/coaching/agent-config', [CoachingAgentController::class, 'getConfig']);
        $r->post('/coaching/agent-config', [CoachingAgentController::class, 'saveConfig']);

        // Coaching Sessions
        $r->get('/coaching/sessions', [CoachingController::class, 'adminSessions']);
        $r->post('/coaching/sessions', [CoachingController::class, 'adminCreateSession']);
        $r->get('/coaching/sessions/{id}', [CoachingController::class, 'adminShowSession']);
        $r->patch('/coaching/sessions/{id}', [CoachingController::class, 'adminUpdateSession']);
        $r->post('/coaching/sessions/{id}/messages', [CoachingController::class, 'adminSendMessage']);
        $r->post('/coaching/sessions/{id}/end', [CoachingController::class, 'adminEndSession']);

        // Group Coaching
        $r->get('/group-coaching', [GroupCoachingController::class, 'adminListRooms']);
        $r->post('/group-coaching', [GroupCoachingController::class, 'adminCreateRoom']);
        $r->patch('/group-coaching/{id}', [GroupCoachingController::class, 'adminUpdateRoom']);
        $r->patch('/group-coaching/{id}/status', [GroupCoachingController::class, 'adminUpdateRoomStatus']);
        $r->get('/group-coaching/{id}/participants', [GroupCoachingController::class, 'adminParticipants']);
        $r->patch('/group-coaching/{id}/participants/{userId}/status', [GroupCoachingController::class, 'adminUpdateParticipant']);
        $r->patch('/group-coaching/{id}/hand-raises/{raiseId}', [GroupCoachingController::class, 'adminHandleHandRaise']);
        $r->patch('/group-coaching/{id}/moderation/{messageId}', [GroupCoachingController::class, 'adminModerateMessage']);

        // Quizzes
        $r->get('/quizzes', [QuizController::class, 'index']);
        $r->get('/quizzes/{id}', [QuizController::class, 'show']);
        $r->post('/quizzes', [QuizController::class, 'store']);
        $r->patch('/quizzes/{id}', [QuizController::class, 'update']);
        $r->delete('/quizzes/{id}', [QuizController::class, 'delete']);
        $r->patch('/quizzes/{id}/publish', [QuizController::class, 'togglePublish']);
        $r->post('/quizzes/{id}/questions', [QuizController::class, 'addQuestion']);
        $r->patch('/questions/{id}', [QuizController::class, 'updateQuestion']);
        $r->delete('/questions/{id}', [QuizController::class, 'deleteQuestion']);
        $r->patch('/quizzes/{id}/questions/reorder', [QuizController::class, 'reorderQuestions']);
        $r->post('/quizzes/{id}/generate', [QuizController::class, 'generate']);
        $r->post('/quizzes/{id}/import', [QuizController::class, 'importGenerated']);
        $r->get('/quizzes/{id}/stats', [QuizController::class, 'stats']);

        // Certificates
        $r->get('/courses/{courseId}/certificate', [CertificateController::class, 'getTemplate']);
        $r->post('/courses/{courseId}/certificate', [CertificateController::class, 'saveTemplate']);
        $r->get('/courses/{courseId}/certificate/issued', [CertificateController::class, 'listIssued']);

        // Assets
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

        // Stripe Products
        $r->get('/stripe/products', [StripeProductController::class, 'index']);
        $r->post('/stripe/products', [StripeProductController::class, 'create']);
        $r->patch('/stripe/products/{id}', [StripeProductController::class, 'update']);
        $r->delete('/stripe/products/{id}', [StripeProductController::class, 'delete']);
        $r->post('/stripe/products/{id}/checkout-link', [StripeProductController::class, 'checkoutLink']);

        // Courses
        $r->get('/courses', [CourseController::class, 'index']);
        $r->post('/courses', [CourseController::class, 'create']);
        $r->patch('/courses/{id}', [CourseController::class, 'update']);
        $r->delete('/courses/{id}', [CourseController::class, 'delete']);
        $r->patch('/courses/{id}/publish', [CourseController::class, 'togglePublish']);

        // Webinars
        $r->get('/webinars', [WebinarController::class, 'index']);
        $r->post('/webinars', [WebinarController::class, 'create']);
        $r->post('/webinars/{id}/fake-chats', [WebinarController::class, 'saveFakeChats']);
        $r->patch('/webinars/{id}', [WebinarController::class, 'update']);
        $r->delete('/webinars/{id}', [WebinarController::class, 'delete']);
        $r->patch('/webinars/{id}/status', [WebinarController::class, 'setStatus']);

        // VSLs
        $r->get('/vsls', [VslController::class, 'index']);
        $r->post('/vsls', [VslController::class, 'create']);
        $r->patch('/vsls/{id}', [VslController::class, 'update']);
        $r->delete('/vsls/{id}', [VslController::class, 'delete']);
        $r->patch('/vsls/{id}/publish', [VslController::class, 'togglePublish']);

        // Landing Pages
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

        // Booking
        $r->get('/booking/slots', [BookingController::class, 'bookingSlots']);
        $r->post('/booking/slots', [BookingController::class, 'bookingCreateSlot']);
        $r->patch('/booking/slots/{id}', [BookingController::class, 'bookingUpdateSlot']);
        $r->delete('/booking/slots/{id}', [BookingController::class, 'bookingDeleteSlot']);
        $r->get('/booking/appointments', [BookingController::class, 'bookingAppointments']);
        $r->patch('/booking/appointments/{id}', [BookingController::class, 'bookingUpdateAppointment']);
        $r->get('/booking/stats', [BookingController::class, 'bookingStats']);

        // Gamification
        $r->get('/gamification/rewards', [GamificationController::class, 'adminRewards']);
        $r->post('/gamification/rewards', [GamificationController::class, 'adminCreateReward']);
        $r->patch('/gamification/rewards/{id}', [GamificationController::class, 'adminUpdateReward']);
        $r->delete('/gamification/rewards/{id}', [GamificationController::class, 'adminDeleteReward']);
        $r->post('/gamification/award-points', [GamificationController::class, 'adminAwardPoints']);
        $r->get('/gamification/leaderboard', [GamificationController::class, 'adminLeaderboard']);
        $r->get('/gamification/stats', [GamificationController::class, 'adminStats']);

        // Produktkatalog
        $r->get('/product-catalog', [ProductCatalogController::class, 'index']);
        $r->get('/product-catalog/conversions', [ProductCatalogController::class, 'conversionReport']);
        $r->get('/product-catalog/chart-data', [ProductCatalogController::class, 'chartData']);
        $r->post('/product-catalog/import', [ProductCatalogController::class, 'importExisting']);
        $r->get('/product-catalog/{id}', [ProductCatalogController::class, 'show']);
        $r->post('/product-catalog', [ProductCatalogController::class, 'store']);
        $r->patch('/product-catalog/{id}', [ProductCatalogController::class, 'update']);
        $r->delete('/product-catalog/{id}', [ProductCatalogController::class, 'destroy']);
        $r->post('/product-catalog/track/{id}/click', [ProductCatalogController::class, 'trackClick']);
        $r->post('/product-catalog/track/{id}/purchase', [ProductCatalogController::class, 'trackPurchase']);

        // Telephony
        $r->get('/telephony/providers', [TelephonyController::class, 'providers']);
        $r->get('/telephony/agents', [TelephonyController::class, 'agents']);
        $r->get('/telephony/config', [TelephonyController::class, 'getConfig']);
        $r->post('/telephony/config', [TelephonyController::class, 'saveConfig']);
        $r->post('/telephony/test', [TelephonyController::class, 'test']);
        $r->post('/telephony/call', [TelephonyController::class, 'call']);
        $r->get('/telephony/calls', [TelephonyController::class, 'calls']);
        $r->post('/telephony/batch', [TelephonyController::class, 'batch']);
        $r->get('/telephony/costs', [TelephonyController::class, 'costs']);

    }, [new AuthMiddleware(), RoleMiddleware::admin()]);
};
